// Our page: the contacts to review, a CSV file, and the forms. Nothing is checked before a button that names the
// highest cost is pressed.
import { mark, patch, setAside, undo } from './vcard.mjs';
import { addresses, call, count, credits, el, verdict, why } from './words.mjs';

const root = document.getElementById('evorg');
const { base, dav, formsUrl, forms } = root?.dataset ?? {};
const status = el('p', { role: 'status', class: 'evorg-status' });
const say = (text) => {
  status.textContent = text;
};

/** Runs a button's work once at a time; a failure is said in words. */
const act = (work) => async (event) => {
  event.preventDefault();
  const button = event.submitter ?? event.currentTarget;
  button.disabled = true;
  say('Working…');
  try {
    say((await work()) ?? '');
  } catch (e) {
    say(why(e.message));
  } finally {
    button.disabled = false;
  }
};

const button = (text, work, primary = false) =>
  el('button', { type: 'button', class: primary ? 'primary' : '', onclick: act(work) }, text);

/** Fills a place with what there is to show. */
const fill = (place, ...children) => place.replaceChildren(...children.filter((c) => c !== null));

const day = (seconds) => new Date(seconds * 1000).toLocaleDateString();

// ---- one contact ----

const cardUrl = (card) => `${dav}${encodeURIComponent(card.book)}/${encodeURIComponent(card.uri)}`;

function contact(card, reload) {
  const node = el('div', { class: 'evorg-card' });
  const answered = card.emails.filter((e) => e.answer);
  const open = card.emails.filter((e) => !e.answer);
  const old = answered.filter((e) => e.answer.old);
  const flagged = answered.filter((e) => e.answer.flagged).map((e) => e.email);
  const results = answered.map((e) => ({ email: e.email, ...e.answer }));
  const change = async (how, done) => {
    const now = await patch(cardUrl(card), how);
    draw(now);
    return done;
  };
  /** A button that checks these addresses, one after the other. */
  const check = (these, text, primary) =>
    button(
      `${text} (at most ${credits(these.length)})`,
      async () => {
        let failed = '';
        for (const { email } of these) {
          const answer = await call('POST', `${base}/check`, { email });
          if (answer.error) failed = why(answer.error);
        }
        await reload();
        return failed;
      },
      primary,
    );
  const draw = (now) => {
    const aside = now ? now.aside.length > 0 : card.aside;
    const marked = now ? now.marked > 0 : card.marked;
    node.replaceChildren(
      el('strong', {}, card.name || card.uri),
      el(
        'ul',
        {},
        ...card.emails.map(({ email, answer }) => {
          const { text, tone } = verdict(answer);
          return el(
            'li',
            {},
            `${email}: `,
            el('span', { class: `evorg-${tone}` }, text),
            answer?.checked_at ? ` · ${day(answer.checked_at)}` : '',
          );
        }),
      ),
      ...(aside
        ? [el('p', { class: 'evorg-hint' }, 'A bad address of this contact is set aside. Undo brings it back.')]
        : []),
      ...(open.length > 0 && reload
        ? [check(open, `Check ${open.length === 1 ? 'the address' : addresses(open.length)}`, true)]
        : []),
      ...(old.length > 0 && reload
        ? [check(old, `Check ${count(old.length, 'older answer', 'older answers')} again`, false)]
        : []),
      ...(results.length > 0
        ? [button('Write the result to the contact', () => change((c) => mark(c, results), 'Written.'))]
        : []),
      ...(flagged.length > 0 && !aside
        ? [
            button('Set the bad address aside', () =>
              change((c) => setAside(mark(c, results), flagged), 'Set aside. Mail does not offer it any more.'),
            ),
          ]
        : []),
      ...(aside || marked ? [button('Undo', () => change(undo, 'The contact is as it was.'))] : []),
    );
  };
  draw(null);
  return node;
}

// ---- a list: the cost, the start, the progress ----

const STATES = {
  uploading: 'Being uploaded',
  analyzing: 'Being read, nothing is checked yet',
  ready: 'Waits for your start',
  queued: 'In line',
  running: 'Being checked',
  cancelling: 'Being stopped',
  finalizing: 'Almost done',
  completed: 'Done',
  failed: 'Failed',
  cancelled: 'Stopped',
  expired: 'Expired',
};
const WAITS = ['uploading', 'analyzing', 'queued', 'running', 'cancelling', 'finalizing'];

function list(run, done) {
  const node = el('div', { class: 'evorg-card' });
  const draw = (now) => {
    const what = now.kind === 'csv' ? 'CSV file' : 'Contacts';
    const state = now.error ? why(now.error) : (STATES[now.state] ?? now.state);
    const cost =
      now.state === 'ready'
        ? ` · at most ${credits(now.credits)}${now.balance === null || now.balance === undefined ? '' : `; you have ${credits(now.balance)}`}`
        : '';
    node.replaceChildren(
      el('strong', {}, `${what}, ${new Date(now.created_at * 1000).toLocaleString()}`),
      el('p', {}, `${state}${cost}`),
      ...(now.state === 'ready'
        ? [
            button(
              `Start: at most ${credits(now.credits)}`,
              async () => {
                try {
                  watch(await call('POST', `${base}/runs/${now.id}/start`, { credits: now.credits }));
                } catch (e) {
                  setTimeout(look, 0); // it may have started all the same
                  throw e;
                }
              },
              true,
            ),
          ]
        : []),
      ...(now.state === 'completed' && now.kind === 'csv'
        ? [el('a', { class: 'button', href: `${base}/runs/${now.id}/results` }, 'Download the results')]
        : []),
      button(
        now.state === 'ready' || now.state === 'uploading' || now.state === 'analyzing'
          ? 'Remove'
          : WAITS.includes(now.state)
            ? 'Stop and remove (addresses checked by then stay charged, without results)'
            : 'Remove from this page',
        async () => {
          await call('DELETE', `${base}/runs/${now.id}`);
          node.remove();
        },
      ),
    );
  };
  let before = run;
  const watch = (now) => {
    draw(now);
    if (WAITS.includes(now.state)) setTimeout(look, 4000);
    // only when it ended just now: a list that was done already changes nothing on the page
    else if (now.state === 'completed' && (before.state !== 'completed' || before.collected !== now.collected))
      done?.();
    before = now;
  };
  const look = async () => {
    if (!node.isConnected) return;
    try {
      watch(await call('GET', `${base}/runs/${run.id}`));
    } catch (e) {
      say(why(e.message));
      if (e.message !== 'not_found') setTimeout(look, 15000);
    }
  };
  draw(run);
  // the server's answer decides, also for a list from an earlier visit
  setTimeout(look, WAITS.includes(run.state) ? 1500 : 0);
  return node;
}

async function lists(kind, done) {
  const node = el('div');
  const { runs } = await call('GET', `${base}/runs`);
  node.append(...runs.filter((r) => r.kind === kind).map((r) => list(r, done)));
  return node;
}

// ---- the three parts ----

async function contactsPart() {
  const { books } = await call('GET', `${base}/contacts/books`);
  const boxes = books.map((b) => el('input', { type: 'checkbox', value: b.key, disabled: !b.usable }));
  const all = el('input', { type: 'checkbox' });
  const shown = el('div');
  const review = async () => {
    const chosen = boxes.filter((b) => b.checked).map((b) => b.value);
    if (chosen.length === 0) return 'Choose an address book first.';
    const { counts, cards } = await call('POST', `${base}/contacts/review`, { books: chosen, all: all.checked });
    const running = await lists('contacts', () => act(review)({ preventDefault() {}, currentTarget: {} }));
    const upload = (text, again, primary) =>
      button(
        text,
        async () => {
          running.prepend(
            list(await call('POST', `${base}/runs/contacts`, { books: chosen, again }), () =>
              act(review)({ preventDefault() {}, currentTarget: {} }),
            ),
          );
          return 'Uploaded. Nothing is checked before you press Start.';
        },
        primary,
      );
    fill(
      shown,
      el(
        'p',
        {},
        `${count(counts.contacts, 'contact', 'contacts')} with ${addresses(counts.addresses)}. Without an answer yet: ${counts.open}. Contacts with an address you should not write to: ${counts.flagged}.`,
      ),
      counts.open > 0 ? upload(`Upload ${addresses(counts.open)} and see the cost`, false, true) : null,
      counts.old > 0
        ? el(
            'p',
            { class: 'evorg-hint' },
            `${count(counts.old, 'answer is', 'answers are')} more than a day old and can be another by now. They stay as they are unless you check them again, which is paid again.`,
          )
        : null,
      counts.old > 0
        ? upload(`Upload ${addresses(counts.old)} to check again (at most ${credits(counts.old)})`, true, false)
        : null,
      running,
      ...cards.map((card) => contact(card)),
      cards.length === 200 ? el('p', { class: 'evorg-hint' }, 'The first 200 contacts are shown.') : null,
    );
    return '';
  };
  return [
    el('h3', {}, 'Choose the address books'),
    ...books.map((b, i) =>
      el(
        'label',
        { class: 'evorg-check' },
        boxes[i],
        `${b.name}${b.shared ? ' (shared with you)' : ''}${b.usable ? '' : ': you may not change it, so it is left out'}`,
      ),
    ),
    el('label', { class: 'evorg-check' }, all, 'Show every contact, not only those with a bad address'),
    button('Look at them (free)', review, true),
    shown,
    el('h3', {}, 'Kept answers'),
    el(
      'p',
      { class: 'evorg-hint' },
      'An address with an answer is not checked again. When you forget the answers, the next check is paid again.',
    ),
    button('Forget my answers', async () => {
      await call('DELETE', `${base}/results`);
      return 'Forgotten.';
    }),
  ];
}

async function csvPart() {
  const file = el('input', { type: 'file', accept: '.csv,text/csv', required: true });
  const column = el('input', { type: 'text', placeholder: 'found by itself' });
  const running = await lists('csv');
  return [
    el('h3', {}, 'Upload a list of contacts'),
    el(
      'form',
      {
        onsubmit: act(async () => {
          const body = new FormData();
          body.append('file', file.files[0]);
          body.append('column', column.value);
          running.prepend(list(await call('POST', `${base}/runs/csv`, body)));
          return 'Uploaded. Nothing is checked before you press Start.';
        }),
      },
      el('label', {}, 'CSV file, up to 20 MB', file),
      el('label', {}, 'Name of the column with the addresses', column),
      el('button', { type: 'submit', class: 'primary' }, 'Upload and see the cost'),
    ),
    el(
      'p',
      { class: 'evorg-hint' },
      'The whole file goes to email-validation.org, so leave out columns you do not need. It is deleted there after a while.',
    ),
    running,
  ];
}

async function formsPart() {
  const { forms: mine } = await call('GET', `${base}/forms`);
  if (mine.length === 0)
    return [
      el(
        'p',
        {},
        'None of your forms has an email question. In Forms, add a short answer and set its type to email address.',
      ),
    ];
  return mine.map((form) => {
    const question = el(
      'select',
      {},
      el('option', { value: '' }, 'Do not check'),
      ...form.questions.map((q) =>
        el('option', { value: String(q.id), selected: q.id === form.question }, q.text || `Question ${q.id}`),
      ),
    );
    const limit = el('input', { type: 'number', min: '1', max: '100000', value: String(form.day_limit ?? 100) });
    const table = el('div');
    const look = async () => {
      const { answers } = await call('GET', `${base}/forms/${form.id}/answers`);
      table.replaceChildren(
        answers.length === 0
          ? el('p', {}, 'No answer to look at.')
          : el(
              'table',
              {},
              el('tr', {}, ...['Response', 'Answer', 'Result', 'Date', ''].map((t) => el('th', {}, t))),
              ...answers.map((a) => {
                const { text, tone } =
                  a.state === 'done'
                    ? verdict({ ...a, flagged: a.status !== 'unknown' })
                    : {
                        text: a.state === 'not_checked' ? why(a.reason ?? 'timeout') : 'Waits for its check',
                        tone: 'open',
                      };
                return el(
                  'tr',
                  {},
                  el('td', {}, String(a.response)),
                  el('td', {}, String(a.answer)),
                  el('td', { class: `evorg-${tone}` }, text),
                  el('td', {}, day(a.checked_at)),
                  el(
                    'td',
                    {},
                    a.again
                      ? button(`Check again (at most ${credits(1)})`, async () => {
                          await call('POST', `${base}/forms/${form.id}/answers/${a.answer}`);
                          await look();
                          return 'It is in line for its check.';
                        })
                      : '',
                  ),
                );
              }),
            ),
      );
    };
    return el(
      'div',
      { class: 'evorg-card' },
      el('strong', {}, form.title || '(no title)'),
      ' ',
      el('a', { href: `${formsUrl}${encodeURIComponent(form.hash)}/results` }, 'Responses'),
      el('label', {}, 'Question to check after each response', question),
      el('label', {}, 'At most this many credits a day for this form', limit),
      el(
        'p',
        { class: 'evorg-hint' },
        'They also count towards the credits you can use in a day, which your administrator sets.',
      ),
      button(
        'Save: from now on each new response uses at most 1 credit',
        async () => {
          if (question.value === '') {
            await call('DELETE', `${base}/forms/${form.id}`);
            table.replaceChildren();
            return 'This form is not checked.';
          }
          await call('PUT', `${base}/forms/${form.id}`, {
            question: Number(question.value),
            dayLimit: Number(limit.value),
          });
          await look();
          return 'Saved. New responses are checked in the background.';
        },
        true,
      ),
      form.question === null ? null : button('Show the answers to look at', look),
      table,
    );
  });
}

// ---- the page ----

async function onePart(key) {
  const bytes = Uint8Array.from(atob(key), (c) => c.charCodeAt(0));
  const text = new TextDecoder().decode(bytes);
  const at = text.lastIndexOf('~');
  const node = el('div');
  const load = async () => {
    const { card } = await call('POST', `${base}/contacts/card`, { uid: text.slice(0, at), book: text.slice(at + 1) });
    node.replaceChildren(contact(card, load));
  };
  await load();
  return [el('h3', {}, 'One contact'), node];
}

function start() {
  const place = el('div');
  const parts = [['Contacts', contactsPart], ['CSV file', csvPart], ...(forms === 'yes' ? [['Forms', formsPart]] : [])];
  const open = async (part) => {
    say('Loading…');
    place.replaceChildren();
    try {
      fill(place, ...(await part()));
      say('');
    } catch (e) {
      say(why(e.message));
    }
  };
  const tabs = parts.map(([name, part]) =>
    el(
      'button',
      {
        type: 'button',
        role: 'tab',
        'aria-selected': 'false',
        onclick: (event) => {
          for (const tab of tabs) tab.setAttribute('aria-selected', String(tab === event.currentTarget));
          open(part);
        },
      },
      name,
    ),
  );
  root.append(el('div', { class: 'evorg-tabs', role: 'tablist' }, ...tabs), status, place);
  const key = /^#contact=([^&]+)$/.exec(location.hash)?.[1];
  if (key) open(() => onePart(decodeURIComponent(key)));
  else tabs[0].click();
}

// without the key, or for somebody who may not use it, the page stays as the server wrote it
if (root?.querySelector('p')?.textContent.includes('email-validation.org')) start();

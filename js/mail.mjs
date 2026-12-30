// The message window of Nextcloud Mail: a line below "To" that checks the recipients when somebody presses its button.
// Mail has no place for other apps there, so this reads what the page shows: each recipient is an element whose title is
// the address (Mail 5, RecipientListItem). It changes nothing of Mail's, stops no message and sends none.
import { addressKey } from './vcard.mjs';
import { call, credits, el, verdict, why } from './words.mjs';

const base = window.OC.generateUrl('/apps/email_validation_org');

/** The recipients of a message window, and whether Mail hides some behind "+3". */
export function recipients(composer) {
  const found = new Map();
  for (const node of composer.querySelectorAll('.ncselect__tag--recipient[title]')) {
    const email = node.getAttribute('title').trim();
    if (/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email)) found.set(addressKey(email), email);
  }
  return { emails: [...found.values()], hidden: composer.querySelector('.recipient-overflow') !== null };
}

/** The line for one message window. */
export function line(composer) {
  const answers = new Map();
  const list = el('ul');
  const status = el('span', { role: 'status' });
  const button = el('button', { type: 'button' });
  const node = el('div', { class: 'evorg-mail' }, button, ' ', status, list);
  let shown = '';

  const draw = () => {
    const { emails, hidden } = recipients(composer);
    const open = emails.filter((e) => !answers.get(e)?.status);
    const now = JSON.stringify([emails, hidden, emails.map((e) => answers.get(e) ?? null)]);
    if (now === shown) return;
    shown = now;
    node.hidden = emails.length === 0;
    button.hidden = open.length === 0;
    button.textContent = `Check ${open.length === 1 ? 'the recipient' : `${open.length} recipients`} (at most ${credits(open.length)})`;
    status.textContent = hidden ? 'Mail shows only some recipients. Press its “+” to include them all.' : '';
    list.replaceChildren(
      ...emails
        .filter((e) => answers.has(e))
        .map((e) => {
          const answer = answers.get(e);
          const { text, tone } = answer.error ? { text: why(answer.error), tone: 'open' } : verdict(answer);
          const hint = answer.suggestion ? ` Did you mean ${answer.suggestion}?` : '';
          return el('li', {}, `${e}: `, el('span', { class: `evorg-${tone}` }, text), hint);
        }),
    );
  };

  button.addEventListener('click', async (event) => {
    event.preventDefault();
    button.disabled = true;
    // the addresses the button named, one after the other
    for (const email of recipients(composer).emails.filter((e) => !answers.get(e)?.status)) {
      try {
        answers.set(email, await call('POST', `${base}/check`, { email }));
      } catch (e) {
        answers.set(email, { error: e.message });
      }
      draw();
      if (
        ['missing_key', 'not_allowed', 'day_limit', 'insufficient_credits', 'unauthorized'].includes(
          answers.get(email).error,
        )
      )
        break;
    }
    button.disabled = false;
  });
  return { node, draw };
}

const lines = new WeakMap();

function look() {
  for (const label of document.querySelectorAll('.composer-fields > label[for="to"]')) {
    const field = label.parentElement;
    const composer = field.parentElement;
    if (!lines.has(composer)) lines.set(composer, line(composer));
    const { node, draw } = lines.get(composer);
    if (node.previousElementSibling !== field) field.after(node);
    draw();
  }
}

let due = false;
new MutationObserver(() => {
  if (due) return;
  due = true;
  setTimeout(() => {
    due = false;
    look();
  }, 200);
}).observe(document.documentElement, { childList: true, subtree: true });
look();

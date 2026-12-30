// Changes to one contact card, as text: only whole lines of ours are added, and only the name of an EMAIL line is
// changed, so every other line stays byte for byte and undo() gives the card back as it was.
//
// A result is a group of five lines (EVORG1.X-EV-ADDRESS, …-STATUS, …-ACTION, …-REASON, …-CHECKED-AT). An address that
// is set aside keeps its line, its type and its group under the name X-EV-EMAIL: no app offers it any more.

const OURS = /^EVORG\d+\.X-EV-(ADDRESS|STATUS|ACTION|REASON|CHECKED-AT)[;:]/i;
const NAME = /^((?:[A-Za-z0-9-]+\.)?)(EMAIL|X-EV-EMAIL)(?=[;:])/i;

/** The card's lines with their continuations: [{ raw, text }], `raw` as it stands, `text` unfolded. */
function lines(card) {
  const out = [];
  for (const raw of card.match(/[^\n]*\n|[^\n]+$/g) ?? []) {
    const last = out.at(-1);
    if (last && /^[ \t]/.test(raw)) {
      last.raw += raw;
      last.text += raw.slice(1).replace(/\r?\n$/, '');
    } else out.push({ raw, text: raw.replace(/\r?\n$/, '') });
  }
  return out;
}

/** What follows the first colon that is not inside a quoted parameter. */
function lineValue(text) {
  let quoted = false;
  for (let i = 0; i < text.length; i++) {
    if (text[i] === '"') quoted = !quoted;
    else if (text[i] === ':' && !quoted)
      return text
        .slice(i + 1)
        .replace(/\\([\\,;])/g, '$1')
        .trim()
        .replace(/^mailto:/i, '');
  }
  return '';
}

/** The one form of an address for comparing. */
export function addressKey(address) {
  const text = address.trim();
  const at = text.lastIndexOf('@') + 1;
  const name = text.slice(0, at).replace(/[A-Z]/g, (c) => c.toLowerCase());
  const domain = text.slice(at).replace(/[^\u0530-\u1dff\u1f00-\uffff]+/g, (typed) => typed.toLowerCase());
  const own = domain.includes('\u03c2') || domain !== domain.normalize('NFC');
  return name + (own ? `${text.slice(at)} ` : domain);
}

const nameOf = (text) => NAME.exec(text)?.[2]?.toUpperCase() ?? '';

/** A new name for an EMAIL line. The name can be cut by a fold only in a card nobody writes: then it is left alone. */
const renamed = (raw, to) => raw.replace(NAME, (_, group) => group + to);

/** Folds a line at 74 bytes, never inside a character. */
function fold(text) {
  let out = '';
  let size = 0;
  for (const c of text) {
    const bytes = new TextEncoder().encode(c).length;
    if (size + bytes > 74) {
      out += '\r\n ';
      size = 1;
    }
    out += c;
    size += bytes;
  }
  return `${out}\r\n`;
}

const escaped = (value) => value.replace(/[\\,;]/g, '\\$&').replace(/[\r\n]+/g, ' ');

const without = (all) => all.filter((l) => !OURS.test(l.text));

const joined = (all) => all.map((l) => l.raw).join('');

/** What of ours stands in a card: how many results, and the addresses set aside. */
export function state(card) {
  const all = lines(card);
  return {
    marked: all.filter((l) => /^EVORG\d+\.X-EV-ADDRESS[;:]/i.test(l.text)).length,
    aside: all.filter((l) => nameOf(l.text) === 'X-EV-EMAIL').map((l) => lineValue(l.text)),
  };
}

/** The card with these results in it, in place of older ones of ours. `answers`: [{ email, status, action, reason, checked_at }]. */
export function mark(card, answers) {
  const all = without(lines(card));
  const end = all.findLastIndex((l) => /^END:VCARD\s*$/i.test(l.text));
  if (end < 0) throw new Error('unexpected_response');
  const added = answers.flatMap((a, i) => {
    const line = (name, value) => (value ? [fold(`EVORG${i + 1}.X-EV-${name}:${escaped(value)}`)] : []);
    return [
      ...line('ADDRESS', a.email),
      ...line('STATUS', a.status),
      ...line('ACTION', a.action),
      ...line('REASON', a.reason),
      ...line('CHECKED-AT', new Date(a.checked_at * 1000).toISOString()),
    ];
  });
  return joined([...all.slice(0, end), ...added.map((raw) => ({ raw })), ...all.slice(end)]);
}

/** The card with these addresses set aside. */
export function setAside(card, emails) {
  const keys = new Set(emails.map(addressKey));
  return joined(
    lines(card).map((l) =>
      nameOf(l.text) === 'EMAIL' && keys.has(addressKey(lineValue(l.text))) ? { raw: renamed(l.raw, 'X-EV-EMAIL') } : l,
    ),
  );
}

/** The card without anything of ours: the results gone, every address back in its line. */
export function undo(card) {
  return joined(
    without(lines(card)).map((l) => (nameOf(l.text) === 'X-EV-EMAIL' ? { raw: renamed(l.raw, 'EMAIL') } : l)),
  );
}

/**
 * Reads a card, changes it and writes it back, over the server's own CardDAV address: the server decides whether the
 * person may write, and refuses the change when somebody else changed the card in between.
 */
export async function patch(url, change) {
  const headers = { requesttoken: window.OC.requestToken };
  const got = await fetch(url, { headers });
  if (!got.ok) throw new Error(got.status === 404 ? 'not_found' : 'card_unreadable');
  const etag = got.headers.get('ETag');
  if (!etag) throw new Error('card_unreadable');
  const before = await got.text();
  const after = change(before);
  if (after !== before) {
    const put = await fetch(url, {
      method: 'PUT',
      headers: { ...headers, 'Content-Type': 'text/vcard; charset=utf-8', 'If-Match': etag },
      body: after,
    });
    if (!put.ok) throw new Error(put.status === 412 ? 'card_changed' : 'card_refused');
  }
  return state(after);
}

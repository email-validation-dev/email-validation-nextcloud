// What the app says about an answer or a failure, in one place for every page.

const REASONS = {
  not_an_address: 'This is not an email address.',
  missing_key: 'No API key is set. Ask your administrator.',
  bad_region: 'No region is chosen, US or EU, so nothing is checked. An administrator chooses it in the settings.',
  asked_just_now: 'This address was asked for a moment ago. Try again in half a minute.',
  day_limit: 'The limit of credits for today is reached.',
  not_allowed: 'You may not use this app. Ask your administrator.',
  not_found: 'It is not there any more.',
  nothing_to_check: 'Every address in these address books has an answer already.',
  too_many: 'These address books hold more than 20,000 open addresses. Choose fewer at once.',
  empty_file: 'The file is empty or did not arrive.',
  too_large: 'The file is larger than 20 MB, or than your server accepts.',
  upload_cut_off: 'The upload was cut off. Nothing was checked. Remove it and upload again.',
  list_open: 'Another list of your contacts is open. Let it end or remove it first, so no address is paid twice.',
  list_ended: 'The list has ended or is about to, so it was not removed. Its results come in a moment.',
  not_stopped: 'The list could not be stopped or removed now. If it runs, it may go on. Try again in a few minutes.',
  not_ready: 'The list is not ready yet.',
  cost_changed: 'The cost is not the one you saw. Look again, then start.',
  no_email_question: 'This question does not ask for an email address any more.',
  bad_limit: 'Choose a whole number of credits a day, 1 or more.',
  bad_group: 'This group does not exist.',
  not_confirmed: 'Not saved: the password was not confirmed.',
  bad_key: 'This does not look like an API key.',
  timeout: 'No answer in time, so the address is not checked. The try may have used a credit.',
  connection_error: 'The service could not be reached, so nothing is known.',
  unexpected_response: 'The service sent an answer the app does not understand. The try may have used a credit.',
  unauthorized: 'The service refuses the API key. Ask your administrator.',
  forbidden: 'The API key lacks a permission. Ask your administrator.',
  insufficient_credits: 'Not enough credits.',
  key_daily_cap: 'The daily cap of the API key is reached.',
  rate_limited: 'Too many checks at once. Try again in a minute.',
  upstream_capacity: 'The service is busy, so the address is not checked. Try again in a few minutes.',
  service_unavailable: 'The service is not available, so nothing is checked. Try again in a few minutes.',
  abuse_throttled: 'Too many checks at once. Try again in a minute.',
  payload_too_large: 'The list is too large.',
  conflict: 'Too many lists are waiting. Start or remove one first.',
  email_column_not_found: 'No column with email addresses was found. Give its name and upload the file again.',
  invalid_csv: 'The file is not a CSV file the service can read.',
  too_many_rows: 'The file has too many rows.',
  card_unreadable: 'The contact could not be read.',
  card_changed: 'Somebody changed this contact a moment ago. Look again, then repeat it.',
  card_refused: 'Your server did not accept the change to this contact.',
};

/** A sentence for an error code. */
export function why(code) {
  return Object.hasOwn(REASONS, code) ? REASONS[code] : `Something went wrong (${code}).`;
}

/** What to do with an address, in a few words, and the facts behind it. `null`: no answer. */
export function verdict(answer) {
  if (!answer?.status) return { text: 'Not checked', tone: 'open' };
  const facts = answer.reason ? `${answer.status}, ${answer.reason}` : answer.status;
  if (answer.flagged) return { text: `Do not write to it (${facts})`, tone: 'bad' };
  if (answer.status === 'unknown') return { text: `No clear answer yet (${facts})`, tone: 'open' };
  if (answer.action === 'send') return { text: `Fine (${facts})`, tone: 'good' };
  return { text: `Take care (${facts})`, tone: 'care' };
}

/** A number with its word: `1 address`, `2,000 addresses`. */
export const count = (n, one, many) => `${n.toLocaleString('en-US')} ${n === 1 ? one : many}`;

export const credits = (n) => count(n, 'credit', 'credits');

export const addresses = (n) => count(n, 'address', 'addresses');

/** An element with properties and children; text always goes in as text. */
export function el(name, props = {}, ...children) {
  const node = document.createElement(name);
  for (const [key, value] of Object.entries(props)) {
    if (key === 'class') node.className = value;
    else if (key.startsWith('on')) node.addEventListener(key.slice(2), value);
    else if (key in node && key !== 'list') node[key] = value;
    else node.setAttribute(key, value);
  }
  node.append(...children.filter((c) => c !== null && c !== undefined));
  return node;
}

/** One call to our own server; a failure is an Error whose message is the code. */
export async function call(method, url, body) {
  const headers = { requesttoken: window.OC.requestToken, Accept: 'application/json' };
  const form = body instanceof FormData;
  if (body && !form) headers['Content-Type'] = 'application/json';
  let response;
  try {
    response = await fetch(url, { method, headers, body: form ? body : body && JSON.stringify(body) });
  } catch {
    throw new Error('connection_error');
  }
  const answer = await response.json().catch(() => null);
  // our own server always answers in JSON: a page without it, also one with 200, is not its answer
  if (!response.ok || answer === null)
    throw new Error(typeof answer?.error === 'string' ? answer.error : 'unexpected_response');
  return answer;
}

// The Contacts app: a "Check email" link in the head of the open contact. It leads to our page, where the cost stands
// before anything is checked. The open contact is in the page's address: …/apps/contacts/<group>/<base64 of uid~book>.
import { el } from './words.mjs';

const page = window.OC.generateUrl('/apps/email_validation_org/');

/** The key of the open contact, or null. */
export function openContact(path) {
  const key = /\/apps\/contacts\/[^/]+\/([^/?#]+)\/?$/.exec(path)?.[1];
  if (!key) return null;
  try {
    const plain = decodeURIComponent(key);
    return atob(plain).includes('~') ? plain : null;
  } catch {
    return null;
  }
}

function look() {
  const place = document.querySelector('.contact-header__quick-actions');
  const old = document.querySelector('.evorg-contact');
  const key = openContact(location.pathname);
  if (!place || !key) {
    old?.remove();
    return;
  }
  const href = `${page}#contact=${encodeURIComponent(key)}`;
  if (old?.parentElement === place) {
    if (old.getAttribute('href') !== href) old.setAttribute('href', href);
    return;
  }
  old?.remove();
  place.append(el('a', { class: 'button evorg-contact', href }, 'Check email'));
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

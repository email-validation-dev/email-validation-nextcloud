// The settings of an administrator.
import { call, credits, why } from './words.mjs';

const root = document.getElementById('evorg-admin');
const form = root?.querySelector('form');

if (form) {
  const status = root.querySelector('[role=status]');
  const { url } = root.dataset;
  // by name, or by id: the key has an id only
  const field = (name) => form.elements.namedItem(name);
  const run = (work) => async (event) => {
    event.preventDefault();
    status.textContent = 'Working…';
    try {
      status.textContent = await work();
    } catch (e) {
      status.textContent = why(e.message);
    }
  };
  /** Nextcloud asks for the password again when the sign-in is not recent. */
  const confirmed = () =>
    new Promise((resolve, reject) => {
      window.OC.PasswordConfirmation.requirePasswordConfirmation(resolve, {}, () => reject(new Error('not_confirmed')));
    });
  const save = async (apiKey) => {
    await confirmed();
    const { hasKey } = await call('PUT', url, {
      ...(apiKey === null ? {} : { apiKey }),
      region: field('region').value,
      group: field('group').value,
      dayLimit: Number(field('dayLimit').value),
      stopOnRemove: field('stopOnRemove').checked,
      buttons: field('buttons').checked,
    });
    field('evorg-api-key').value = '';
    field('evorg-api-key').placeholder = hasKey ? 'A key is saved' : 'ev_live_…';
    field('test').disabled = !hasKey;
    field('remove').disabled = !hasKey;
  };
  form.addEventListener(
    'submit',
    run(async () => {
      await save(field('evorg-api-key').value.trim() || null);
      return 'Saved.';
    }),
  );
  field('test').addEventListener(
    'click',
    run(async () => `The key works. ${credits((await call('POST', `${url}/test`)).balance)} left.`),
  );
  field('remove').addEventListener(
    'click',
    run(async () => {
      await save('');
      return 'The key is deleted. Nothing is checked any more.';
    }),
  );
}

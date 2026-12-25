// Phase 3e Task 2 (fix round 1): blocks/shared/settings.js is the one import a view needs. Importing it points request()
// at the site's API and sets the language of the formats. @wordpress/interactivity exists only in WordPress: a stand-in
// answers what Frontend\\Blocks::shell() printed.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { registerHooks } from 'node:module';

const PRINTED = { rest: 'https://studio.test/wp-json/ishot/v1/', locale: 'fr-FR', units: { hour: '%s h', hours: '%s h', minutes: '%s min' } };
const stand_in = `export const getConfig = (name) => (name === 'ishot/booking' ? ${JSON.stringify(PRINTED)} : {});`;
registerHooks({
  resolve: (specifier, context, next) =>
    specifier === '@wordpress/interactivity' ? { url: `data:text/javascript,${encodeURIComponent(stand_in)}`, shortCircuit: true } : next(specifier, context),
});

test('one import gives the settings, a request() that knows the address, and formats in the site\'s language', async (t) => {
  const shared = await import('../../wordpress/wp-content/plugins/ishot-booking/blocks/shared/settings.js');
  assert.deepEqual(shared.settings, PRINTED);
  const urls = [];
  t.mock.method(globalThis, 'fetch', async (url) => {
    urls.push(url);
    return new Response('[]', { status: 200 });
  });
  assert.equal((await shared.request('/services')).kind, 'ok');
  assert.deepEqual(urls, ['https://studio.test/wp-json/ishot/v1/services']);
  assert.match(shared.newKey(), /^[0-9a-f]{32}$/);
  assert.deepEqual([shared.dateLong('2026-12-14'), shared.duration(150)], ['lundi 14 décembre 2026', '2 h 30 min']);
  for (const name of ['time', 'range', 'money', 'dateShort', 'monthName']) assert.equal(typeof shared[name], 'function', name);
});

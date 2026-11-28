const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const { test } = require('node:test');
const { runInNewContext } = require('node:vm');

const source = readFileSync(join(__dirname, '../module/muchat/views/js/widget.js'), 'utf8');

async function loadWidget(membersOnly, identity) {
  const calls = [];
  const window = {addEventListener() {}};
  const settings = {membersOnly, websiteToken: 'example', baseUrl: 'https://widget.example', identity: '/identity'};
  const document = {
    querySelector: () => ({content: JSON.stringify(settings)}),
    createElement: () => ({}),
    head: {
      appendChild(script) {
        calls.push(script.src);
        window.muchatSDK = {
          run() { calls.push('run'); return {setUser(jwt) { calls.push(jwt); }}; }
        };
        script.onload();
      }
    }
  };
  await runInNewContext(source, {
    document, window, AbortController, setTimeout, clearTimeout,
    localStorage: {getItem: () => null, setItem() {}},
    fetch: async (path, options) => {
      assert.equal(path, settings.identity);
      assert.equal(options.cache, 'no-store');
      if (identity instanceof Error) throw identity;
      return {ok: true, json: async () => identity};
    }
  });
  return calls;
}

test('cached members-only HTML cannot start the SDK after logout or an identity outage', async () => {
  for (const identity of [{}, new Error('offline')]) {
    assert.deepEqual(await loadWidget(true, identity), []);
  }
});

test('members start the SDK with their signed identity and public pages allow guests', async () => {
  assert.deepEqual(await loadWidget(true, {user_jwt: 'signed', subject: '42'}), ['https://widget.example/sdk.js', 'run', 'signed']);
  assert.deepEqual(await loadWidget(false, {}), ['https://widget.example/sdk.js', 'run']);
});

test('audience gating still allows anonymous member chat with identification disabled', async () => {
  assert.deepEqual(await loadWidget(true, {member: true, subject: 'local-only'}), ['https://widget.example/sdk.js', 'run']);
});

test('a second tab destroys the member widget before waiting for native logout to finish', async () => {
  const events = {};
  const actions = [];
  let reads = 0;
  const config = {websiteToken: 'test', baseUrl: 'https://widget.example', identity: '/identity', membersOnly: true};
  const window = {
    addEventListener(name, fn) { events[name] = fn; },
    location: {reload() { actions.push('reload'); }},
    muchatSDK: {run() { return {setUser() {}, destroy() { actions.push('destroy'); }}; }}
  };
  await runInNewContext(source, {
    window, document: {querySelector: () => ({content: JSON.stringify(config)})},
    localStorage: {getItem: () => 'member', setItem() {}},
    fetch: async () => ({ok: true, json: async () => ++reads <= 2 ? {subject: 'member', user_jwt: 'signed'} : {}}),
    AbortController, setTimeout, clearTimeout
  });
  await events.storage({key: 'muchat-prestashop:test', newValue: ''});
  assert.equal(reads, 3);
  assert.deepEqual(actions, ['destroy', 'reload']);
});

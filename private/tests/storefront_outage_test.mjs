/* Fixit Drive — P2 unit test: safe checkout during an API outage.
   Loads public_html/api.js in Node with a minimal DOM/browser stub and a
   BASE pointing at a dead port, then asserts the production behaviour:

     1. with the API expected and down, ACT["place-order"] NEVER calls the
        demo checkout (origPlace) — the buyer gets a clear message and the
        basket is kept (S.cart untouched, no local order pushed);
     2. the same click recovers automatically once the service answers
        (bootstrap comes back): exactly ONE server order is created and the
        confirmation navigation happens only after the order is saved.

   Run:  node private/tests/storefront_outage_test.mjs
   Exit 0 = pass. */
import { readFileSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { createServer } from 'node:http';

const PKG = new URL('../..', import.meta.url).pathname;   // repo root
let PASS = 0, FAIL = 0;
const step = (name, cond) => {
  if (cond) { PASS++; console.log('  [PASS] ' + name); }
  else { FAIL++; console.log('  [FAIL] ' + name); }
};

/* ---- tiny configurable backend: /api/bootstrap answers only when "up" ---- */
let backendUp = false;
let orderCalls = 0;
const backend = createServer((req, res) => {
  if (!backendUp) { res.destroy(); return; }               // connection reset = outage
  const url = new URL(req.url, 'http://x');
  const send = (obj) => { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify(obj)); };
  if (url.pathname === '/api/bootstrap') {
    return send({ ok: true, catalog: { cats: [], carDB: {}, sellers: [], parts: [], coupons: [] }, store: { name: 'Fixit Drive' }, pay: null });
  }
  if (url.pathname === '/api/orders' && req.method === 'POST') {
    orderCalls++;
    let body = '';
    req.on('data', c => body += c);
    req.on('end', () => send({ ok: true, order: { id: 'FDX-TEST-0001', date: '2026-12-07', items: [], status: 1, total: 500, pay: 'cod' } }));
    return;
  }
  res.writeHead(404, { 'Content-Type': 'application/json' });
  res.end(JSON.stringify({ ok: false, error: 'not_found' }));
});
await new Promise(r => backend.listen(0, '127.0.0.1', r));
const PORT = backend.address().port;

/* ---- browser stubs ---- */
const toasts = [];
let navigatedTo = null;
const savedStore = {};
global.localStorage = {
  getItem: k => (k in savedStore ? savedStore[k] : null),
  setItem: (k, v) => { savedStore[k] = String(v); },
  removeItem: k => { delete savedStore[k]; },
};
global.location = { hostname: 'fixitdrive.example', hash: '#/cart' };
global.window = global;
global.document = {
  addEventListener: () => {},
  getElementById: () => null,
  querySelector: () => null,
  querySelectorAll: () => [],
  createElement: () => ({ style: {}, head: { appendChild: () => {} }, addEventListener: () => {} }),
  head: { appendChild: () => {} },
  body: { appendChild: () => {} },
};

/* the storefront globals api.js references at call time */
let origPlaceCalls = 0;
global.SH = undefined;
global.DB = { cats: [], carDB: {}, sellers: [], parts: [], coupons: [] };
global.S = {
  cart: [{ pid: 'P01', q: 1 }], coupon: null, wish: [], orders: [],
  addresses: [], co: { phone: '9876543210', step: 2, addr: { name: 'Test', pin: '411001' }, pay: 'cod', wa: false, otpOk: true },
  vehicles: [], veh: null, fitDraft: {}, pin: '411001', fitFails: [],
};
global.ACT = {
  'place-order': function () { origPlaceCalls++; },          // demo checkout — must NOT run
  'otp-send': function () {}, 'otp-verify': function () {}, 'otp-auto': function () {}, 'wish': function () {},
};
global.t = (k) => k;
global.toast = (msg, kind) => { toasts.push({ msg, kind }); };
global.esc = (s) => String(s);
global.$ = () => null;
global.cartTotals = () => ({ sub: 500, disc: 0, fee: 0, total: 500 });
global.cartGroups = () => global.S.cart.length
  ? [{ items: global.S.cart.map(c => ({ c, p: { id: c.pid }, of: { seller: 's3', cond: 'OEM' } })) }]
  : [];   /* derives from S.cart exactly like the real storefront */
global.activeVeh = () => null;
global.vehLabel = (v) => '';
global.save = () => {};
global.render = () => {};
global.go = (h) => { navigatedTo = h; };
global.fetch = global.fetch;   // node 18+ native fetch

/* force api.js to expect the API at the (currently dead) backend,
   with an already-verified session (token) like a real returning buyer */
savedStore['sh_api_base'] = 'http://127.0.0.1:' + PORT;
savedStore['fd_token'] = 'test-token';

/* ---- load api.js exactly as the browser would ---- */
const src = readFileSync(PKG + 'public_html/api.js', 'utf8');
try {
  new Function(src)();      // runs the IIFE: installs overrides, hydrate() fails (API down)
} catch (e) {
  console.log('FATAL: api.js threw while loading: ' + e.message);
  process.exit(1);
}
await new Promise(r => setTimeout(r, 100));   // let hydrate() fail

console.log('== P2: API outage behaviour ==');
step('API is expected for this host (not github.io)', global.SH_API.apiExpected === true);
step('hydration correctly reports the API as down (SH.on=false)', global.SH_API.on === false);

/* 1. place-order during the outage */
await global.ACT['place-order']();
await new Promise(r => setTimeout(r, 50));
step('demo checkout (origPlace) NOT invoked during outage', origPlaceCalls === 0);
step('buyer shown a clear message', toasts.some(x => /unreachable|basket is saved/i.test(x.msg)));
step('basket kept (S.cart unchanged)', global.S.cart.length === 1);
step('no local fake order pushed into history', global.S.orders.length === 0);
step('no confirmation navigation during outage', navigatedTo === null);

/* 2. otp-send during the outage must also refuse the demo path */
toasts.length = 0;
await global.ACT['otp-send']();
await new Promise(r => setTimeout(r, 50));
step('otp-send blocked with outage message (no demo OTP)', toasts.some(x => /unreachable/i.test(x.msg)));

/* 3. service returns — the SAME click places exactly one server order */
backendUp = true;
toasts.length = 0;
await global.ACT['place-order']();
await new Promise(r => setTimeout(r, 150));
step('service back: exactly one server order placed', orderCalls === 1);
step('confirmation navigation only after the order was saved', navigatedTo === '#/order/FDX-TEST-0001?new=1');
step('basket cleared after the real order', global.S.cart.length === 0);

/* 4. double-click while API is up must not create two orders (button gate is
      server-side too, but the client path must not auto-retry) */
await global.ACT['place-order']();
await new Promise(r => setTimeout(r, 100));
step('empty basket after checkout: no second order', orderCalls === 1);

backend.close();
console.log(`\n${PASS} passed, ${FAIL} failed`);
process.exit(FAIL ? 1 : 0);

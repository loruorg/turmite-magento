// End-to-end test of a shop that dev/shop.sh started, against a Turmite server in demo mode.
//
//   node dev/e2e.mjs            TURMITE_URL, TURMITE_API_KEY, TURMITE_IPN_SECRET and SHOP_URL must be set, and
//                               TESTBED must be a command that takes "pay ORDER [COIN] [FRACTION]" and "action ORDER refunded".
//
// Each order goes through the REST or GraphQL checkout of Magento, and the result is read back from its REST API.
import { execFile } from 'node:child_process';
import { createHmac } from 'node:crypto';
import { promisify } from 'node:util';
import assert from 'node:assert/strict';

const run = promisify(execFile);
const { TURMITE_URL, TURMITE_API_KEY, TURMITE_IPN_SECRET, TESTBED, SHOP_URL = 'http://localhost:18310' } = process.env;
// One call at a time, because the command keeps one dashboard session in a file.
let last = Promise.resolve();
const testbed = (...args) => (last = last.catch(() => {}).then(async () => JSON.parse((await run(TESTBED, args)).stdout)));
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

async function http(url, { method = 'GET', body, token } = {}) {
  const res = await fetch(url, {
    method,
    headers: { 'content-type': 'application/json', ...(token ? { authorization: `Bearer ${token}` } : {}) },
    body: body === undefined ? undefined : typeof body === 'string' ? body : JSON.stringify(body),
  });
  const text = await res.text();
  let data = text;
  try { data = JSON.parse(text); } catch {}
  return { status: res.status, data };
}
async function rest(path, options) {
  const { status, data } = await http(`${SHOP_URL}/rest/V1/${path}`, options);
  assert.equal(status, 200, `${path}: ${status} ${JSON.stringify(data).slice(0, 600)}`);
  return data;
}

const admin = await rest('integration/admin/token', { method: 'POST', body: { username: 'admin', password: 'turmite-shop-1' } });
const SKU = 'notebook';

const address = { firstname: 'Ada', lastname: 'Byron', street: ['1 Main St'], city: 'Austin', region: 'Texas', region_id: 57, region_code: 'TX', postcode: '78701', country_id: 'US', telephone: '5125550100', email: 'ada@example.com' };

async function cart() {
  const id = await rest('guest-carts', { method: 'POST' });
  await rest(`guest-carts/${id}/items`, { method: 'POST', body: { cartItem: { quote_id: id, sku: SKU, qty: 2 } } });
  await rest(`guest-carts/${id}/shipping-information`, { method: 'POST', body: { addressInformation: { shipping_address: address, billing_address: address, shipping_method_code: 'flatrate', shipping_carrier_code: 'flatrate' } } });
  return id;
}
await cart();
async function place() {
  const placed = await rest(`guest-carts/${await cart()}/turmite-order`, { method: 'POST' });
  assert.match(placed.invoice_url, /\/i\/[\w-]+$/);
  return placed;
}
const order = (id) => rest(`orders/${id}`, { token: admin });
async function until(id, check, what) {
  let last;
  for (let i = 0; i < 40; i++) {
    last = await order(id);
    if (check(last)) return last;
    await sleep(500);
  }
  assert.fail(`${what}: ${last.state}/${last.status}, paid ${last.total_paid}`);
}
const notes = (o) => o.status_histories.map((h) => h.comment).join('\n');
const salable = () => rest(`inventory/get-product-salable-quantity/${SKU}/1`, { token: admin });

async function payment(number) {
  const res = await fetch(`${TURMITE_URL}/v1/payment?order_id=${number}&limit=1&orderBy=desc`, { headers: { 'x-api-key': TURMITE_API_KEY } });
  const [data] = (await res.json()).data;
  return { ...data, purchase_id: String(data.purchase_id) };
}
function ipn(body, { secret = TURMITE_IPN_SECRET, path = 'turmite/ipn/index/store_id/1/' } = {}) {
  const raw = typeof body === 'string' ? body : JSON.stringify(body);
  const time = Math.floor(Date.now() / 1000);
  return fetch(`${SHOP_URL}/${path}`, {
    method: 'POST',
    body: raw,
    redirect: 'manual',
    headers: { 'content-type': 'application/json', 'x-turmite-timestamp': String(time), 'x-turmite-signature': `v1=${createHmac('sha256', secret).update(`${time}.${raw}`).digest('hex')}` },
  }).then((r) => r.status);
}
/** Makes a payment for the invoice of an order, as the customer does when they select the coin. */
async function choose(placed, coin = 'btc') {
  const invoice = (await order(placed.order_id)).payment.additional_information.find((x) => /^\d+$/.test(x));
  const res = await fetch(`${TURMITE_URL}/v1/invoice-payment`, { method: 'POST', headers: { 'content-type': 'application/json', 'x-api-key': TURMITE_API_KEY }, body: JSON.stringify({ iid: invoice, pay_currency: coin }) });
  assert.equal(res.status, 201, await res.text());
}

const tests = {
  async 'paid order'() {
    const p = await place();
    assert.equal((await order(p.order_id)).state, 'pending_payment');
    const paid = await testbed('pay', p.order_number);
    const o = await until(p.order_id, (x) => x.state === 'processing', 'paid');
    assert.equal(o.total_paid, o.grand_total);
    assert.equal(o.payment.last_trans_id, String(paid.payment_id));
    assert.equal(o.status, 'processing');
    const again = await payment(p.order_number);
    assert.equal(await ipn(again), 200);
    assert.equal(notes(await order(p.order_id)).match(/ finished:/g).length, 1);
    // A progress update that arrives after the last one does not change the details.
    assert.equal(await ipn({ ...again, payment_status: 'confirming', updated_at: '2026-01-01T00:00:00.000Z' }), 200);
    const late = await order(p.order_id);
    assert.equal(late.state, 'processing');
    assert.ok(late.payment.additional_information.includes('finished'));
  },
  async 'half, then the rest'() {
    const p = await place();
    await testbed('pay', p.order_number, 'btc', '0.5');
    const held = await until(p.order_id, (x) => x.state === 'holded', 'held');
    assert.match(notes(held), /partially paid/);
    await testbed('pay', p.order_number, 'btc', '0.5');
    const o = await until(p.order_id, (x) => x.state === 'processing', 'paid');
    assert.equal(o.total_paid, o.grand_total);
  },
  async 'refunded order'() {
    const p = await place();
    await testbed('pay', p.order_number);
    await until(p.order_id, (x) => x.state === 'processing', 'paid');
    await testbed('action', p.order_number, 'refunded');
    const o = await until(p.order_id, (x) => x.state === 'closed', 'refunded');
    assert.equal(o.total_refunded, o.grand_total);
    // An IPN that comes late does not change it.
    assert.equal(await ipn({ ...(await payment(p.order_number)), payment_status: 'finished' }), 200);
    assert.equal((await order(p.order_id)).state, 'closed');
  },
  async 'wrong signature, body, order and store'() {
    const p = await place();
    await choose(p);
    const body = { ...(await payment(p.order_number)), payment_status: 'finished' };
    assert.equal(await ipn(body, { secret: 'wrong' }), 401);
    assert.equal(await ipn('payment_id=1'), 400);
    assert.equal(await ipn({ ...body, order_id: '999999999' }), 404);
    assert.equal(await ipn(body, { path: 'turmite/ipn/index/store_id/77/' }) >= 401, true);
    assert.equal((await fetch(`${SHOP_URL}/turmite/ipn/index/store_id/1/`, { method: 'POST', body: JSON.stringify(body) })).status, 401);
    assert.equal(await ipn({ event: 'test', delivery_id: 'a', created_at: 1, data: { message: 'Test' } }), 200);
    assert.equal((await order(p.order_id)).state, 'pending_payment');
  },
  async 'wrong amount, currency and invoice'() {
    for (const change of [{ price_amount: 1 }, { price_currency: 'eur' }, { invoice_id: 1 }]) {
      const p = await place();
      await choose(p);
      assert.equal(await ipn({ ...(await payment(p.order_number)), payment_status: 'finished', ...change }), 200);
      const o = await order(p.order_id);
      assert.equal(o.state, 'holded');
      assert.equal(o.total_paid ?? 0, 0);
      assert.match(notes(o), new RegExp(`does not agree with the order: ${Object.keys(change)[0]}`));
    }
  },
  async 'the same IPN eight times at the same moment'() {
    const p = await place();
    await choose(p);
    const body = { ...(await payment(p.order_number)), payment_status: 'finished', actually_paid: 0.001 };
    const statuses = await Promise.all(Array.from({ length: 8 }, () => ipn(body)));
    assert.deepEqual(statuses, Array(8).fill(200));
    const o = await order(p.order_id);
    assert.equal(o.total_paid, o.grand_total);
    const invoices = await rest(`invoices?searchCriteria[filter_groups][0][filters][0][field]=order_id&searchCriteria[filter_groups][0][filters][0][value]=${p.order_id}`, { token: admin });
    assert.equal(invoices.total_count, 1);
    assert.equal(notes(o).match(/ finished:/g).length, 1);
  },
  async 'late payment of an expired order'() {
    const p = await place();
    await choose(p);
    const before = await salable();
    assert.equal(await ipn({ ...(await payment(p.order_number)), payment_status: 'expired' }), 200);
    assert.equal((await order(p.order_id)).state, 'canceled');
    assert.equal(await salable(), before + 2);
    await testbed('pay', p.order_number);
    const o = await until(p.order_id, (x) => x.state === 'processing', 'paid late');
    assert.equal(o.total_paid, o.grand_total);
    assert.equal(o.items[0].qty_canceled, 0);
    assert.equal(o.items[0].qty_invoiced, 2);
    assert.equal(await salable(), before);
  },
  async 'an older payment does not undo a paid order'() {
    const p = await place();
    await choose(p, 'eth');
    const older = await payment(p.order_number);
    await testbed('pay', p.order_number, 'btc');
    await until(p.order_id, (x) => x.state === 'processing', 'paid');
    for (const status of ['expired', 'refunded', 'partially_paid']) {
      assert.equal(await ipn({ ...older, payment_status: status }), 200);
    }
    assert.equal((await order(p.order_id)).state, 'processing');
  },
  async 'GraphQL placement returns the invoice URL'() {
    const id = await cart();
    const graphql = async (query) => {
      const { data } = await http(`${SHOP_URL}/graphql`, { method: 'POST', body: { query } });
      assert.equal(data.errors, undefined, JSON.stringify(data.errors));
      return data.data;
    };
    const methods = (await graphql(`{ cart(cart_id: "${id}") { available_payment_methods { code title } } }`)).cart.available_payment_methods;
    assert.ok(methods.some((m) => m.code === 'turmite' && m.title === 'Crypto'));
    await graphql(`mutation { setGuestEmailOnCart(input: { cart_id: "${id}", email: "${address.email}" }) { cart { id } } }`);
    await graphql(`mutation { setPaymentMethodOnCart(input: { cart_id: "${id}", payment_method: { code: "turmite" } }) { cart { id } } }`);
    const { placeOrder } = await graphql(`mutation { placeOrder(input: { cart_id: "${id}" }) { turmite_invoice_url orderV2 { number } errors { message } } }`);
    assert.match(placeOrder.turmite_invoice_url, /\/i\/[\w-]+$/, JSON.stringify(placeOrder));
  },
  async 'the standard REST placement also works'() {
    const id = await cart();
    const orderId = await rest(`guest-carts/${id}/payment-information`, { method: 'POST', body: { email: address.email, paymentMethod: { method: 'turmite' }, billingAddress: address } });
    const o = await order(orderId);
    assert.equal(o.state, 'pending_payment');
    assert.ok(o.payment.additional_information.some((x) => String(x).includes('/i/')));
  },
};

const only = process.argv[2];
let failed = 0;
async function check(name) {
  const start = Date.now();
  try {
    await tests[name]();
    console.log(`ok    ${name} (${((Date.now() - start) / 1000).toFixed(1)} s)`);
  } catch (error) {
    failed++;
    console.log(`FAIL  ${name}\n      ${String(error.message).slice(0, 400)}`);
  }
}
const names = Object.keys(tests).filter((name) => !only || name.includes(only));
// The late payment test counts the stock, so no other test may place an order at the same time.
const alone = names.filter((name) => name.startsWith('late'));
const queue = names.filter((name) => !alone.includes(name));
await Promise.all(Array.from({ length: 4 }, async () => {
  while (queue.length) await check(queue.shift());
}));
for (const name of alone) await check(name);
process.exit(failed ? 1 : 0);

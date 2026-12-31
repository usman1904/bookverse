// POST /api/orders/ places an order. GET /api/orders/?id=..&code=.. tracks it.
const sheet = require('./_sheet');
const hits = new Map(); // Simple limit per visitor: 10 requests a minute on each server instance.
function tooMany(ip) {
  const now = Date.now(), list = (hits.get(ip) || []).filter(t => now - t < 60000);
  list.push(now); hits.set(ip, list);
  if (hits.size > 5000) hits.clear();
  return list.length > 10;
}
const text = (v, max) => typeof v === 'string' && v.trim().length > 0 && v.trim().length <= max;
const say = {
  out_of_stock: r => `Only ${r.left} left of "${r.title}". Please change the quantity.`,
  unknown_book: () => 'One book in the cart is no longer sold.',
  daily_limit: () => 'The demo has reached its order limit for today.',
  not_found: () => 'No order matches this number and code.'
};
module.exports = async (req, res) => {
  res.setHeader('Cache-Control', 'no-store');
  if (tooMany(String(req.headers['x-forwarded-for'] || '').split(',')[0])) return res.status(429).json({ message: 'Too many requests. Please wait a minute.' });
  let r;
  if (req.method === 'GET') {
    const { id, code } = req.query;
    if (!/^WEB-\d{4,}$/.test(id || '') || !/^[0-9a-f]{8}$/.test(code || '')) return res.status(400).json({ message: 'Please check the order number and code.' });
    r = await sheet('track', { id, code });
  } else if (req.method === 'POST') {
    const origin = req.headers.origin;
    if (origin) { let host = ''; try { host = new URL(origin).host; } catch {} if (host !== req.headers.host) return res.status(403).json({ message: 'Not allowed.' }); }
    let b; try { b = req.body; } catch { b = null; }
    const okItems = b && Array.isArray(b.items) && b.items.length > 0 && b.items.length <= 10 && b.items.every(i => i && /^BV-\d{13}(-(paperback|hardcover))?$/.test(i.key) && Number.isInteger(i.qty) && i.qty >= 1 && i.qty <= 5) && new Set(b.items.map(i => i.key)).size === b.items.length;
    if (!okItems || !text(b.name, 60) || !text(b.city, 60) || !['cod', 'sandbox'].includes(b.payment) || !/^[0-9a-f-]{36}$/.test(b.ref || '')) return res.status(400).json({ message: 'Please check your details. The limit is 5 copies of each book.' });
    r = await sheet('webOrder', { ref: b.ref, name: b.name.trim(), city: b.city.trim(), payment: b.payment === 'cod' ? 'Cash on Delivery' : 'Sandbox', items: b.items.map(i => ({ key: i.key, qty: i.qty })) });
  } else return res.status(405).json({ message: 'Not allowed.' });
  if (r.ok) { const { ok, ...out } = r; return res.status(req.method === 'POST' ? 201 : 200).json(out); }
  if (say[r.error]) return res.status(r.error === 'not_found' ? 404 : 409).json({ message: say[r.error](r) });
  res.status(503).json({ error: r.error === 'not_connected' ? r.error : 'unavailable', message: 'The order service is not available right now.' });
};

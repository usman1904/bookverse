// GET /api/products/ : live price and stock from the Google Sheet.
const sheet = require('./_sheet');
module.exports = async (req, res) => {
  if (req.method !== 'GET') return res.status(405).json({ error: 'method' });
  const r = await sheet('products', {});
  if (!r.ok) { res.setHeader('Cache-Control', 'no-store'); return res.status(503).json({ error: r.error === 'not_connected' ? r.error : 'unavailable' }); }
  res.setHeader('Cache-Control', 's-maxage=20, stale-while-revalidate=120');
  res.status(200).json(r.products);
};

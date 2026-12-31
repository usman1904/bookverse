// Sends a request to the Google Sheet. The link and secret are Vercel environment variables, so the browser never sees them.
module.exports = async function sheet(action, data) {
  const { SHEETS_URL, SHEETS_SECRET } = process.env;
  if (!SHEETS_URL || !SHEETS_SECRET) return { ok: false, error: 'not_connected' };
  try {
    const r = await fetch(SHEETS_URL, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ ...data, secret: SHEETS_SECRET, action }), signal: AbortSignal.timeout(25000) });
    return await r.json();
  } catch { return { ok: false, error: 'unreachable' }; }
};

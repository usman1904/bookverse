/**
 * BookVerse Google Sheets API.
 * MySQL is the main database. This spreadsheet is a copy that is easy to read and share.
 * The WordPress store and the hosted site send JSON here with a shared secret.
 * Run setup() once, then deploy as a web app (Execute as: Me, Access: Anyone).
 */
const SECRET = '__SECRET__';
const PRODUCT_COLS = ['Key', 'Title', 'Author', 'Format', 'Price', 'Stock', 'Updated'];
const ORDER_COLS = ['Order ID', 'Date', 'Channel', 'Customer', 'City', 'Items', 'Total', 'Payment', 'Status', 'In MySQL', 'Code', 'Ref', 'Item data'];
const CUSTOMER_COLS = ['Customer ID', 'Name', 'City', 'Orders', 'Total spent (Rs)', 'Joined'];
const MAX_WEB_ORDERS_PER_DAY = 100;

function setup() {
  const ss = SpreadsheetApp.getActiveSpreadsheet();
  [['Products', PRODUCT_COLS], ['Orders', ORDER_COLS], ['Customers', CUSTOMER_COLS]].forEach(function (t) {
    const s = ss.getSheetByName(t[0]) || ss.insertSheet(t[0]);
    s.getRange(1, 1, 1, t[1].length).setValues([t[1]]).setFontWeight('bold');
    s.setFrozenRows(1);
  });
  ss.getSheetByName('Orders').hideColumns(10, 4);
  const d = ss.getSheetByName('Dashboard') || ss.insertSheet('Dashboard');
  const rows = [['Sales channel', 'Orders', 'Revenue (Rs)']];
  ['Website', 'Physical Store', 'Social Media', 'Hosted Site'].forEach(function (c, i) {
    const r = i + 2;
    rows.push([c,
      '=COUNTIFS(Orders!C:C,A' + r + ',Orders!I:I,"processing")+COUNTIFS(Orders!C:C,A' + r + ',Orders!I:I,"completed")',
      '=SUMIFS(Orders!G:G,Orders!C:C,A' + r + ',Orders!I:I,"processing")+SUMIFS(Orders!G:G,Orders!C:C,A' + r + ',Orders!I:I,"completed")']);
  });
  rows.push(['Total', '=SUM(B2:B5)', '=SUM(C2:C5)'], ['Average order value', '', '=IF(B6=0,0,C6/B6)'], ['Books with 5 or fewer copies', '=COUNTIF(Products!F2:F,"<=5")', ''], ['MySQL is the main database. Changes made in this file are replaced by the next copy.', '', '']);
  d.getRange(1, 1, rows.length, 3).setValues(rows);
  d.getRange(1, 1, 1, 3).setFontWeight('bold');
}

function doGet() { return reply({ ok: true, service: 'BookVerse' }); }

function doPost(e) {
  let q;
  try { q = JSON.parse(e.postData.contents); } catch (err) { return reply({ ok: false, error: 'bad_json' }); }
  if (!q || q.secret !== SECRET) return reply({ ok: false, error: 'not_allowed' });
  const actions = { products: products, saveCopy: saveCopy, webOrders: webOrders, webOrder: webOrder, track: track };
  if (!Object.prototype.hasOwnProperty.call(actions, q.action)) return reply({ ok: false, error: 'unknown_action' });
  const lock = LockService.getScriptLock(); // One change at a time, so two buyers cannot take the last copy.
  if (!lock.tryLock(20000)) return reply({ ok: false, error: 'busy' });
  try { return reply(actions[q.action](q)); }
  catch (err) { console.error(err); return reply({ ok: false, error: 'server_error' }); }
  finally { SpreadsheetApp.flush(); lock.releaseLock(); }
}

function reply(o) { return ContentService.createTextOutput(JSON.stringify(o)).setMimeType(ContentService.MimeType.JSON); }
function sheet(n) { return SpreadsheetApp.getActiveSpreadsheet().getSheetByName(n); }
function rows(n) { return sheet(n).getDataRange().getValues().slice(1); }
// Text that starts like a formula is stored as plain text.
function safe(v, max) { const s = String(v == null ? '' : v).slice(0, max || 200); return /^[=+\-@\t\r]/.test(s) ? "'" + s : s; }

function products() {
  return { ok: true, products: rows('Products').filter(function (r) { return r[0]; }).map(function (r) {
    return { key: r[0], title: r[1], format: r[3], price: Number(r[4]), stock: Number(r[5]) };
  }) };
}

/** Writes rows under the header and clears old rows below them. */
function replaceRows(name, data, cols) {
  const s = sheet(name), extra = s.getLastRow() - 1 - data.length;
  if (data.length) s.getRange(2, 1, data.length, cols).setValues(data);
  if (extra > 0) s.getRange(2 + data.length, 1, extra, cols).clearContent();
}

/** The copy from MySQL: changed orders, then all products and customers. */
function saveCopy(q) {
  const s = sheet('Orders'), all = rows('Orders'), at = {}, fresh = [], now = new Date();
  all.forEach(function (r, i) { at[r[0]] = i; });
  q.orders.forEach(function (o) {
    const old = at[o.id] === undefined ? null : all[at[o.id]];
    const row = [safe(o.id), new Date(o.date), safe(o.channel), safe(o.customer), safe(o.city), safe(label(o.items), 1000), Number(o.total), safe(o.payment), safe(o.status), 'yes',
      old && old[10] ? "'" + old[10] : '', old && old[11] ? "'" + old[11] : '', old ? old[12] : ''];
    if (old) { s.getRange(at[o.id] + 2, 1, 1, row.length).setValues([row]); all[at[o.id]][9] = 'yes'; } else fresh.push(row);
  });
  if (fresh.length) s.getRange(s.getLastRow() + 1, 1, fresh.length, ORDER_COLS.length).setValues(fresh);
  // Copies sold on the hosted site a moment ago, which MySQL does not know about yet.
  const held = {};
  all.filter(waitingWeb).forEach(function (r) { JSON.parse(r[12]).forEach(function (i) { held[i.key] = (held[i.key] || 0) + i.qty; }); });
  replaceRows('Products', q.products.map(function (p) {
    return [safe(p.key), safe(p.title), safe(p.author), safe(p.format), Number(p.price), Math.max(0, Number(p.stock) - (held[p.key] || 0)), now];
  }), PRODUCT_COLS.length);
  replaceRows('Customers', q.customers.map(function (c) { return [Number(c.id), safe(c.name), safe(c.city), Number(c.orders), Number(c.spent), c.joined ? new Date(c.joined) : '']; }), CUSTOMER_COLS.length);
  sheet('Dashboard').getRange(10, 1, 1, 2).setValues([['Last copied from MySQL', now]]);
  return { ok: true };
}

function waitingWeb(r) { return String(r[0]).indexOf('WEB-') === 0 && r[9] !== 'yes'; }
/** Hosted orders that are not in MySQL yet. */
function webOrders() {
  return { ok: true, orders: rows('Orders').filter(waitingWeb).map(function (r) {
    return { id: r[0], date: r[1], name: r[3], city: r[4], total: Number(r[6]), payment: r[7], items: JSON.parse(r[12]) };
  }) };
}

/** Lowers the stock shown on the hosted site until MySQL sends the next copy. */
function takeStock(items) {
  const s = sheet('Products'), all = rows('Products');
  items.forEach(function (i) {
    const n = all.findIndex(function (r) { return r[0] === i.key; });
    s.getRange(n + 2, 6, 1, 2).setValues([[Number(all[n][5]) - i.qty, new Date()]]);
  });
}
function label(items) { return items.map(function (i) { return i.title + ' x ' + i.qty; }).join(', '); }

/** Orders from the hosted site. Prices and totals always come from this sheet, never from the browser. */
function webOrder(q) {
  const all = rows('Orders');
  const old = all.find(function (r) { return r[11] === q.ref; });
  if (old) return { ok: true, id: old[0], code: old[10], total: old[6], status: old[8] }; // A repeated send is not a second order.
  const today = new Date().toDateString();
  const web = all.filter(function (r) { return String(r[0]).indexOf('WEB-') === 0; });
  if (web.filter(function (r) { return new Date(r[1]).toDateString() === today; }).length >= MAX_WEB_ORDERS_PER_DAY) return { ok: false, error: 'daily_limit' };
  const list = products().products, items = [];
  let sum = 0;
  for (const i of q.items) {
    const p = list.find(function (x) { return x.key === i.key; });
    if (!p) return { ok: false, error: 'unknown_book' };
    if (p.stock < i.qty) return { ok: false, error: 'out_of_stock', title: p.title, left: p.stock };
    items.push({ key: p.key, title: p.title + (p.format ? ' (' + p.format + ')' : ''), qty: i.qty, price: p.price });
    sum += p.price * i.qty;
  }
  const total = sum + (sum >= 5000 ? 0 : 200);
  const id = 'WEB-' + String(web.reduce(function (m, r) { return Math.max(m, Number(String(r[0]).slice(4)) || 0); }, 0) + 1).padStart(4, '0');
  const code = Utilities.getUuid().slice(0, 8);
  takeStock(items);
  sheet('Orders').appendRow([id, new Date(), 'Hosted Site', safe(q.name, 60), safe(q.city, 60), safe(label(items), 1000), total, safe(q.payment), 'processing', 'no', "'" + code, "'" + q.ref, JSON.stringify(items)]);
  return { ok: true, id: id, code: code, total: total, status: 'processing' };
}

function track(q) {
  const r = rows('Orders').find(function (x) { return x[0] === q.id && x[10] && x[10] === q.code; });
  return r ? { ok: true, id: r[0], date: r[1], items: r[5], total: r[6], status: r[8] } : { ok: false, error: 'not_found' };
}

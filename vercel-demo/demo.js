/* BookVerse hosted demo. WordPress needs PHP and MySQL, so this static copy
   runs the same search and chatbot rules in the browser and simulates the cart. Demo orders are saved in a Google Sheet through /api/orders/. */
(function(){
// Book data comes from the export. Live price and stock come from the Google Sheet through /api/products/.
const api=async(u,o)=>{const r=await fetch(u,o);let d={};try{d=await r.json()}catch{}return{status:r.status,d}};
const live=api('/api/products/',{signal:AbortSignal.timeout(8000)}).then(r=>r.status===200&&Array.isArray(r.d)?new Map(r.d.map(p=>[p.key,p])):null).catch(()=>null);
const data=Promise.all([fetch('/demo-data.json').then(r=>r.json()),live]).then(([D,L])=>{if(L)for(const b of Object.values(D.books)){const f=Object.keys(b.vars),ps=(f.length?f.map(v=>[v,L.get(b.key+'-'+v)]):[['',L.get(b.key)]]).filter(x=>x[1]);if(!ps.length)continue;ps.forEach(([v,p])=>{if(v)b.vars[v]=p.price});b.price=Math.min(...ps.map(x=>x[1].price));b.max=Math.max(...ps.map(x=>x[1].price));b.left=Object.fromEntries(ps.map(([v,p])=>[v,p.stock]));b.in_stock=ps.some(x=>x[1].stock>0)}return D});
const rs=n=>'₨ '+Number(n).toLocaleString('en-US');
const h=(tag,props,...kids)=>{const e=document.createElement(tag);Object.assign(e,props||{});e.append(...kids);return e};
const STOP=new Set('a an and are as at be book books by can for from has have how i in into is it its me my of on or our some that the their them they this to was what when which who why will with you your want need find show about like looking good'.split(' '));
const tokens=t=>t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').split(/[^a-z0-9]+/).filter(w=>w.length>1&&!STOP.has(w)).map(w=>w.length>3&&w.endsWith('s')&&!w.endsWith('ss')?w.slice(0,-1):w);
function lev(a,b){let p=[...Array(b.length+1).keys()];for(let i=1;i<=a.length;i++){const q=[i];for(let j=1;j<=b.length;j++)q[j]=Math.min(p[j]+1,q[j-1]+1,p[j-1]+(a[i-1]!==b[j-1]));p=q}return p[b.length]}
function correct(w,idf){if(idf[w]||w.length<4)return w;let best=w,lim=w.length>6?2:1;for(const k in idf){if(Math.abs(k.length-w.length)>lim)continue;const d=lev(w,k);if(d<=lim){best=k;lim=d-1;if(lim<1)break}}return best}
async function search(q,limit){const D=await data,words=[];tokens(q).slice(0,20).forEach(w=>{const s=Object.hasOwn(D.synonyms,w)&&D.synonyms[w];if(s)words.push(...tokens(s));words.push(s?w:correct(w,D.idf))});
 const c={};words.forEach(w=>c[w]=(c[w]||0)+1);const v={};let len=0;for(const w in c)if(D.idf[w]){v[w]=(1+Math.log(c[w]))*D.idf[w];len+=v[w]**2}len=Math.sqrt(len)||1;const u=[...new Set(words)];
 return Object.keys(D.books).map(id=>{let s=0;for(const w in v)s+=v[w]/len*(D.vectors[id][w]||0);return[id,s+.3*u.filter(w=>D.titles[id].includes(w)).length]}).filter(x=>x[1]>.05).sort((a,b)=>b[1]-a[1]).slice(0,limit).map(x=>D.books[x[0]])}
async function chat(msg){let m=msg.toLowerCase().trim();const is=r=>r.test(m);
 if(is(/\b(track|my orders?|order status|where.*order)\b/))return{text:'Open My orders and enter your order number and code to see its status.'};
 if(is(/\b(deliver\w*|shipping|ship|how long|arrive)\b/))return{text:'Delivery is Rs 200 across Pakistan and free for orders of Rs 5,000 or more. Orders usually arrive in 3 to 5 working days.'};
 if(is(/\b(return\w*|refund\w*|exchange|damaged)\b/))return{text:'You can return an unused book within 7 days of delivery. If it arrived damaged, we replace it for free.'};
 if(is(/\b(pay\w*|cash|cod|card|jazzcash|easypaisa)\b/))return{text:'You can pay by Cash on Delivery. The sandbox payment option is only for demonstration and never asks for card details.'};
 if(is(/\b(human|agent|contact|complain\w*|phone|email)\b/))return{text:'Please use the details on our Help page and the support team will get back to you.'};
 if(is(/^\s*(hi|hello|hey|salam|assalam\w*)\b[\s\w!.]{0,12}$/))return{text:'Hello! I can suggest books or answer questions about delivery, payment and returns.'};
 if(is(/\b(thanks|thank you|shukriya)\b/))return{text:'You are welcome. Happy reading!'};
 let budget=0;const f=m.match(/\b(?:under|below|less than|within|upto|up to)\s*(?:rs\.?|pkr)?\s*([\d,]+)/);if(f){budget=+f[1].replace(/,/g,'');m=m.replace(f[0],'')}
 let L=await search(m,36);if(!L.length&&budget)L=Object.values((await data).books).sort((a,b)=>b.sales-a.sales);L=L.filter(b=>b.in_stock&&(!budget||b.price<=budget)).slice(0,3);
 return L.length?{text:budget?'These fit a budget of Rs '+budget.toLocaleString('en-US')+':':'Here is what I found:',books:L}:{text:'I could not find a matching book. Try a subject, an author, or something like "business books under 2000".'}}
window.BV={sw:'/sw.js',scope:'/'};window.BV_LOCAL={search:q=>search(q,6),chat};

const load=()=>{try{return JSON.parse(localStorage.bvCart)||[]}catch{return[]}};
const save=c=>{localStorage.bvCart=JSON.stringify(c);count()};
const list=k=>{try{return JSON.parse(localStorage[k])||[]}catch{return[]}};
async function send(o){const r=await api('/api/orders/',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(o)});if(r.status===201){const m=list('bvOrders');if(!m.some(x=>x.id===r.d.id))m.push({id:r.d.id,code:r.d.code,total:r.d.total});localStorage.bvOrders=JSON.stringify(m)}return r}
// Orders made offline are sent when the connection returns. The ref stops an order from being saved twice.
let sending=false;async function flush(){if(sending||!navigator.onLine)return;sending=true;try{for(const o of list('bvQueue')){const r=await send(o);if(r.status>=500||r.status===429)break;localStorage.bvQueue=JSON.stringify(list('bvQueue').filter(x=>x.ref!==o.ref));const n=h('div',{className:'woocommerce-message',role:'status'},r.status===201?'Your offline order was sent. Order number: '+r.d.id:'Your offline order could not be placed: '+(r.d.message||''));document.querySelector('main').prepend(n);dispatchEvent(new Event('bv-sent'))}}catch{}sending=false}
addEventListener('online',flush);flush();
const count=()=>document.querySelectorAll('.head-links .count').forEach(e=>e.textContent=load().reduce((n,i)=>n+i.qty,0));
function add(id,fmt,qty){const c=load(),i=c.find(x=>x.id==id&&x.fmt===fmt);i?i.qty=Math.min(5,i.qty+qty):c.push({id,fmt,qty:Math.min(5,qty)});save(c)}
count();
document.addEventListener('click',e=>{const a=e.target.closest('a.add_to_cart_button.product_type_simple');if(!a)return;e.preventDefault();add(a.dataset.product_id,'',1);a.textContent='Added to cart'});
const form=document.querySelector('form.cart');
if(form){const id=form.dataset.product_id||form.querySelector('[name=add-to-cart]').value,sel=form.querySelector('#pa_format');
 if(sel){const vs=JSON.parse(form.dataset.product_variations),box=form.querySelector('.single_variation');form.querySelector('.reset_variations')?.remove();
  const show=()=>{const v=vs.find(v=>v.attributes.attribute_pa_format===sel.value);box.replaceChildren(v?rs(v.display_price):'Choose a format')};box.style.cssText='font-weight:700;margin-bottom:12px';sel.onchange=show;show();data.then(D=>{const b=D.books[id];if(b.left){vs.forEach(v=>v.display_price=b.vars[v.attributes.attribute_pa_format]??v.display_price);show()}})}
 data.then(D=>{const b=D.books[id];if(!b.left)return;const p=document.querySelector('.summary .price');if(p)p.textContent=rs(b.price)+(b.max>b.price?' – '+rs(b.max):'');const st=form.parentNode.querySelector('p.stock')||form.querySelector('p.stock');const say=()=>{const n=b.left[sel?sel.value:'']??0;let e=document.querySelector('.bv-live');if(!e){e=h('p',{className:'bv-live',style:'font-weight:600;color:#1f6b4f'});form.before(e);st&&st.remove()}e.textContent=n?n+' in stock':'Out of stock';form.querySelector('.single_add_to_cart_button').disabled=!n};sel&&sel.addEventListener('change',say);say()});
 form.addEventListener('submit',e=>{e.preventDefault();if(sel&&!sel.value)return;add(id,sel?sel.value:'',Math.max(1,parseInt(form.querySelector('.qty')?.value)||1));let n=document.querySelector('.woocommerce-message');if(!n){n=h('div',{className:'woocommerce-message',role:'status'});document.querySelector('main').prepend(n)}n.replaceChildren('Added to your cart. ',h('a',{href:'/cart/',textContent:'View cart'}))})}

// Shop filters and sorting.
data.then(D=>document.querySelectorAll('ul.products li').forEach(l=>{const b=D.books[(l.className.match(/post-(\d+)/)||[])[1]],p=l.querySelector('.price');if(b&&b.left&&p)p.textContent=rs(b.price)+(b.max>b.price?' – '+rs(b.max):'')}));
const card=b=>[...document.querySelectorAll('ul.products li')].find(l=>l.classList.contains('post-'+b.id));
const f=document.querySelector('.bv-filters');
if(f&&/^\/(shop|search)\/$/.test(location.pathname))data.then(async D=>{const q=new URLSearchParams(location.search),ul=document.querySelector('ul.products');let L=Object.values(D.books);
 const s=q.get('s');if(s!==null){L=await search(s,24);document.querySelector('h1').textContent='Search results: "'+s+'"';document.querySelector('.bv-search input').value=s}
 for(const k of['bv_cat','bv_author','bv_min','bv_max'])if(q.get(k))f.elements[k].value=q.get(k);
 if(q.get('bv_cat'))L=L.filter(b=>b.cat===q.get('bv_cat'));if(q.get('bv_author'))L=L.filter(b=>b.aut===q.get('bv_author'));if(q.get('bv_min'))L=L.filter(b=>b.price>=+q.get('bv_min'));if(q.get('bv_max'))L=L.filter(b=>b.price<=+q.get('bv_max'));
 const cards=new Map(L.map(b=>[b.id,card(b)])),o=document.querySelector('.orderby'),note=document.querySelector('.woocommerce-result-count');
 const draw=()=>{const M=[...L],v=o.value;if(v==='price')M.sort((a,b)=>a.price-b.price);else if(v==='price-desc')M.sort((a,b)=>b.price-a.price);else if(v==='popularity')M.sort((a,b)=>b.sales-a.sales);else if(v==='date')M.sort((a,b)=>b.id-a.id);else if(s===null)M.sort((a,b)=>a.title.localeCompare(b.title));ul.replaceChildren(...M.map(b=>cards.get(b.id)).filter(Boolean));note.textContent=M.length?'Showing '+M.length+(M.length===1?' book':' books'):'No books were found. Try another word or reset the filters.'};
 [...o.options].filter(x=>x.value==='rating').forEach(x=>x.remove());o.closest('form').onsubmit=e=>e.preventDefault();o.onchange=draw;draw();document.body.classList.add('ready')});

const root=document.getElementById('demo-root');
if(root)data.then(D=>{const page=root.dataset.page,items=()=>load().filter(i=>D.books[i.id]).map(i=>{const b=D.books[i.id];return{...i,b,price:i.fmt?b.vars[i.fmt]:b.price,name:b.title+(i.fmt?' ('+i.fmt+')':'')}});
 const totals=L=>{const sub=L.reduce((n,i)=>n+i.price*i.qty,0),ship=sub>=5000?0:200;return[sub,ship,sub+ship]};
 const empty=()=>root.replaceChildren(h('p',{},'Your cart is empty.'),h('a',{className:'button',href:'/shop/'},'Browse all books'));
 const table=(rows,heads)=>h('table',{className:'shop_table'},h('thead',{},h('tr',{},...heads.map(t=>h('th',{},t)))),h('tbody',{},...rows));
 const sums=t=>[['Books',rs(t[0])],['Delivery',t[1]?rs(t[1]):'Free'],['Total',rs(t[2])]].map(r=>h('tr',{},h('th',{},r[0]),h('td',{},r[1])));
 function cart(){const L=items();if(!L.length)return empty();const rows=L.map(i=>{const q=h('input',{type:'number',min:1,max:5,value:i.qty,className:'qty'});q.setAttribute('aria-label','Quantity of '+i.name);const set=n=>{const c=load(),x=c.find(y=>y.id==i.id&&y.fmt===i.fmt);x.qty=n;save(c.filter(y=>y.qty>0));cart()};q.onchange=()=>set(Math.min(5,Math.max(1,parseInt(q.value)||1)));return h('tr',{},h('td',{},h('a',{href:i.b.url},i.name)),h('td',{},rs(i.price)),h('td',{className:'quantity'},q),h('td',{},rs(i.price*i.qty)),h('td',{},h('button',{className:'button',onclick:()=>set(0)},'Remove')))});
  root.replaceChildren(table(rows,['Book','Price','Quantity','Subtotal','']),h('table',{className:'shop_table',style:'max-width:420px;margin-left:auto'},...sums(totals(L))),h('p',{style:'text-align:right'},h('a',{className:'button',href:'/checkout/'},'Proceed to checkout')))}
 function checkout(){const L=items();if(!L.length)return empty();const fld=(l,n,type,ac)=>h('p',{className:'form-row'},h('label',{},l,h('input',{className:'input-text',name:n,type,required:true,maxLength:120,autocomplete:'off',style:'width:100%'})));const pay=(v,l,c)=>h('p',{},h('label',{},h('input',{type:'radio',name:'pay',value:v,checked:c}),' '+l));const err=h('p',{role:'alert',style:'color:#a4262c'}),btn=h('button',{className:'button'},'Place demo order');
  const fm=h('form',{},h('p',{},h('strong',{},'Demo checkout: please use a made-up name. '),'Your name, city and books are saved in the project\'s Google Sheet. No payment is taken and nothing is delivered.'),fld('Name','n','text'),fld('City','c','text'),h('h2',{},'Your order'),table(L.map(i=>h('tr',{},h('td',{},i.name+' × '+i.qty),h('td',{},rs(i.price*i.qty)))),['Book','Subtotal']),h('table',{className:'shop_table'},...sums(totals(L))),pay('cod','Cash on Delivery',true),pay('ok','Online payment (sandbox): approved'),pay('no','Online payment (sandbox): declined'),err,btn);
  const ref=crypto.randomUUID();fm.style.maxWidth='640px';fm.onsubmit=async e=>{e.preventDefault();const p=fm.elements.pay.value;err.textContent='';if(p==='no'){err.textContent='The sandbox payment was declined. You can try again.';return}
   const o={ref,name:fm.elements.n.value.trim(),city:fm.elements.c.value.trim(),payment:p==='cod'?'cod':'sandbox',items:L.map(i=>({key:i.b.key+(i.fmt?'-'+i.fmt:''),qty:i.qty}))};
   if(!navigator.onLine)return wait(o);btn.disabled=true;btn.textContent='Placing order...';
   try{const r=await send(o);if(r.status===201){save([]);done(r.d)}else if(r.d.error==='not_connected'){save([]);show('Demo order received',['Total: '+rs(totals(L)[2])+'. This copy is not connected to the order database, so the order was only simulated.'])}else err.textContent=r.d.message||'The order could not be placed. Please try again.'}catch{wait(o)}
   btn.disabled=false;btn.textContent='Place demo order'};root.replaceChildren(fm)}
 const show=(t,ps)=>{root.replaceChildren(h('h2',{},t),...ps.map(x=>h('p',{},x)),h('a',{className:'button',href:'/my-orders/'},'My orders'),' ',h('a',{className:'button',href:'/shop/'},'Continue browsing'));scrollTo(0,0)};
 const done=d=>show('Demo order received',['Order number: '+d.id,'Tracking code: '+d.code,'Total: '+rs(d.total)]);
 const wait=o=>{const q=list('bvQueue');if(!q.some(x=>x.ref===o.ref))q.push(o);localStorage.bvQueue=JSON.stringify(q);save([]);show('Order saved on this device',['You are offline. The order will be sent when you are connected again. Keep or reopen this site to send it.'])};
 function orders(){const mine=list('bvOrders'),q=list('bvQueue'),out=h('div',{role:'status'});const look=async(id,code)=>{out.replaceChildren('Checking...');try{const r=await api('/api/orders/?'+new URLSearchParams({id,code}));out.replaceChildren(r.status===200?h('div',{className:'woocommerce-message'},r.d.id+': '+r.d.status+'. '+r.d.items+'. Total '+rs(r.d.total)):r.d.message||'Tracking is not available right now.')}catch{out.replaceChildren('You are offline. Please try again later.')}};
  const id=h('input',{className:'input-text',placeholder:'WEB-0001',required:true}),code=h('input',{className:'input-text',placeholder:'8-character code',required:true});id.setAttribute('aria-label','Order number');code.setAttribute('aria-label','Tracking code');
  const f=h('form',{className:'bv-filters'},id,code,h('button',{className:'button'},'Track order'));f.onsubmit=e=>{e.preventDefault();look(id.value.trim().toUpperCase(),code.value.trim().toLowerCase())};for(const x of[id,code])x.style.cssText='width:190px;max-width:none';
  root.replaceChildren(...(q.length?[h('p',{},h('strong',{},q.length+' order(s) waiting for a connection.'))]:[]),f,out,h('h2',{},'Orders placed on this device'),mine.length?table(mine.slice().reverse().map(o=>h('tr',{},h('td',{},o.id),h('td',{},rs(o.total)),h('td',{},h('button',{className:'button',onclick:()=>look(o.id,o.code)},'Check status')))),['Order','Total','Status']):h('p',{},'No orders yet.'))}
 if(page==='orders'){orders();addEventListener('bv-sent',orders)}
 if(page==='cart')cart();if(page==='checkout')checkout()});
})();

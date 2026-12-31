/* BookVerse storefront script: search suggestions, chatbot window and PWA. */
(function () {
  // textContent is used for all server text, so nothing can inject HTML.
  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text) e.textContent = text;
    return e;
  }
  function bookRow(b) {
    var a = el('a', 'bv-row');
    a.href = b.url;
    var img = el('img'); img.src = b.image; img.alt = ''; a.appendChild(img);
    var t = el('span');
    t.appendChild(el('strong', '', b.title));
    t.appendChild(el('small', '', b.author + ' · Rs ' + Number(b.price).toLocaleString('en-US') + (b.in_stock ? '' : ' · Out of stock')));
    a.appendChild(t);
    return a;
  }

  // The hosted static demo replaces these two functions with local versions.
  var api = window.BV_LOCAL || {
    search: function (q) { return fetch(BV.api + 'search?q=' + encodeURIComponent(q)).then(function (r) { return r.json(); }); },
    chat: function (m) {
      var headers = { 'Content-Type': 'application/json' };
      if (BV.nonce) headers['X-WP-Nonce'] = BV.nonce;
      return fetch(BV.api + 'chat', { method: 'POST', headers: headers, credentials: 'same-origin', body: JSON.stringify({ message: m }) })
        .then(function (r) { return r.json(); })
        .then(function (d) { return d.text ? d : { text: d.message || 'Something went wrong.' }; });
    }
  };

  // Search suggestions (waits 200 ms after typing stops).
  var box = document.querySelector('.bv-search input[type=search]');
  if (box) {
    var list = el('div', 'bv-suggest'); list.hidden = true;
    box.parentNode.appendChild(list);
    var timer, last = 0;
    box.addEventListener('input', function () {
      clearTimeout(timer);
      var q = box.value.trim();
      if (q.length < 2) { list.hidden = true; return; }
      timer = setTimeout(function () {
        var id = ++last;
        api.search(q).then(function (books) {
          if (id !== last) return; // a newer search has started
          list.replaceChildren.apply(list, books.length ? books.map(bookRow) : [el('p', '', 'No books found')]);
          list.hidden = false;
        }).catch(function () { list.hidden = true; });
      }, 200);
    });
    document.addEventListener('click', function (e) { if (!box.parentNode.contains(e.target)) list.hidden = true; });
  }

  // Chatbot window.
  var open = el('button', 'bv-chat-open', 'Ask Verse'); open.type = 'button';
  var win = el('section', 'bv-chat'); win.hidden = true; win.setAttribute('aria-label', 'Chat with Verse');
  var head = el('header', '', 'Verse, your book assistant');
  var close = el('button', '', '×'); close.type = 'button'; close.setAttribute('aria-label', 'Close chat'); head.appendChild(close);
  var log = el('div', 'bv-chat-log'); log.setAttribute('aria-live', 'polite');
  var form = el('form'), input = el('input'), send = el('button', '', 'Send');
  input.placeholder = 'e.g. business books under 2000'; input.maxLength = 300; input.setAttribute('aria-label', 'Message');
  form.append(input, send); win.append(head, log, form); document.body.append(win, open);
  function say(text, who, books) {
    var m = el('div', 'bv-msg ' + who, text);
    (books || []).forEach(function (b) { m.appendChild(bookRow(b)); });
    log.appendChild(m); log.scrollTop = log.scrollHeight;
  }
  say('Hi, I am Verse, an automated assistant. Ask me for a book, or about delivery, payment, returns or your order.', 'bot');
  open.onclick = function () { win.hidden = false; open.hidden = true; input.focus(); };
  close.onclick = function () { win.hidden = true; open.hidden = false; };
  form.onsubmit = function (e) {
    e.preventDefault();
    var m = input.value.trim();
    if (!m) return;
    say(m, 'me'); input.value = '';
    api.chat(m).then(function (d) { say(d.text, 'bot', d.books); })
      .catch(function () { say('I cannot reach the store right now.', 'bot'); });
  };

  // Mobile menu.
  var menu = document.querySelector('.bv-menu');
  if (menu) menu.onclick = function () {
    var on = document.body.classList.toggle('menu-open');
    menu.setAttribute('aria-expanded', on);
  };

  // PWA: show an install button when the browser says the site can be installed.
  var prompt, install = el('button', 'bv-install', 'Install app'); install.type = 'button'; install.hidden = true;
  var links = document.querySelector('.head-links');
  if (links) links.appendChild(install);
  window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); prompt = e; install.hidden = false; });
  window.addEventListener('appinstalled', function () { install.hidden = true; });
  install.onclick = function () { prompt.prompt(); prompt.userChoice.then(function () { install.hidden = true; }); };

  // PWA: tell the visitor when the connection is lost.
  var bar = el('div', 'bv-offline', 'You are offline. Pages you have opened before still work.'); bar.setAttribute('role', 'status');
  function net() { bar.hidden = navigator.onLine; }
  document.body.appendChild(bar); net();
  window.addEventListener('online', net); window.addEventListener('offline', net);

  // The hosted copy registers its own service worker. In WordPress, SuperPWA does this.
  if ('serviceWorker' in navigator && window.BV && BV.sw) navigator.serviceWorker.register(BV.sw, { scope: BV.scope });
})();

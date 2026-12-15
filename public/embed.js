// Pouch's cart on any page of the same site. See docs/EMBED.md.
//   <script src="/shop/embed.js" defer></script>
//   <a href="/shop/buy/blue-mug" data-pouch-buy="blue-mug">Buy</a>
//   <a href="/shop/cart" data-pouch-cart>Cart <span data-pouch-cart-count></span></a>
// Without this script, or on another site, the links work as ordinary links.
(function () {
  'use strict';

  var script = document.currentScript;
  if (!script || window.PouchCart) { return; }
  var base = script.src.replace(/\/embed\.js(?:[?#].*)?$/, '');
  // Browsers keep another site's cart cookie to itself, so leave the links alone there
  if (new URL(base + '/').origin !== window.location.origin || !('attachShadow' in Element.prototype) || typeof HTMLDialogElement === 'undefined') { return; }

  var COUNT_KEY = 'pouch-cart-count:' + base;
  var token = null;
  var dialog = null;
  var parts = {};
  var busy = false;

  var CSS = ':host{all:initial}' +
    '*{box-sizing:border-box}' +
    'dialog{--c-accent:#1f6f4a;--c-on:#fff;--c-hover:#17553a;--c-bg:#fff;--c-text:#1c2420;--c-muted:#565f5a;--c-border:#dcdfdc;--c-control:#8a938d;--c-danger:#b3261e;' +
    'font:16px/1.5 var(--pouch-cart-font,system-ui,sans-serif);color:var(--c-text);background:var(--c-bg);border:0;margin:0 0 0 auto;padding:0;width:min(420px,100vw);max-width:100vw;height:100dvh;max-height:100dvh;box-shadow:0 0 40px rgba(0,0,0,.25)}' +
    'dialog::backdrop{background:rgba(0,0,0,.45)}' +
    '.panel{display:flex;flex-direction:column;height:100%}' +
    'header,footer{padding:20px 24px}header{display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid var(--c-border)}' +
    'footer{border-top:1px solid var(--c-border)}h2{font-size:20px;line-height:1.3;margin:0}' +
    '.body{flex:1;overflow:auto;padding:0 24px}ul{list-style:none;margin:0;padding:0}' +
    'li{display:grid;grid-template-columns:auto 1fr auto;gap:4px 14px;padding:18px 0;border-bottom:1px solid var(--c-border)}li:last-child{border:0}' +
    'img{width:56px;height:56px;object-fit:cover;border-radius:6px;grid-row:span 2}.name{font-weight:600;overflow-wrap:anywhere}.line{grid-column:2}.no-image .line{grid-column:1}.no-image{grid-template-columns:1fr auto}' +
    '.muted{color:var(--c-muted);font-size:14px;font-weight:400}.total{font-variant-numeric:tabular-nums}.controls{display:flex;gap:12px;align-items:center;margin-top:6px}' +
    'input{width:64px;font:inherit;padding:6px 8px;color:inherit;background:transparent;border:1px solid var(--c-control);border-radius:6px}' +
    'button,a.button{font:inherit;cursor:pointer}.text{background:none;border:0;padding:4px 0;color:inherit;text-decoration:underline;font-size:14px}' +
    '.close{background:none;border:0;color:inherit;font-size:26px;line-height:1;width:44px;height:44px;margin:-8px -12px -8px 0}' +
    '.button{display:block;text-align:center;text-decoration:none;font-weight:600;padding:13px 20px;border-radius:8px;background:var(--c-accent);color:var(--c-on)}.button:hover{background:var(--c-hover)}' +
    '.sum{display:flex;justify-content:space-between;font-weight:600;font-size:18px}.note{margin:4px 0 16px}.message{margin:16px 0 0;padding:12px 14px;border:1px solid var(--c-border);border-radius:6px}.error{border-color:var(--c-danger);color:var(--c-danger)}' +
    '.view{display:block;margin-top:12px;text-align:center;color:inherit}.empty{padding:48px 0;text-align:center}' +
    ':focus-visible{outline:3px solid var(--c-accent);outline-offset:2px}[hidden]{display:none!important}' +
    '@media (prefers-reduced-motion:no-preference){dialog[open]{animation:in .2s ease-out}@keyframes in{from{transform:translateX(40px);opacity:0}}}';

  function el(tag, attributes, text) {
    var node = document.createElement(tag);
    Object.keys(attributes || {}).forEach(function (name) { node.setAttribute(name, attributes[name]); });
    if (text !== undefined) { node.textContent = text; }
    return node;
  }

  function build() {
    var host = el('div', { 'data-pouch-cart-panel': '' });
    var root = host.attachShadow({ mode: 'open' });
    // A constructed sheet also works on pages whose security policy stops inline styles
    if ('adoptedStyleSheets' in root && 'replaceSync' in CSSStyleSheet.prototype) {
      var sheet = new CSSStyleSheet();
      sheet.replaceSync(CSS);
      root.adoptedStyleSheets = [sheet];
    } else {
      root.appendChild(el('style', {}, CSS));
    }
    dialog = el('dialog', { 'aria-labelledby': 'title' });
    var panel = el('div', { 'class': 'panel' });
    var header = el('header');
    header.appendChild(el('h2', { id: 'title' }, 'Your cart'));
    var close = el('button', { type: 'button', 'class': 'close', 'aria-label': 'Close cart' }, '×');
    close.addEventListener('click', function () { dialog.close(); });
    header.appendChild(close);
    parts.body = el('div', { 'class': 'body' });
    parts.message = el('p', { 'class': 'message', role: 'status' });
    parts.list = el('ul');
    parts.empty = el('p', { 'class': 'empty muted' }, 'Your cart is empty.');
    parts.body.appendChild(parts.message);
    parts.body.appendChild(parts.list);
    parts.body.appendChild(parts.empty);
    parts.footer = el('footer');
    var sum = el('div', { 'class': 'sum' });
    sum.appendChild(el('span', {}, 'Subtotal'));
    parts.subtotal = el('span', { 'class': 'total' });
    sum.appendChild(parts.subtotal);
    parts.note = el('p', { 'class': 'note muted' });
    parts.checkout = el('a', { 'class': 'button' }, 'Check out');
    parts.view = el('a', { 'class': 'view' }, 'View cart');
    [sum, parts.note, parts.checkout, parts.view].forEach(function (node) { parts.footer.appendChild(node); });
    [header, parts.body, parts.footer].forEach(function (node) { panel.appendChild(node); });
    dialog.appendChild(panel);
    // A click on the backdrop lands on the dialog itself
    dialog.addEventListener('click', function (event) { if (event.target === dialog) { dialog.close(); } });
    root.appendChild(dialog);
    document.body.appendChild(host);
  }

  function applyColors(cart) {
    var dark = cart.color_mode === 'dark' || (cart.color_mode === 'auto' && window.matchMedia('(prefers-color-scheme: dark)').matches);
    var colors = cart.colors[dark ? 'dark' : 'light'];
    var names = { accent: 'accent', on: 'accent-contrast', hover: 'accent-hover', bg: 'background', text: 'text', muted: 'muted', border: 'border', control: 'control-border', danger: 'danger' };
    Object.keys(names).forEach(function (name) {
      if (colors['--store-' + names[name]]) { dialog.style.setProperty('--c-' + name, colors['--store-' + names[name]]); }
    });
    dialog.style.colorScheme = colors['--store-color-scheme'] || 'light';
  }

  function showCount(count) {
    try { window.localStorage.setItem(COUNT_KEY, String(count)); } catch (e) { /* private browsing */ }
    document.querySelectorAll('[data-pouch-cart-count]').forEach(function (node) {
      node.textContent = count > 0 ? String(count) : '';
      node.hidden = count === 0;
    });
  }

  function line(item, cart) {
    var li = el('li', item.image ? {} : { 'class': 'no-image' });
    if (item.image) { li.appendChild(el('img', { src: item.image, alt: '' })); }
    var name = el('div', { 'class': 'name' }, item.name);
    if (item.detail) { name.appendChild(el('div', { 'class': 'muted' }, item.detail)); }
    li.appendChild(name);
    li.appendChild(el('div', { 'class': 'total' }, item.total));
    var controls = el('div', { 'class': 'line controls' });
    if (item.single) {
      controls.appendChild(el('span', { 'class': 'muted' }, 'Quantity 1'));
    } else {
      var quantity = el('input', { type: 'number', min: '0', max: String(cart.max_quantity), inputmode: 'numeric', 'aria-label': 'Quantity of ' + item.name });
      quantity.value = item.quantity;
      quantity.addEventListener('change', function () {
        if (/^\d+$/.test(quantity.value)) { update(item.key, quantity.value); } else { quantity.value = item.quantity; }
      });
      controls.appendChild(quantity);
    }
    var remove = el('button', { type: 'button', 'class': 'text', 'aria-label': 'Remove ' + item.name }, 'Remove');
    remove.addEventListener('click', function () { update(item.key, '0'); });
    controls.appendChild(remove);
    li.appendChild(controls);
    return li;
  }

  function show(cart) {
    if (dialog === null) { build(); }
    token = cart.csrf_token;
    applyColors(cart);
    showCount(cart.count);
    var message = [cart.error].concat(cart.notices).filter(Boolean).join(' ');
    parts.message.textContent = message;
    parts.message.hidden = message === '';
    parts.message.classList.toggle('error', Boolean(cart.error));
    parts.list.textContent = '';
    cart.lines.forEach(function (item) { parts.list.appendChild(line(item, cart)); });
    parts.empty.hidden = cart.lines.length > 0;
    parts.footer.hidden = cart.lines.length === 0;
    parts.subtotal.textContent = cart.subtotal;
    var later = [cart.shipping ? 'Shipping' : '', cart.tax_included ? '' : 'tax'].filter(Boolean).join(' and ');
    parts.note.textContent = later ? later.charAt(0).toUpperCase() + later.slice(1) + (cart.shipping && !cart.tax_included ? ' are' : ' is') + ' worked out at checkout.' : '';
    parts.checkout.href = cart.checkout_url;
    parts.view.href = cart.cart_url;
    if (!dialog.open) { dialog.showModal(); }
  }

  function request(path, fields) {
    var options = { credentials: 'same-origin', headers: { Accept: 'application/json' } };
    if (fields) {
      options.method = 'POST';
      options.headers['X-CSRF-Token'] = token;
      options.body = new URLSearchParams(fields);
    }
    return fetch(base + path, options).then(function (response) {
      if (response.status === 403 || (response.headers.get('Content-Type') || '').indexOf('application/json') !== 0) {
        var error = new Error('Pouch: unexpected answer ' + response.status);
        error.status = response.status;
        throw error;
      }
      return response.json().then(function (data) {
        if (!data.csrf_token && !data.redirect) {
          var problem = new Error('Pouch: ' + (data.error || response.status));
          problem.status = response.status;
          throw problem;
        }
        return data;
      });
    });
  }

  function load() {
    return request('/embed/cart').then(function (cart) { token = cart.csrf_token; return cart; });
  }

  // Posts need the session's token. A page left open can hold an old one: get a new one, once.
  function post(path, fields) {
    return (token === null ? load() : Promise.resolve()).then(function () {
      return request(path, fields).catch(function (error) {
        if (error.status !== 403) { throw error; }
        return load().then(function () { return request(path, fields); });
      });
    });
  }

  // fallback runs when the cart can't be reached: follow the link instead
  function run(promise, fallback) {
    if (busy) { return; }
    busy = true;
    promise().then(function (data) {
      if (data.redirect) { window.location.href = data.redirect; return; }
      show(data);
    }).catch(function () {
      if (dialog !== null && dialog.open) { dialog.close(); }
      fallback();
    }).then(function () { busy = false; });
  }

  function update(key, quantity) {
    run(function () { return post('/embed/update', { key: key, quantity: quantity }); }, function () { window.location.href = base + '/cart'; });
  }

  function add(product, variant, quantity) {
    var fields = { product: product, quantity: quantity || 1 };
    if (variant) { fields.variant = variant; }
    run(function () { return post('/embed/add', fields); }, function () {
      window.location.href = base + '/buy/' + encodeURIComponent(product) + (variant ? '?variant=' + encodeURIComponent(variant) : '');
    });
  }

  function open() {
    run(load, function () { window.location.href = base + '/cart'; });
  }

  // One listener for the page, so buttons added later work too
  document.addEventListener('click', function (event) {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || !event.target.closest) { return; }
    var buy = event.target.closest('[data-pouch-buy]');
    if (buy) {
      event.preventDefault();
      add(buy.getAttribute('data-pouch-buy'), buy.getAttribute('data-pouch-variant'), buy.getAttribute('data-pouch-quantity'));
      return;
    }
    if (event.target.closest('[data-pouch-cart]')) {
      event.preventDefault();
      open();
    }
  });

  // The last known count, without a request on every page
  function start() {
    var count = 0;
    try { count = parseInt(window.localStorage.getItem(COUNT_KEY), 10) || 0; } catch (e) { /* private browsing */ }
    showCount(count);
    if (count > 0 && document.querySelector('[data-pouch-cart-count]')) {
      load().then(function (cart) { showCount(cart.count); }).catch(function () { /* keep the last count */ });
    }
  }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start); } else { start(); }

  window.PouchCart = { add: add, open: open };
}());

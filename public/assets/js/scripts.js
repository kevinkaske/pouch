// Pouch: small progressive enhancements. Every page works without JavaScript.
document.addEventListener('DOMContentLoaded', function () {
  // Ask before destructive actions: <form data-confirm="Delete this?">
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (!window.confirm(form.getAttribute('data-confirm'))) {
        event.preventDefault();
      }
    });
  });

  // Ask before destructive buttons: <button data-confirm="Remove this?">
  document.querySelectorAll('button[data-confirm]').forEach(function (button) {
    button.addEventListener('click', function (event) {
      if (!window.confirm(button.getAttribute('data-confirm'))) {
        event.preventDefault();
      }
    });
  });

  // Move focus to a form's error summary so screen reader users hear it
  var summary = document.querySelector('.error-summary');
  if (summary) {
    summary.focus();
  }

  // Admin menu toggle on small screens
  var toggle = document.querySelector('[data-menu-toggle]');
  var sidebar = document.getElementById('admin-sidebar');
  if (toggle && sidebar) {
    toggle.addEventListener('click', function () {
      var open = sidebar.classList.toggle('open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }

  // Product gallery: show a thumbnail's image in the main spot instead of opening the file
  var main = document.getElementById('gallery-main');
  document.querySelectorAll('[data-gallery-image]').forEach(function (link) {
    link.addEventListener('click', function (event) {
      if (!main) { return; }
      event.preventDefault();
      main.src = link.getAttribute('href');
      main.alt = link.getAttribute('data-alt');
      document.querySelectorAll('[data-gallery-image]').forEach(function (other) { other.removeAttribute('aria-current'); });
      link.setAttribute('aria-current', 'true');
    });
  });

  // Product options: show the chosen variant's price, stock and image
  document.querySelectorAll('form[data-variants]').forEach(function (form) {
    var variants = JSON.parse(form.getAttribute('data-variants'));
    var selects = form.querySelectorAll('select[name="option[]"]');
    var button = form.querySelector('[data-variant-button]');
    var quantity = form.querySelector('input[name="quantity"]');
    var price = document.querySelector('[data-variant-price]');
    var compare = document.querySelector('[data-variant-compare]');
    var note = document.querySelector('[data-variant-note]');
    var sku = document.querySelector('[data-variant-sku]');
    function update() {
      var chosen = Array.prototype.map.call(selects, function (select) { return select.value; });
      var match = variants.filter(function (variant) {
        return variant.options.every(function (value, i) { return value === chosen[i]; });
      })[0];
      button.disabled = !match || match.soldOut;
      button.textContent = !match ? 'Unavailable' : (match.soldOut ? 'Sold out' : 'Add to cart');
      if (note) { note.textContent = match && !match.soldOut ? match.note : ''; }
      if (!match) { return; }
      price.textContent = match.price;
      compare.hidden = match.compare === '';
      compare.lastElementChild.textContent = match.compare;
      if (sku) { sku.hidden = match.sku === ''; sku.lastElementChild.textContent = match.sku; }
      quantity.max = match.max;
      if (parseInt(quantity.value, 10) > match.max) { quantity.value = match.max; }
      if (match.image && main) { main.src = match.image; main.alt = match.imageAlt; }
      if (window.history.replaceState) { window.history.replaceState(null, '', '?variant=' + match.id); }
    }
    selects.forEach(function (select) { select.addEventListener('change', update); });
  });

  // Submit status filters as soon as one is chosen
  document.querySelectorAll('select[data-autosubmit]').forEach(function (select) {
    select.addEventListener('change', function () {
      select.form.submit();
    });
  });
});

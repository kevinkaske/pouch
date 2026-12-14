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

  // Checkout: the state or province field follows the country, and shipping
  // choices and totals follow the address. Without this script the server
  // does the same when the form is submitted.
  var checkout = document.getElementById('checkout-form');
  var regionData = document.getElementById('checkout-regions');
  if (checkout && regionData) {
    var regions = JSON.parse(regionData.textContent);
    var country = document.getElementById('field-country');
    var regionLabel = document.getElementById('region-label');
    var requestNumber = 0;

    var regionInput = function () { return document.getElementById('field-region'); };

    var swapRegionField = function () {
      var old = regionInput();
      var list = regions.lists[country.value];
      var field;
      if (list) {
        field = document.createElement('select');
        field.required = true;
        var blank = document.createElement('option');
        blank.value = '';
        blank.textContent = 'Choose…';
        field.appendChild(blank);
        Object.keys(list).forEach(function (code) {
          var option = document.createElement('option');
          option.value = code;
          option.textContent = list[code];
          field.appendChild(option);
        });
      } else {
        field = document.createElement('input');
        field.type = 'text';
      }
      field.id = 'field-region';
      field.name = 'region';
      field.setAttribute('autocomplete', 'address-level1');
      old.parentNode.replaceChild(field, old);
      regionLabel.textContent = regions.labels[country.value] || 'State / province / region';
      var optional = document.getElementById('region-optional');
      if (list && optional) { optional.remove(); }
      if (!list && !optional) {
        optional = document.createElement('span');
        optional.className = 'muted';
        optional.id = 'region-optional';
        optional.textContent = ' (optional)';
        regionLabel.parentNode.appendChild(optional);
      }
      var error = document.getElementById('region-error');
      if (error) { error.remove(); }
      field.addEventListener('change', refresh);
    };

    var refresh = function () {
      var chosen = checkout.querySelector('input[name="shipping_rate"]:checked');
      var params = new URLSearchParams({
        country: country.value,
        region: regionInput().value,
        shipping_rate: chosen ? chosen.value : ''
      });
      var number = ++requestNumber;
      fetch(checkout.getAttribute('data-quote-url') + '?' + params.toString(), {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' }
      }).then(function (response) {
        if (response.status === 409) { window.location.reload(); return null; }
        return response.ok ? response.json() : null;
      }).then(function (data) {
        if (!data || number !== requestNumber) { return; }
        document.getElementById('shipping-options').outerHTML = data.shipping;
        document.getElementById('order-summary').outerHTML = data.summary;
      }).catch(function () {});
    };

    // Cart reminders: save the checkout once the shopper gives an email
    var rememberUrl = checkout.getAttribute('data-remember-url');
    var email = document.getElementById('field-email');
    if (rememberUrl && email) {
      var remembered = '';
      email.addEventListener('change', function () {
        var value = email.value.trim();
        if (value === remembered || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) { return; }
        remembered = value;
        fetch(rememberUrl, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content },
          body: new URLSearchParams({ email: value })
        }).catch(function () {});
      });
    }

    country.addEventListener('change', function () { swapRegionField(); refresh(); });
    regionInput().addEventListener('change', refresh);
    checkout.addEventListener('change', function (event) {
      if (event.target.name === 'shipping_rate') { refresh(); }
    });
  }

  // Report charts: a tooltip for the column under the pointer or keyboard focus.
  // Every value is also in the table under the chart.
  document.querySelectorAll('.chart').forEach(function (chart) {
    var tip = chart.querySelector('.chart-tooltip');
    if (!tip) { return; }
    var show = function (slot, x, y) {
      var box = chart.getBoundingClientRect();
      tip.querySelector('strong').textContent = slot.getAttribute('data-tip-value');
      tip.querySelector('span').textContent = slot.getAttribute('data-tip-label');
      tip.hidden = false;
      var half = tip.offsetWidth / 2;
      tip.style.left = Math.min(Math.max(x - box.left, half), box.width - half) + 'px';
      tip.style.top = (y - box.top) + 'px';
    };
    chart.querySelectorAll('.chart-slot').forEach(function (slot) {
      var bar = function () {
        var r = (slot.querySelector('.chart-bar') || slot.querySelector('.chart-hit')).getBoundingClientRect();
        return { x: r.left + r.width / 2, y: slot.querySelector('.chart-bar') ? r.top : r.bottom };
      };
      slot.addEventListener('pointerenter', function () { var p = bar(); show(slot, p.x, p.y); });
      slot.addEventListener('focus', function () { var p = bar(); show(slot, p.x, p.y); });
      slot.addEventListener('pointerleave', function () { tip.hidden = true; });
      slot.addEventListener('blur', function () { tip.hidden = true; });
    });
  });

  // Submit status filters as soon as one is chosen
  document.querySelectorAll('select[data-autosubmit]').forEach(function (select) {
    select.addEventListener('change', function () {
      select.form.submit();
    });
  });

  // Copy a field's value: <button data-copy="field-id">Copy</button>
  document.querySelectorAll('[data-copy]').forEach(function (button) {
    var field = document.getElementById(button.getAttribute('data-copy'));
    if (!field || !navigator.clipboard) {
      button.hidden = true;
      return;
    }
    var label = button.textContent;
    button.addEventListener('click', function () {
      navigator.clipboard.writeText(field.value).then(function () {
        button.textContent = 'Copied';
        setTimeout(function () { button.textContent = label; }, 2000);
      });
    });
  });
  document.querySelectorAll('[data-select-on-focus]').forEach(function (field) {
    field.addEventListener('focus', function () { field.select(); });
  });

  // Refund form: suggest what the customer paid for the items being returned
  // (plus shipping when ticked), until the amount is typed in by hand
  document.querySelectorAll('form[data-refund-form]').forEach(function (form) {
    var amount = form.querySelector('[name=amount]');
    var shipping = form.querySelector('[data-include-shipping]');
    var remaining = Number(form.getAttribute('data-remaining'));
    // An amount filled in from a return request still follows the quantities
    var typed = amount.value !== '' && !form.querySelector('[name=return]');
    amount.addEventListener('input', function () { typed = amount.value !== ''; });
    function suggest() {
      if (typed) {
        return;
      }
      var cents = 0;
      form.querySelectorAll('input[data-unit]').forEach(function (input) {
        cents += Number(input.getAttribute('data-unit')) * Math.max(0, parseInt(input.value, 10) || 0);
      });
      if (shipping && shipping.checked) {
        cents += Number(form.getAttribute('data-shipping'));
      }
      cents = Math.min(Math.round(cents), remaining);
      amount.value = cents > 0 ? (cents / 100).toFixed(2) : '';
    }
    form.querySelectorAll('input[data-unit]').forEach(function (input) {
      input.addEventListener('input', suggest);
    });
    if (shipping) {
      shipping.addEventListener('change', function () {
        typed = false;
        suggest();
      });
    }
  });

  // Theme colors: each theme shows its own color fields, a color picker sits
  // beside each hex field, and the preview follows what's chosen. The palette
  // is worked out the same way as PouchThemes::colorTokens on the server.
  var colorSection = document.querySelector('[data-theme-colors]');
  if (colorSection) {
    var form = colorSection.closest('form');
    var preview = colorSection.querySelector('[data-theme-preview]');
    var colorsTheme = colorSection.querySelector('input[name=colors_theme]');
    var hex = function (value) {
      value = String(value || '').trim().toUpperCase();
      if (value && value[0] !== '#') value = '#' + value;
      return /^#[0-9A-F]{6}$/.test(value) ? value : null;
    };
    var channels = function (c) { return [1, 3, 5].map(function (i) { return parseInt(c.substr(i, 2), 16); }); };
    var mix = function (a, b, amount) {
      var x = channels(a), y = channels(b);
      return '#' + x.map(function (v, i) { return ('0' + Math.round(v + (y[i] - v) * amount).toString(16)).slice(-2); }).join('').toUpperCase();
    };
    var luminance = function (c) {
      var v = channels(c).map(function (n) { n /= 255; return n <= 0.04045 ? n / 12.92 : Math.pow((n + 0.055) / 1.055, 2.4); });
      return 0.2126 * v[0] + 0.7152 * v[1] + 0.0722 * v[2];
    };
    var contrast = function (a, b) {
      var la = luminance(a), lb = luminance(b);
      return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
    };
    var textOn = function (c) { return contrast(c, '#FFFFFF') >= contrast(c, '#111111') ? '#FFFFFF' : '#111111'; };
    var tokens = function (defaults, colors) {
      var t = {};
      var bg = colors.background, text = colors.text, on = textOn(colors.accent);
      t['--store-accent'] = colors.accent;
      t['--store-accent-contrast'] = on;
      t['--store-accent-hover'] = contrast(on, text) >= 4.5 ? text : mix(colors.accent, on === '#FFFFFF' ? '#000000' : '#FFFFFF', 0.2);
      t['--store-background'] = bg;
      t['--store-text'] = text;
      if (bg !== defaults.background || text !== defaults.text) {
        var muted = text;
        for (var a = 0.5; a > 0; a -= 0.05) { if (contrast(mix(text, bg, a), bg) >= 4.5) { muted = mix(text, bg, a); break; } }
        t['--store-muted'] = muted;
        t['--store-surface'] = mix(bg, text, 0.05);
        t['--store-border'] = mix(bg, text, 0.15);
        var control = text;
        for (var b = 0.35; b < 1; b += 0.05) { if (contrast(mix(bg, text, b), bg) >= 3) { control = mix(bg, text, b); break; } }
        t['--store-control-border'] = control;
      }
      return t;
    };
    var blocks = colorSection.querySelectorAll('[data-colors-for]');
    var current = function () { return colorSection.querySelector('[data-colors-for]:not([hidden])'); };
    var update = function () {
      var block = current();
      if (!block) return;
      var defaults = JSON.parse(block.getAttribute('data-defaults'));
      var base = JSON.parse(block.getAttribute('data-tokens'));
      var colors = {};
      var ok = true;
      block.querySelectorAll('input[data-color]').forEach(function (input) {
        colors[input.getAttribute('data-color')] = hex(input.value);
        if (!colors[input.getAttribute('data-color')]) ok = false;
      });
      var all = base;
      if (ok && colors.accent) {
        all = Object.assign({}, base);
        ['--store-muted', '--store-surface', '--store-border', '--store-control-border'].forEach(function (name) {
          if (defaults.background !== colors.background || defaults.text !== colors.text) delete all[name];
        });
        Object.assign(all, tokens(defaults, colors));
      }
      preview.removeAttribute('style');
      Object.keys(all).forEach(function (name) { preview.style.setProperty(name, all[name]); });
      var swatch = form.querySelector('#field-store_theme-' + block.getAttribute('data-colors-for') + ' ~ .theme-swatch');
      if (swatch) {
        swatch.style.background = all['--store-background'];
        swatch.style.setProperty('--swatch-accent', all['--store-accent']);
        swatch.style.setProperty('--swatch-text', all['--store-text']);
        swatch.style.setProperty('--swatch-surface', all['--store-surface'] || '#F6F6F4');
      }
    };
    blocks.forEach(function (block) {
      block.querySelectorAll('.color-input').forEach(function (wrap) {
        var picker = wrap.querySelector('[data-color-picker]');
        var field = wrap.querySelector('input[data-color]');
        picker.hidden = false;
        picker.addEventListener('input', function () { field.value = picker.value.toUpperCase(); update(); });
        field.addEventListener('input', function () { var v = hex(field.value); if (v) picker.value = v; update(); });
      });
      var reset = block.querySelector('[data-reset-colors]');
      if (reset) {
        reset.hidden = false;
        reset.addEventListener('click', function () {
          var defaults = JSON.parse(block.getAttribute('data-defaults'));
          block.querySelectorAll('.color-input').forEach(function (wrap) {
            var field = wrap.querySelector('input[data-color]');
            field.value = defaults[field.getAttribute('data-color')];
            wrap.querySelector('[data-color-picker]').value = field.value;
          });
          update();
        });
      }
    });
    form.querySelectorAll('input[name=store_theme]').forEach(function (radio) {
      radio.addEventListener('change', function () {
        blocks.forEach(function (block) {
          var on = block.getAttribute('data-colors-for') === radio.value;
          block.hidden = !on;
          block.querySelectorAll('input').forEach(function (input) { input.disabled = !on; });
        });
        colorsTheme.value = radio.value;
        var base = radio.closest('.theme-choice').querySelector('.theme-swatch').className.match(/theme-swatch-(\w+)/);
        preview.className = 'theme-preview' + (base ? ' theme-preview-' + base[1] : '');
        update();
      });
    });
  }
});

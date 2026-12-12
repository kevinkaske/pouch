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

  // Submit status filters as soon as one is chosen
  document.querySelectorAll('select[data-autosubmit]').forEach(function (select) {
    select.addEventListener('change', function () {
      select.form.submit();
    });
  });
});

(function () {
  'use strict';

  // Compteur de caractères pour les meta descriptions (repère Google ~ 155 caractères).
  function setupCounters() {
    document.querySelectorAll('[data-cad-counter]').forEach(function (field) {
      var max = parseInt(field.getAttribute('data-cad-counter'), 10) || 155;
      var out = document.getElementById(field.id + '-count');
      if (!out) return;
      function update() {
        var len = field.value.length;
        out.textContent = len + ' / ' + max + ' caractères';
        out.classList.toggle('is-over', len > max);
      }
      field.addEventListener('input', update);
      update();
    });
  }

  // Confirmation explicite avant toute action destructive.
  function setupConfirms() {
    document.querySelectorAll('[data-cad-confirm]').forEach(function (el) {
      el.addEventListener('click', function (e) {
        if (!window.confirm(el.getAttribute('data-cad-confirm'))) {
          e.preventDefault();
        }
      });
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    setupCounters();
    setupConfirms();
  });
})();

/* MediFlow UI behaviour — progressive enhancement only; every action also works without JS. */
(function () {
  'use strict';
  var root = document.documentElement;

  // Display preferences are kept on the device only with the visitor's consent (mf_consent cookie, "preferences").
  var consent = (document.cookie.match(/(?:^|;\s*)mf_consent=v1\.prefs\.([01])/) || [])[1];
  if (consent === '0') {
    try { localStorage.removeItem('mf-theme'); localStorage.removeItem('mf-sidebar'); } catch (e) {}
  }
  function store(key, value) {
    try {
      if (value === undefined) return localStorage.getItem(key);
      if (consent === '1') localStorage.setItem(key, value);
    } catch (e) { return null; }
  }

  // Theme toggle
  document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
    function sync() {
      var dark = root.getAttribute('data-theme') === 'dark';
      btn.setAttribute('aria-pressed', dark ? 'true' : 'false');
      btn.setAttribute('aria-label', dark ? 'Switch to light theme' : 'Switch to dark theme');
      btn.querySelector('[data-icon-sun]').hidden = !dark;
      btn.querySelector('[data-icon-moon]').hidden = dark;
    }
    sync();
    btn.addEventListener('click', function () {
      var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      root.setAttribute('data-theme', next);
      store('mf-theme', next);
      sync();
    });
  });

  // Sidebar: collapse on desktop, slide-in drawer on mobile
  var body = document.body;
  var toggle = document.querySelector('[data-sidebar-toggle]');
  var mq = window.matchMedia('(max-width: 960px)');
  if (store('mf-sidebar') === 'collapsed' && !mq.matches) body.classList.add('sidebar-collapsed');
  if (toggle) {
    toggle.addEventListener('click', function () {
      if (mq.matches) {
        var open = body.classList.toggle('sidebar-open');
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) { var first = document.querySelector('.sidebar a'); if (first) first.focus(); }
      } else {
        var collapsed = body.classList.toggle('sidebar-collapsed');
        toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        store('mf-sidebar', collapsed ? 'collapsed' : 'expanded');
      }
    });
  }
  var backdrop = document.querySelector('.sidebar-backdrop');
  function closeDrawer() { body.classList.remove('sidebar-open'); if (toggle) toggle.setAttribute('aria-expanded', 'false'); }
  if (backdrop) backdrop.addEventListener('click', closeDrawer);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && body.classList.contains('sidebar-open')) { closeDrawer(); if (toggle) toggle.focus(); } });

  // Toasts: auto-dismiss success/info, keep errors until closed
  document.querySelectorAll('.toast').forEach(function (t) {
    var close = t.querySelector('button');
    if (close) close.addEventListener('click', function () { t.remove(); });
    if (!t.classList.contains('toast-error') && !t.classList.contains('toast-warning')) {
      setTimeout(function () { t.remove(); }, 6000);
    }
  });

  // Password show/hide + strength meter
  document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
    var input = document.getElementById(btn.getAttribute('aria-controls'));
    btn.addEventListener('click', function () {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.textContent = show ? 'Hide' : 'Show';
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
    });
  });
  document.querySelectorAll('[data-pw-meter]').forEach(function (input) {
    var bar = document.querySelector(input.getAttribute('data-pw-meter') + ' > span');
    var label = document.querySelector(input.getAttribute('data-pw-meter') + '-label');
    input.addEventListener('input', function () {
      var v = input.value, s = 0;
      if (v.length >= 10) s++;
      if (v.length >= 14) s++;
      if (/[a-z]/.test(v) && /[A-Z]/.test(v)) s++;
      if (/\d/.test(v)) s++;
      if (/[^A-Za-z0-9]/.test(v)) s++;
      var pct = Math.min(100, s * 20), colors = ['#b42318', '#b42318', '#c2410c', '#a16207', '#0f7a4f', '#0f7a4f'];
      var words = ['Too short', 'Weak', 'Fair', 'Good', 'Strong', 'Very strong'];
      bar.style.width = (v ? Math.max(pct, 8) : 0) + '%';
      bar.style.background = colors[s];
      if (label) label.textContent = v ? 'Strength: ' + words[s] : '';
    });
  });

  // Sign-in pages: drop the offline copy of the record form so the next person never sees the previous user's page.
  // (Offline drafts stay in IndexedDB, encrypted, and are only offered to the user who wrote them.)
  if (document.body.hasAttribute('data-clear-offline') && window.caches) { caches.delete('mf-pages-v1').catch(function () {}); }

  document.querySelectorAll('[data-print]').forEach(function (btn) { btn.addEventListener('click', function () { window.print(); }); });

  // Confirmation dialogs for destructive / important forms: <form data-confirm="Message">
  var dialog = document.getElementById('confirm-dialog');
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      if (form.dataset.confirmed === '1' || !dialog || typeof dialog.showModal !== 'function') return;
      e.preventDefault();
      dialog.querySelector('[data-confirm-text]').textContent = form.getAttribute('data-confirm');
      dialog.showModal();
      dialog.addEventListener('close', function onClose() {
        dialog.removeEventListener('close', onClose);
        if (dialog.returnValue === 'ok') { form.dataset.confirmed = '1'; form.requestSubmit ? form.requestSubmit() : form.submit(); }
      });
    });
  });

  // Confirmation for one specific submit button in a multi-button form: <button data-confirm-click="Message">
  document.querySelectorAll('button[data-confirm-click]').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      if (btn.dataset.confirmed === '1' || !dialog || typeof dialog.showModal !== 'function') return;
      e.preventDefault();
      dialog.querySelector('[data-confirm-text]').textContent = btn.getAttribute('data-confirm-click');
      dialog.showModal();
      dialog.addEventListener('close', function onClose() {
        dialog.removeEventListener('close', onClose);
        if (dialog.returnValue === 'ok') {
          btn.dataset.confirmed = '1';
          if (btn.form.requestSubmit) { btn.form.requestSubmit(btn); } else { btn.click(); }
        }
      });
    });
  });

  // Prescription form: add another medicine row from the <template>
  document.querySelectorAll('[data-add-row]').forEach(function (btn) {
    var tpl = document.getElementById(btn.getAttribute('data-add-row'));
    var target = document.getElementById(btn.getAttribute('data-target'));
    btn.addEventListener('click', function () {
      var n = target.querySelectorAll('[data-row]').length;
      if (n >= 15) { btn.disabled = true; return; }
      var html = tpl.innerHTML.replace(/__N__/g, String(n)).replace(/__NUM__/g, String(n + 1));
      target.insertAdjacentHTML('beforeend', html);
      var first = target.querySelector('[data-row]:last-child input');
      if (first) first.focus();
    });
  });

  // Prevent double submission and show a loading state
  document.querySelectorAll('form').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      if (e.defaultPrevented) return;
      var btn = form.querySelector('[type="submit"][data-loading]');
      if (!btn) return;
      if (form.dataset.submitting === '1') { e.preventDefault(); return; }
      form.dataset.submitting = '1';
      btn.classList.add('is-loading');
      btn.setAttribute('aria-disabled', 'true');
      var text = btn.getAttribute('data-loading');
      if (text) { var lbl = btn.querySelector('[data-label]'); if (lbl) lbl.textContent = text; }
    });
  });
})();

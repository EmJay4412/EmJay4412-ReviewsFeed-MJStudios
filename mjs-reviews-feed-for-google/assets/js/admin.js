/* MJS Reviews Feed admin: confirm before destructive actions, show/hide typed API keys. */
(function () {
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (f && f.getAttribute && f.getAttribute('data-mjgr-confirm') === 'clear') {
      var msg = (window.mjgrAdmin && window.mjgrAdmin.confirmClear) || 'Are you sure?';
      if (!window.confirm(msg)) { e.preventDefault(); }
    }
    // Never submit a key field as plain text: switch it back before saving.
    if (f && f.querySelectorAll) {
      var eyes = f.querySelectorAll('[data-mjgr-eye]');
      for (var i = 0; i < eyes.length; i++) { setVisible(eyes[i], false); }
    }
  });

  function setVisible(btn, show) {
    var input = document.getElementById(btn.getAttribute('data-mjgr-eye'));
    if (!input) { return; }
    input.type = show ? 'text' : 'password';
    btn.setAttribute('aria-pressed', show ? 'true' : 'false');
    btn.setAttribute('aria-label', show ? 'Hide key' : 'Show key');
    var icon = btn.querySelector('.dashicons');
    if (icon) {
      icon.classList.toggle('dashicons-visibility', !show);
      icon.classList.toggle('dashicons-hidden', show);
    }
  }

  // Show only the key field for the selected review source.
  document.addEventListener('change', function (e) {
    if (!e.target || e.target.id !== 'mjgr-provider') { return; }
    var fields = document.querySelectorAll('[data-mjgr-source]');
    for (var i = 0; i < fields.length; i++) {
      fields[i].hidden = fields[i].getAttribute('data-mjgr-source') !== e.target.value;
    }
  });

  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('[data-mjgr-eye]') : null;
    if (!btn) { return; }
    e.preventDefault();
    setVisible(btn, btn.getAttribute('aria-pressed') !== 'true');
  });
})();

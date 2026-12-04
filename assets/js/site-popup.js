(function (window, document) {
  var ICONS = {
    success: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>',
    error: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" /></svg>',
    warning: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" /></svg>',
    info: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z" /></svg>',
    question: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9 5.25h.008v.008H12v-.008z" /></svg>'
  };

  var TOAST_ICONS = {
    success: ICONS.success,
    error: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9.75 9.75l4.5 4.5m0-4.5l-4.5 4.5M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>',
    warning: ICONS.warning,
    info: ICONS.info
  };

  function iconClass(type) {
    return type === 'success' ? ' wrongcred-icon-success'
      : type === 'warning' ? ' wrongcred-icon-warning'
      : type === 'question' ? ' wrongcred-icon-question'
      : type === 'info' ? ' wrongcred-icon-question'
      : '';
  }

  function makeOverlay() {
    var overlay = document.createElement('div');
    overlay.className = 'wrongcred-overlay';
    document.body.appendChild(overlay);
    return overlay;
  }

  function escapeHtml(str) {
    var div = document.createElement('div');
    div.textContent = str == null ? '' : String(str);
    return div.innerHTML;
  }

  function confirmPopup(opts) {
    opts = opts || {};
    var icon = opts.icon || 'question';
    return new Promise(function (resolve) {
      var overlay = makeOverlay();
      overlay.innerHTML =
        '<div class="wrongcred-modal" role="dialog" aria-modal="true">' +
          '<div class="wrongcred-icon' + iconClass(icon) + '">' + (ICONS[icon] || ICONS.question) + '</div>' +
          '<h3>' + escapeHtml(opts.title || 'Are you sure?') + '</h3>' +
          (opts.text ? '<p>' + escapeHtml(opts.text) + '</p>' : '<p></p>') +
          '<div class="wrongcred-actions">' +
            '<button type="button" class="wrongcred-btn-cancel">' + escapeHtml(opts.cancelText || 'Cancel') + '</button>' +
            '<button type="button" class="wrongcred-btn-confirm' + (opts.danger ? ' danger' : '') + '">' + escapeHtml(opts.confirmText || 'Yes, continue') + '</button>' +
          '</div>' +
        '</div>';

      requestAnimationFrame(function () { overlay.classList.add('show'); });

      function finish(result) {
        overlay.classList.remove('show');
        setTimeout(function () {
          if (overlay.parentNode) overlay.parentNode.removeChild(overlay);
        }, 150);
        resolve(result);
      }

      overlay.querySelector('.wrongcred-btn-confirm').addEventListener('click', function () { finish(true); });
      overlay.querySelector('.wrongcred-btn-cancel').addEventListener('click', function () { finish(false); });
      overlay.addEventListener('click', function (e) {
        if (e.target === overlay) finish(false);
      });
    });
  }

  function alertPopup(opts) {
    opts = opts || {};
    var type = ['error', 'warning', 'info', 'success'].indexOf(opts.type) > -1 ? opts.type : 'error';
    var icon = type === 'success' ? 'success' : type === 'warning' ? 'warning' : type === 'info' ? 'info' : 'error';
    return new Promise(function (resolve) {
      var overlay = makeOverlay();
      overlay.innerHTML =
        '<div class="wrongcred-modal" role="alertdialog" aria-modal="true">' +
          '<div class="wrongcred-icon' + iconClass(icon) + '">' + (ICONS[icon === 'info' ? 'info' : icon] || ICONS.error) + '</div>' +
          '<h3>' + escapeHtml(opts.title || (type === 'success' ? 'Success' : 'Something went wrong')) + '</h3>' +
          (opts.text ? '<p>' + escapeHtml(opts.text) + '</p>' : '<p></p>') +
          '<div class="wrongcred-actions">' +
            '<button type="button" class="wrongcred-btn-confirm">' + escapeHtml(opts.okText || 'OK') + '</button>' +
          '</div>' +
        '</div>';
      requestAnimationFrame(function () { overlay.classList.add('show'); });

      function finish() {
        overlay.classList.remove('show');
        setTimeout(function () {
          if (overlay.parentNode) overlay.parentNode.removeChild(overlay);
        }, 150);
        resolve();
      }

      overlay.querySelector('.wrongcred-btn-confirm').focus();
      overlay.querySelector('.wrongcred-btn-confirm').addEventListener('click', finish);
      overlay.addEventListener('click', function (e) { if (e.target === overlay) finish(); });
      document.addEventListener('keydown', function onKey(e) {
        if (e.key === 'Escape') { document.removeEventListener('keydown', onKey); finish(); }
      });
    });
  }

  var toastStack = null;
  var MAX_TOASTS = 4;

  function getToastStack() {
    if (!toastStack || !toastStack.parentNode) {
      toastStack = document.createElement('div');
      toastStack.className = 'doems-toast-stack';
      toastStack.setAttribute('role', 'region');
      toastStack.setAttribute('aria-label', 'Notifications');
      document.body.appendChild(toastStack);
    }
    return toastStack;
  }

  function toastPopup(opts) {
    opts = opts || {};
    var type = ['success', 'error', 'warning', 'info', 'question'].indexOf(opts.type) > -1 ? opts.type : 'success';
    if (type === 'question') type = 'info';
    var title = opts.title || '';
    var text = opts.text || '';
    if (!title && text) { title = text; text = ''; }

    var stack = getToastStack();

    var existing = stack.querySelectorAll('.doems-toast');
    for (var i = 0; i < existing.length; i++) {
      if (existing[i].getAttribute('data-key') === type + '|' + title + '|' + text) return;
    }
    while (existing.length >= MAX_TOASTS) {
      existing[0].parentNode.removeChild(existing[0]);
      existing = stack.querySelectorAll('.doems-toast');
    }

    var duration = opts.duration || (type === 'error' || type === 'warning' ? 5000 : 3500);
    var toast = document.createElement('div');
    toast.className = 'doems-toast toast-' + type;
    toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
    toast.setAttribute('data-key', type + '|' + title + '|' + text);
    toast.innerHTML =
      '<div class="doems-toast-icon">' + (TOAST_ICONS[type] || TOAST_ICONS.success) + '</div>' +
      '<div class="doems-toast-body">' +
        '<div class="doems-toast-title">' + escapeHtml(title) + '</div>' +
        (text ? '<div class="doems-toast-text">' + escapeHtml(text) + '</div>' : '') +
      '</div>' +
      '<button type="button" class="doems-toast-close" aria-label="Dismiss">&times;</button>';
    stack.appendChild(toast);
    requestAnimationFrame(function () { requestAnimationFrame(function () { toast.classList.add('show'); }); });

    var timer = null;
    function dismiss() {
      clearTimeout(timer);
      toast.classList.remove('show');
      toast.classList.add('hide');
      setTimeout(function () { if (toast.parentNode) toast.parentNode.removeChild(toast); }, 300);
    }
    function start() { timer = setTimeout(dismiss, duration); }
    toast.querySelector('.doems-toast-close').addEventListener('click', dismiss);
    toast.addEventListener('mouseenter', function () { clearTimeout(timer); });
    toast.addEventListener('mouseleave', start);
    start();
  }

  window.SitePopup = {
    alert: alertPopup,
    confirm: confirmPopup,
    toast: toastPopup
  };

  function armButtonForLoading(btn) {
    if (!btn || btn.dataset.doemsArmed === '1') return;
    btn.dataset.doemsArmed = '1';
    if (btn.querySelector('.dots-container')) return;

    var label = document.createElement('span');
    label.className = 'btn-label';
    while (btn.firstChild) label.appendChild(btn.firstChild);

    var dots = document.createElement('span');
    dots.className = 'dots-container';
    dots.innerHTML = '<span class="dot"></span><span class="dot"></span><span class="dot"></span>';

    btn.appendChild(label);
    btn.appendChild(dots);
  }

  function setButtonLoading(form) {
    if (!form) return;
    var btn = form.querySelector('button[type="submit"]:not(:disabled), input[type="submit"]:not(:disabled)')
      || form.querySelector('button:not([type]):not(:disabled)');
    if (!btn) return;
    armButtonForLoading(btn);
    btn.classList.add('is-loading');
    btn.disabled = true;
  }

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!(form instanceof HTMLFormElement)) return;
    if (form.classList.contains('confirm-delete-form') || form.classList.contains('confirm-action-form')) return;
    if (form.checkValidity && !form.checkValidity()) return;
    setButtonLoading(form);
  }, true);

  window.doemsSetButtonLoading = setButtonLoading;
})(window, document);

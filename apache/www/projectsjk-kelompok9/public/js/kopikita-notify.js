/* ==========================================================================
   KOPIKITA CUSTOM NOTIFICATION & DIALOG SYSTEM (window.KKNotify)
   Pure Vanilla JS — Zero External Libraries — 100% XSS-Safe (textContent only)
   ========================================================================== */
(function (window, document) {
  'use strict';

  if (window.KKNotify && window.KKNotify.__kkInitialized) {
    return;
  }

  var SVG_NS = 'http://www.w3.org/2000/svg';
  var MAX_VISIBLE_TOASTS = 5;
  var DEFAULT_TOAST_DURATION = 3600;
  var EXIT_ANIM_MS = 220;

  var DEFAULT_TITLES = {
    success: 'Berhasil',
    error: 'Gagal',
    danger: 'Konfirmasi',
    warning: 'Perhatian',
    info: 'Informasi'
  };

  var LEADING_EMOJI_RE = /^[\u2705\u274C\u26A0\u2139]\uFE0F?\s*/;

  var toastContainer = null;
  var activeToasts = [];
  var dialogQueue = [];
  var isDialogActive = false;

  function normalizeType(rawType, allowDanger) {
    var t = String(rawType || 'info').toLowerCase().trim();
    if (t === 'danger') {
      return allowDanger ? 'danger' : 'error';
    }
    if (t === 'success' || t === 'error' || t === 'warning' || t === 'info') {
      return t;
    }
    return 'info';
  }

  function cleanMessage(raw) {
    var str = raw === null || raw === undefined ? '' : String(raw);
    return str.trim().replace(LEADING_EMOJI_RE, '');
  }

  function createSvgIcon(type) {
    var svg = document.createElementNS(SVG_NS, 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2.2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');

    var addPath = function (d) {
      var p = document.createElementNS(SVG_NS, 'path');
      p.setAttribute('d', d);
      svg.appendChild(p);
    };

    var addCircle = function (cx, cy, r) {
      var c = document.createElementNS(SVG_NS, 'circle');
      c.setAttribute('cx', cx);
      c.setAttribute('cy', cy);
      c.setAttribute('r', r);
      svg.appendChild(c);
    };

    if (type === 'success') {
      addCircle('12', '12', '9');
      addPath('M8.5 12.5l2.3 2.3 4.7-5.1');
    } else if (type === 'error' || type === 'danger') {
      addCircle('12', '12', '9');
      addPath('M9 9l6 6');
      addPath('M15 9l-6 6');
    } else if (type === 'warning') {
      addPath('M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z');
      addPath('M12 9v4');
      addPath('M12 17h.01');
    } else {
      addCircle('12', '12', '9');
      addPath('M12 16v-4');
      addPath('M12 8h.01');
    }

    return svg;
  }

  // =========================================================================
  // SCROLL-LOCK HYGIENE
  // =========================================================================
  function hasOtherOpenModals() {
    return Boolean(
      document.querySelector(
        '.native-modal.show, .shift-modal.is-open, dialog[open]'
      )
    );
  }

  function lockScroll() {
    if (document.documentElement) {
      document.documentElement.classList.add('kk-notify-scroll-lock');
    }
    if (document.body) {
      document.body.classList.add('kk-notify-scroll-lock');
    }
  }

  function unlockScroll() {
    var html = document.documentElement;
    var body = document.body;

    if (html) {
      html.classList.remove('kk-notify-scroll-lock');
    }
    if (body) {
      body.classList.remove('kk-notify-scroll-lock');
    }

    if (!hasOtherOpenModals()) {
      if (html) {
        html.classList.remove('modal-open', 'no-scroll');
        if (html.style.overflow === 'hidden') {
          html.style.overflow = '';
        }
      }
      if (body) {
        body.classList.remove('modal-open', 'no-scroll');
        if (body.style.overflow === 'hidden') {
          body.style.overflow = '';
        }
      }
    }
  }

  // =========================================================================
  // TOAST NOTIFICATIONS (NON-BLOCKING, TOP LAYER VIA POPOVER WHEN SUPPORTED)
  // =========================================================================
  function ensureToastContainer() {
    if (!toastContainer || !document.body.contains(toastContainer)) {
      toastContainer = document.createElement('div');
      toastContainer.className = 'kk-toast-container';
      toastContainer.setAttribute('role', 'region');
      toastContainer.setAttribute('aria-label', 'Notifikasi KopiKita');
      toastContainer.setAttribute('aria-live', 'polite');

      if (typeof toastContainer.showPopover === 'function') {
        toastContainer.setAttribute('popover', 'manual');
      }

      document.body.appendChild(toastContainer);
    }

    promoteToastContainer();
    return toastContainer;
  }

  function promoteToastContainer() {
    if (!toastContainer || typeof toastContainer.showPopover !== 'function') {
      return;
    }
    try {
      var isOpen = false;
      try {
        isOpen = toastContainer.matches(':popover-open');
      } catch (errMatch) {
        isOpen = false;
      }

      var hasOpenDialog = Boolean(document.querySelector('dialog[open]'));
      if (isOpen && hasOpenDialog && typeof toastContainer.hidePopover === 'function') {
        toastContainer.hidePopover();
        isOpen = false;
      }
      if (!isOpen) {
        toastContainer.showPopover();
      }
    } catch (err) {
      // Fallback safely to high z-index positioning if popover API throws
    }
  }

  function maybeHideEmptyToastPopover() {
    if (!toastContainer || activeToasts.length > 0) return;
    if (typeof toastContainer.hidePopover !== 'function') return;
    try {
      if (toastContainer.matches(':popover-open')) {
        toastContainer.hidePopover();
      }
    } catch (err) {
      // Ignore safely
    }
  }

  function removeToastEntry(entry) {
    if (!entry || entry.removed) return;
    entry.removed = true;

    if (entry.timerId !== null) {
      window.clearTimeout(entry.timerId);
      entry.timerId = null;
    }

    var idx = activeToasts.indexOf(entry);
    if (idx !== -1) {
      activeToasts.splice(idx, 1);
    }

    entry.el.classList.remove('kk-toast--enter');
    entry.el.classList.add('kk-toast--exit');

    window.setTimeout(function () {
      if (entry.el.parentNode) {
        entry.el.parentNode.removeChild(entry.el);
      }
      maybeHideEmptyToastPopover();
    }, EXIT_ANIM_MS);
  }

  function dismissAllToasts() {
    var snapshot = activeToasts.slice();
    for (var i = 0; i < snapshot.length; i++) {
      removeToastEntry(snapshot[i]);
    }
  }

  function toast(message, type, options) {
    var opts = options && typeof options === 'object' ? options : {};
    var normType = normalizeType(type, false);
    var cleaned = cleanMessage(message);
    var titleText = opts.title !== undefined && opts.title !== null && String(opts.title).trim() !== ''
      ? String(opts.title).trim()
      : DEFAULT_TITLES[normType];
    var duration = typeof opts.duration === 'number' && !isNaN(opts.duration)
      ? Math.max(0, opts.duration)
      : DEFAULT_TOAST_DURATION;

    if (!document.body) {
      document.addEventListener('DOMContentLoaded', function () {
        toast(message, normType, opts);
      }, { once: true });
      return null;
    }

    var container = ensureToastContainer();

    while (activeToasts.length >= MAX_VISIBLE_TOASTS) {
      removeToastEntry(activeToasts[0]);
    }

    var card = document.createElement('div');
    card.className = 'kk-toast kk-toast--' + normType;
    card.setAttribute('role', normType === 'error' ? 'alert' : 'status');

    var iconWrap = document.createElement('div');
    iconWrap.className = 'kk-toast__icon';
    iconWrap.appendChild(createSvgIcon(normType));

    var body = document.createElement('div');
    body.className = 'kk-toast__body';

    var titleEl = document.createElement('div');
    titleEl.className = 'kk-toast__title';
    titleEl.textContent = titleText;

    var msgEl = document.createElement('div');
    msgEl.className = 'kk-toast__message';
    msgEl.textContent = cleaned;

    body.appendChild(titleEl);
    body.appendChild(msgEl);

    var closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'kk-toast__close';
    closeBtn.setAttribute('aria-label', 'Tutup notifikasi');
    closeBtn.textContent = '\u00d7';

    card.appendChild(iconWrap);
    card.appendChild(body);
    card.appendChild(closeBtn);

    var progressEl = null;
    if (duration > 0) {
      progressEl = document.createElement('div');
      progressEl.className = 'kk-toast__progress';
      progressEl.style.animationDuration = duration + 'ms';
      card.appendChild(progressEl);
    }

    container.appendChild(card);

    var entry = {
      el: card,
      timerId: null,
      remaining: duration,
      startedAt: 0,
      removed: false
    };

    var startTimer = function () {
      if (duration <= 0 || entry.removed) return;
      if (entry.timerId !== null) {
        window.clearTimeout(entry.timerId);
      }
      entry.startedAt = Date.now();
      entry.timerId = window.setTimeout(function () {
        removeToastEntry(entry);
      }, entry.remaining);
    };

    var pauseTimer = function () {
      if (duration <= 0 || entry.removed || entry.timerId === null) return;
      window.clearTimeout(entry.timerId);
      entry.timerId = null;
      var elapsed = Date.now() - entry.startedAt;
      entry.remaining = Math.max(0, entry.remaining - elapsed);
    };

    closeBtn.addEventListener('click', function () {
      removeToastEntry(entry);
    });

    if (duration > 0) {
      card.addEventListener('mouseenter', pauseTimer);
      card.addEventListener('mouseleave', startTimer);
    }

    activeToasts.push(entry);

    window.requestAnimationFrame(function () {
      if (!entry.removed) {
        card.classList.add('kk-toast--enter');
        startTimer();
      }
    });

    return {
      close: function () {
        removeToastEntry(entry);
      }
    };
  }

  // =========================================================================
  // MODAL DIALOG QUEUE (alert, confirm, prompt)
  // =========================================================================
  function getFocusableElements(root) {
    var list = root.querySelectorAll(
      'button:not([disabled]), input:not([disabled]), textarea:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])'
    );
    var result = [];
    for (var i = 0; i < list.length; i++) {
      if (list[i].offsetParent !== null) {
        result.push(list[i]);
      }
    }
    return result;
  }

  function enqueueDialog(config) {
    return new Promise(function (resolve) {
      dialogQueue.push({ config: config, resolve: resolve });
      processNextDialog();
    });
  }

  function processNextDialog() {
    if (isDialogActive || dialogQueue.length === 0) return;

    if (!document.body) {
      document.addEventListener('DOMContentLoaded', processNextDialog, { once: true });
      return;
    }

    isDialogActive = true;
    var item = dialogQueue.shift();
    openDialogInstance(item.config, function (result) {
      isDialogActive = false;
      item.resolve(result);
      processNextDialog();
    });
  }

  function openDialogInstance(cfg, done) {
    var previousActive = document.activeElement;
    var supportsDialog = typeof HTMLDialogElement === 'function'
      && typeof document.createElement('dialog').showModal === 'function';

    var overlay = document.createElement(supportsDialog ? 'dialog' : 'div');
    overlay.className = supportsDialog
      ? 'kk-notify-dialog'
      : 'kk-notify-dialog kk-notify-dialog--fallback';
    if (!supportsDialog) {
      overlay.setAttribute('role', 'dialog');
      overlay.setAttribute('aria-modal', 'true');
    }

    var titleId = 'kk-dialog-title-' + Date.now() + '-' + Math.floor(Math.random() * 10000);
    var msgId = 'kk-dialog-msg-' + Date.now() + '-' + Math.floor(Math.random() * 10000);
    overlay.setAttribute('aria-labelledby', titleId);
    overlay.setAttribute('aria-describedby', msgId);

    var card = document.createElement('div');
    card.className = 'kk-dialog-card kk-dialog-card--' + cfg.type;

    var strip = document.createElement('div');
    strip.className = 'kk-dialog-card__strip';
    card.appendChild(strip);

    var body = document.createElement('div');
    body.className = 'kk-dialog-card__body';

    var head = document.createElement('div');
    head.className = 'kk-dialog-card__head';

    var iconWrap = document.createElement('div');
    iconWrap.className = 'kk-dialog-card__icon';
    iconWrap.appendChild(createSvgIcon(cfg.type));

    var textWrap = document.createElement('div');
    textWrap.className = 'kk-dialog-card__text';

    var titleEl = document.createElement('h3');
    titleEl.id = titleId;
    titleEl.className = 'kk-dialog-card__title';
    titleEl.textContent = cfg.title;

    var msgEl = document.createElement('p');
    msgEl.id = msgId;
    msgEl.className = 'kk-dialog-card__message';
    msgEl.textContent = cfg.message;

    textWrap.appendChild(titleEl);
    textWrap.appendChild(msgEl);

    var closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'kk-dialog-card__close';
    closeBtn.setAttribute('aria-label', 'Tutup dialog');
    closeBtn.textContent = '\u00d7';

    head.appendChild(iconWrap);
    head.appendChild(textWrap);
    head.appendChild(closeBtn);
    body.appendChild(head);

    var inputEl = null;
    if (cfg.mode === 'prompt') {
      inputEl = document.createElement('input');
      inputEl.type = 'text';
      inputEl.className = 'kk-dialog-card__input';
      inputEl.value = cfg.defaultValue;
      if (cfg.placeholder) {
        inputEl.placeholder = cfg.placeholder;
      }
      if (cfg.readOnly) {
        inputEl.readOnly = true;
      }
      body.appendChild(inputEl);
    }

    var footer = document.createElement('div');
    footer.className = 'kk-dialog-card__footer';

    var cancelBtn = null;
    if (cfg.showCancel) {
      cancelBtn = document.createElement('button');
      cancelBtn.type = 'button';
      cancelBtn.className = 'kk-btn kk-btn--secondary';
      cancelBtn.textContent = cfg.cancelText;
      footer.appendChild(cancelBtn);
    }

    var confirmBtn = document.createElement('button');
    confirmBtn.type = 'button';
    confirmBtn.className = 'kk-btn ' + (cfg.danger ? 'kk-btn--danger' : 'kk-btn--primary');
    confirmBtn.textContent = cfg.confirmText;
    footer.appendChild(confirmBtn);

    card.appendChild(body);
    card.appendChild(footer);
    overlay.appendChild(card);

    var settled = false;
    var cleaned = false;

    var getConfirmValue = function () {
      if (cfg.mode === 'prompt') {
        return inputEl ? inputEl.value : '';
      }
      return true;
    };

    var getCancelValue = function () {
      return cfg.mode === 'prompt' ? null : false;
    };

    var cleanupDomAndListeners = function () {
      if (cleaned) return;
      cleaned = true;
      window.removeEventListener('keydown', onKeyDown, true);
      if (overlay.parentNode) {
        overlay.parentNode.removeChild(overlay);
      }
      unlockScroll();
      if (previousActive && typeof previousActive.focus === 'function' && document.contains(previousActive)) {
        try {
          previousActive.focus({ preventScroll: true });
        } catch (err) {
          // Ignore focus restoration error
        }
      }
    };

    var finish = function (value) {
      if (settled) return;
      settled = true;

      if (supportsDialog && overlay.open) {
        try {
          overlay.close();
        } catch (err) {
          cleanupDomAndListeners();
        }
      } else {
        cleanupDomAndListeners();
      }

      done(value);
    };

    var onKeyDown = function (event) {
      if (settled) return;

      if (event.key === 'Escape') {
        event.preventDefault();
        event.stopImmediatePropagation();
        finish(getCancelValue());
        return;
      }

      if (event.key === 'Enter') {
        var active = document.activeElement;
        if (active === cancelBtn || active === closeBtn) {
          return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        finish(getConfirmValue());
        return;
      }

      if (event.key === 'Tab') {
        var focusables = getFocusableElements(card);
        if (focusables.length === 0) return;
        var first = focusables[0];
        var last = focusables[focusables.length - 1];
        if (event.shiftKey && document.activeElement === first) {
          event.preventDefault();
          last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
          event.preventDefault();
          first.focus();
        }
      }
    };

    closeBtn.addEventListener('click', function () {
      finish(getCancelValue());
    });

    if (cancelBtn) {
      cancelBtn.addEventListener('click', function () {
        finish(getCancelValue());
      });
    }

    confirmBtn.addEventListener('click', function () {
      finish(getConfirmValue());
    });

    if (cfg.closeOnBackdrop) {
      overlay.addEventListener('click', function (event) {
        if (supportsDialog) {
          if (event.target !== overlay) return;
          var rect = card.getBoundingClientRect();
          var outside =
            event.clientX < rect.left ||
            event.clientX > rect.right ||
            event.clientY < rect.top ||
            event.clientY > rect.bottom;
          if (outside) {
            finish(getCancelValue());
          }
        } else if (event.target === overlay) {
          finish(getCancelValue());
        }
      });
    }

    if (supportsDialog) {
      overlay.addEventListener('cancel', function (event) {
        event.preventDefault();
        finish(getCancelValue());
      });
      overlay.addEventListener('close', function () {
        cleanupDomAndListeners();
        if (!settled) {
          settled = true;
          done(getCancelValue());
        }
      });
    }

    document.body.appendChild(overlay);
    lockScroll();
    window.addEventListener('keydown', onKeyDown, true);

    if (supportsDialog) {
      try {
        overlay.showModal();
      } catch (err) {
        overlay.classList.add('kk-notify-dialog--fallback');
      }
    }

    // Focus target after render
    window.requestAnimationFrame(function () {
      if (settled) return;
      if (inputEl) {
        inputEl.focus();
        try {
          inputEl.select();
        } catch (err) {
          // Ignore select error
        }
      } else {
        confirmBtn.focus();
      }
    });
  }

  function alertDialog(message, options) {
    var opts = options && typeof options === 'object' ? options : {};
    var type = normalizeType(opts.type || 'info', true);
    return enqueueDialog({
      mode: 'alert',
      type: type,
      title: opts.title ? String(opts.title) : (type === 'info' ? 'Informasi' : DEFAULT_TITLES[type]),
      message: cleanMessage(message),
      confirmText: opts.confirmText ? String(opts.confirmText) : 'OK',
      cancelText: '',
      showCancel: false,
      danger: Boolean(opts.danger),
      closeOnBackdrop: opts.closeOnBackdrop !== false
    });
  }

  function confirmDialog(message, options) {
    var opts = options && typeof options === 'object' ? options : {};
    var danger = Boolean(opts.danger);
    var type = normalizeType(opts.type || (danger ? 'danger' : 'warning'), true);
    return enqueueDialog({
      mode: 'confirm',
      type: type,
      title: opts.title ? String(opts.title) : 'Konfirmasi',
      message: cleanMessage(message),
      confirmText: opts.confirmText ? String(opts.confirmText) : 'Ya, Lanjutkan',
      cancelText: opts.cancelText ? String(opts.cancelText) : 'Batal',
      showCancel: true,
      danger: danger,
      closeOnBackdrop: opts.closeOnBackdrop !== false
    });
  }

  function promptDialog(message, defaultValue, options) {
    var opts = options && typeof options === 'object' ? options : {};
    var type = normalizeType(opts.type || 'info', true);
    return enqueueDialog({
      mode: 'prompt',
      type: type,
      title: opts.title ? String(opts.title) : 'Input',
      message: cleanMessage(message),
      defaultValue: defaultValue === null || defaultValue === undefined ? '' : String(defaultValue),
      placeholder: opts.placeholder ? String(opts.placeholder) : '',
      readOnly: Boolean(opts.readOnly),
      confirmText: opts.confirmText ? String(opts.confirmText) : 'OK',
      cancelText: opts.cancelText ? String(opts.cancelText) : 'Batal',
      showCancel: true,
      danger: Boolean(opts.danger),
      closeOnBackdrop: opts.closeOnBackdrop !== false
    });
  }

  window.KKNotify = {
    __kkInitialized: true,
    toast: toast,
    alert: alertDialog,
    confirm: confirmDialog,
    prompt: promptDialog,
    dismissAllToasts: dismissAllToasts
  };
})(window, document);

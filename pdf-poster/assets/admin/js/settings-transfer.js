(function () {
  "use strict";

  var cfg = window.pdfpSettingsTransfer || {};
  var t = cfg.i18n || {};

  function wirePanel(box) {
    var file = box.querySelector(".pdfp-transfer__file");
    var status = box.querySelector(".pdfp-transfer__status");
    var importBtns = box.querySelectorAll(".pdfp-transfer__import");
    var importBtn = importBtns[0];
    if (!file || !status || !importBtn) return;
    var isNew = box.getAttribute("data-post") === "0";

    function busy(on) {
      Array.prototype.forEach.call(importBtns, function (b) { b.disabled = on; });
    }

    /** Only the state classes change, so any extra class the panel gave the line stays. */
    function say(text, cls) {
      status.textContent = text;
      status.classList.remove("is-error", "is-ok");
      if (cls) status.classList.add(cls);
    }

    Array.prototype.forEach.call(importBtns, function (b) {
      b.addEventListener("click", function () {
        file.value = "";
        file.click();
      });
    });

    file.addEventListener("change", function () {
      var f = file.files && file.files[0];
      if (!f) return;
      if (f.size > (cfg.maxBytes || 512000)) {
        say(t.tooLarge, "is-error");
        return;
      }
      var reader = new FileReader();
      reader.onload = function () {
        var data;
        try {
          data = JSON.parse(reader.result);
        } catch (e) {
          say(t.invalid, "is-error");
          return;
        }
        if (!data || data.format !== cfg.format || typeof data.settings !== "object") {
          say(t.notOurs, "is-error");
          return;
        }
        if (!isNew && !window.confirm(t.confirm)) return;

        say(isNew ? t.creating : t.importing);
        busy(true);
        var body = new FormData();
        body.append("action", "pdfp_import_settings");
        body.append("post", box.getAttribute("data-post"));
        body.append("nonce", box.getAttribute("data-nonce"));
        body.append("use_pdf", box.querySelector(".pdfp-transfer__usepdf").checked ? "1" : "0");
        body.append("data", reader.result);

        fetch(window.ajaxurl || cfg.ajaxUrl, { method: "POST", credentials: "same-origin", body: body })
          .then(function (r) {
            return r.json();
          })
          .then(function (r) {
            if (!r || !r.success) {
              busy(false);
              say((r && r.data && r.data.message) || t.failed, "is-error");
              return;
            }
            say(t.done, "is-ok");
            if (window.jQuery) window.jQuery(window).off("beforeunload");
            window.onbeforeunload = null;
            window.location.href = r.data.redirect;
          })
          .catch(function () {
            busy(false);
            say(t.retry, "is-error");
          });
      };
      reader.readAsText(f);
    });
  }

  function wireMenu(menu) {
    var toggle = menu.querySelector(".pdfp-transfer-menu__toggle");
    var panel = menu.querySelector(".pdfp-transfer-menu__panel");
    if (!toggle || !panel) return;

    function setOpen(open, returnFocus) {
      panel.hidden = !open;
      toggle.setAttribute("aria-expanded", open ? "true" : "false");
      menu.classList.toggle("is-open", open);
      if (open) {
        var first = panel.querySelector(".pdfp-transfer__import");
        if (first) first.focus();
      } else if (returnFocus) {
        toggle.focus();
      }
    }

    toggle.addEventListener("click", function () {
      setOpen(panel.hidden);
    });

    document.addEventListener("click", function (e) {
      if (!panel.hidden && !menu.contains(e.target)) setOpen(false);
    });

    menu.addEventListener("keydown", function (e) {
      if (e.key === "Escape" && !panel.hidden) {
        e.preventDefault();
        setOpen(false, true);
      }
    });
  }

  /** "Start with a ready-made design?" popup on Add New. */
  function wireWelcome(wrap) {
    var dialog = wrap.querySelector(".pdfp-welcome__dialog");
    var dismiss = wrap.querySelector(".pdfp-welcome__dismiss");
    var lastFocus = null;

    function focusables() {
      return Array.prototype.filter.call(
        dialog.querySelectorAll("button, a[href], input:not([hidden])"),
        function (el) { return !el.disabled && el.offsetParent !== null; }
      );
    }

    function open() {
      lastFocus = document.activeElement;
      wrap.hidden = false;
      document.body.classList.add("pdfp-welcome-open");
      requestAnimationFrame(function () {
        wrap.classList.add("is-open");
        var first = dialog.querySelector(".pdfp-transfer__import");
        if (first) first.focus();
      });
    }

    function close() {
      if (dismiss && dismiss.checked && cfg.hideWelcomeNonce) {
        var body = new FormData();
        body.append("action", "pdfp_hide_import_welcome");
        body.append("nonce", cfg.hideWelcomeNonce);
        fetch(window.ajaxurl || cfg.ajaxUrl, { method: "POST", credentials: "same-origin", body: body }).catch(function () {});
      }
      wrap.classList.remove("is-open");
      wrap.hidden = true;
      document.body.classList.remove("pdfp-welcome-open");
      var next = document.getElementById("title") || lastFocus;
      if (next && typeof next.focus === "function") next.focus();
    }

    Array.prototype.forEach.call(wrap.querySelectorAll("[data-pdfp-welcome-close]"), function (el) {
      el.addEventListener("click", close);
    });

    wrap.addEventListener("keydown", function (e) {
      if (e.key === "Escape") {
        e.preventDefault();
        close();
        return;
      }
      if (e.key !== "Tab") return;
      var els = focusables();
      if (!els.length) return;
      var first = els[0], last = els[els.length - 1];
      if (e.shiftKey && document.activeElement === first) {
        e.preventDefault();
        last.focus();
      } else if (!e.shiftKey && document.activeElement === last) {
        e.preventDefault();
        first.focus();
      }
    });

    open();
  }

  function init() {
    Array.prototype.forEach.call(document.querySelectorAll(".pdfp-transfer"), wirePanel);
    Array.prototype.forEach.call(document.querySelectorAll(".pdfp-transfer-menu"), wireMenu);
    var welcome = document.getElementById("pdfp-welcome");
    if (welcome) wireWelcome(welcome);
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();

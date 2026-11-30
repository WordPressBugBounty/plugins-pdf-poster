(function () {
  "use strict";

  var cfg = window.pdfpSource || {};
  var t = cfg.i18n || {};

  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  }

  var ICONS = {
    doc: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/>',
    upload: '<path d="M17 8l-5-5-5 5"/><path d="M12 3v12"/><path d="M5 21h14"/>',
    out: '<path d="M7 17L17 7"/><path d="M8 7h9v9"/>',
    link: '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>'
  };
  function icon(name, size, width) {
    return '<svg width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' +
      (width || 2) + '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + ICONS[name] + "</svg>";
  }

  /** A link the viewer can show: a .pdf file, a Google Drive / Dropbox file, or a Drive file in the Media Library (ccpigd). */
  function isPdfLink(url) {
    var a = document.createElement("a");
    a.href = url;
    var host = (a.hostname || "").toLowerCase();
    if (/(^|\.)(drive|docs)\.google\.com$|(^|\.)dropbox(usercontent)?\.com$/.test(host)) return true;
    var path = a.pathname || "", query = a.search || "";
    try { path = decodeURIComponent(path); query = decodeURIComponent(query); } catch (e) { }
    return /\.pdf$/i.test(path) || /\.pdf\b/i.test(query) || /\/ccpigd\/(attachment|preview)\//i.test(path);
  }

  /** Where a PDF link came from, in words, plus a readable file name. */
  function describe(url) {
    var name = "", from = t.fromLink;
    var a = document.createElement("a");
    a.href = url;
    var host = (a.hostname || "").toLowerCase();
    var last = (a.pathname || "").split("/").filter(Boolean).pop() || "";
    try { last = decodeURIComponent(last); } catch (e) { }

    if (/(^|\.)drive\.google\.com$|(^|\.)docs\.google\.com$/.test(host)) {
      from = t.fromDrive;
      name = t.driveFile;
    } else if (/(^|\.)dropbox(usercontent)?\.com$/.test(host)) {
      from = t.fromDropbox;
      name = last;
    } else {
      if (host === window.location.hostname && /\/wp-content\/uploads\//.test(a.pathname)) from = t.fromLibrary;
      name = last;
    }
    return { name: name || url, from: from };
  }

  function init() {
    var input = document.getElementById("picker_field");
    if (!input) return;
    var field = input.closest(".csf-field-upload");
    var fieldset = input.closest(".csf-fieldset");
    if (!field || !fieldset) return;

    var uploadBtn = field.querySelector(".csf--button");
    var initial = input.value;
    var panel = document.createElement("div");
    panel.className = "pdfp-src";
    fieldset.appendChild(panel);
    field.classList.add("pdfp-src-on");

    function trigger() {
      if (window.jQuery) window.jQuery(input).trigger("change");
      else input.dispatchEvent(new Event("change", { bubbles: true }));
    }

    function cloudButton(kind) {
      var box = document.getElementById("picker_container");
      if (!box) return null;
      return kind === "drive"
        ? box.querySelector("#drive_button, [id*='drive'], .drive-picker-button")
        : box.querySelector(".dropbox-dropin-btn, [class*='dropbox']");
    }

    function coverSrc() {
      if (input.value !== initial) return "";
      var img = document.querySelector("#pdfp_cover_box img");
      return img && img.getAttribute("src") ? img.getAttribute("src") : "";
    }

    var lastRendered = null;
    function render() {
      var url = (input.value || "").trim();
      var key = url + "|" + coverSrc();
      if (key === lastRendered) return;
      lastRendered = key;

      if (!url) {
        panel.innerHTML =
          '<button type="button" class="pdfp-src__drop" data-act="pick">' +
            '<span class="pdfp-src__badge">' + icon("doc", 20) + "</span>" +
            '<span class="pdfp-src__copy"><strong>' + esc(t.chooseTitle) + "</strong><span>" + esc(t.chooseSub) + "</span></span>" +
            '<span class="pdfp-src__cta">' + icon("upload", 15, 2.2) + esc(t.pickBtn) + "</span>" +
          "</button>" +
          '<div class="pdfp-src__link">' +
            '<span class="pdfp-src__link-icon" aria-hidden="true">' + icon("link", 15, 2) + "</span>" +
            '<label class="screen-reader-text" for="pdfp-src-url">' + esc(t.linkLabel) + "</label>" +
            '<input type="url" id="pdfp-src-url" class="pdfp-src__url" placeholder="' + esc(t.linkPlaceholder) + '" autocomplete="off">' +
            '<button type="button" class="pdfp-src__use" data-act="link">' + esc(t.useLink) + "</button>" +
          "</div>" +
          '<p class="pdfp-src__msg" role="status" aria-live="polite"></p>' +
          (document.getElementById("picker_container")
            ? '<p class="pdfp-src__also">' + esc(t.alsoFrom) + " " +
                '<button type="button" class="pdfp-src__cloud" data-act="drive">Google Drive</button>' +
                '<span aria-hidden="true">·</span>' +
                '<button type="button" class="pdfp-src__cloud" data-act="dropbox">Dropbox</button>' +
              "</p>"
            : "");
        return;
      }

      var d = describe(url);
      var cover = coverSrc();
      panel.innerHTML =
        '<div class="pdfp-src__file">' +
          (cover
            ? '<img class="pdfp-src__thumb" src="' + esc(cover) + '" alt="">'
            : '<span class="pdfp-src__thumb pdfp-src__thumb--doc" aria-hidden="true">' + icon("doc", 20) + "</span>") +
          '<div class="pdfp-src__info">' +
            '<span class="pdfp-src__name" title="' + esc(url) + '">' + esc(d.name) + "</span>" +
            '<span class="pdfp-src__meta">' + esc(d.from) +
              '<span aria-hidden="true">·</span>' +
              '<a class="pdfp-src__open" href="' + esc(url) + '" target="_blank" rel="noopener noreferrer">' + esc(t.openPdf) + icon("out", 12, 2.2) +
                '<span class="screen-reader-text">' + esc(t.newTab) + "</span></a>" +
            "</span>" +
          "</div>" +
          '<div class="pdfp-src__acts">' +
            '<button type="button" class="pdfp-src__btn" data-act="pick">' + esc(t.replace) + "</button>" +
            '<button type="button" class="pdfp-src__remove" data-act="remove">' + esc(t.remove) + "</button>" +
          "</div>" +
        "</div>" +
        '<p class="pdfp-src__msg" role="status" aria-live="polite"></p>';
    }

    function say(text) {
      var m = panel.querySelector(".pdfp-src__msg");
      if (m) m.textContent = text || "";
    }

    function useLink() {
      var box = panel.querySelector(".pdfp-src__url");
      var v = box ? box.value.trim() : "";
      if (!/^https?:\/\/\S+$/i.test(v)) {
        say(t.badLink);
        if (box) box.focus();
        return;
      }
      if (!isPdfLink(v)) {
        say(t.notPdfLink);
        if (box) box.focus();
        return;
      }
      input.value = v;
      trigger();
      render();
      var main = panel.querySelector(".pdfp-src__open");
      if (main) main.focus();
    }

    /** The Media Library, PDFs only: other files can't be uploaded or chosen here. */
    var frame = null;
    function pickPdf() {
      if (!window.wp || !window.wp.media) {
        if (uploadBtn) uploadBtn.click();
        return;
      }
      if (!frame) {
        frame = window.wp.media({
          title: t.chooseTitle,
          button: { text: t.pickBtn },
          library: { type: "application/pdf" },
          multiple: false
        });
        frame.on("uploader:ready", function () {
          try {
            var up = frame.uploader && frame.uploader.uploader && frame.uploader.uploader.uploader;
            if (up) {
              var filters = up.getOption("filters") || {};
              filters.mime_types = [{ title: "PDF", extensions: "pdf" }];
              up.setOption("filters", filters);
            }
          } catch (err) { }
        });
        frame.on("select", function () {
          var picked = frame.state().get("selection").first();
          var a = picked ? picked.toJSON() : {};
          if (a.subtype !== "pdf" && a.mime !== "application/pdf") {
            say(t.notPdf);
            return;
          }
          input.value = a.url;
          trigger();
          render();
          var main = panel.querySelector(".pdfp-src__open");
          if (main) main.focus();
        });
      }
      frame.open();
    }

    panel.addEventListener("click", function (e) {
      var b = e.target.closest("[data-act]");
      if (!b) return;
      var act = b.getAttribute("data-act");
      if (act === "pick") {
        e.preventDefault();
        pickPdf();
      } else if (act === "link") {
        e.preventDefault();
        useLink();
      } else if (act === "remove") {
        e.preventDefault();
        input.value = "";
        trigger();
        render();
        var p = panel.querySelector(".pdfp-src__drop");
        if (p) p.focus();
      } else if (act === "drive" || act === "dropbox") {
        e.preventDefault();
        var real = cloudButton(act);
        if (real) real.click();
        else if (cfg.cloudUrl) window.open(cfg.cloudUrl, "_blank", "noopener");
      }
    });

    panel.addEventListener("keydown", function (e) {
      if (e.key === "Enter" && e.target.classList.contains("pdfp-src__url")) {
        e.preventDefault();
        useLink();
      }
    });

    /** Label the cloud chips once the pickers have (or have not) loaded. */
    function markCloud() {
      Array.prototype.forEach.call(panel.querySelectorAll(".pdfp-src__cloud"), function (b) {
        var ready = !!cloudButton(b.getAttribute("data-act"));
        b.classList.toggle("is-setup", !ready);
        b.title = ready ? "" : t.setupHint;
      });
    }

    input.addEventListener("change", render);
    if (window.jQuery) window.jQuery(input).on("change", render);
    var cover = document.getElementById("pdfp_cover_box");
    if (cover && window.MutationObserver) new MutationObserver(render).observe(cover, { childList: true, subtree: true, attributes: true, attributeFilter: ["src"] });
    setInterval(function () { render(); markCloud(); }, 500);
    render();
    markCloud();
  }

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init);
  else init();
})();

(function () {
  "use strict";

  var cfg = window.pdfpTemplates || {};
  var t = cfg.i18n || {};

  function esc(s) {
    return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  }
  function fmt(str, n) { return String(str || "").replace("%d", n); }

  var wrap, dialog, body, view, status, q, cats, freeOnly, lastFocus, pv, pvFocus;
  var HOME = "@home";
  var state = {
    loaded: false, loading: false,
    templates: [], types: [], categories: [],
    cat: "@home", free: false, query: "",
    type: "", style: "", from: "grid", device: "desktop",
  };

  function post(action, data) {
    var fd = new FormData();
    fd.append("action", action);
    fd.append("nonce", cfg.nonce || "");
    Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
    return fetch(window.ajaxurl || cfg.ajaxUrl, { method: "POST", credentials: "same-origin", body: fd })
      .then(function (r) { return r.json().catch(function () { return { success: false }; }); });
  }

  function say(text) { status.textContent = text || ""; }

  function group(templates) {
    var byType = {}, order = [];
    templates.forEach(function (tpl) {
      if (!byType[tpl.type]) {
        byType[tpl.type] = { type: tpl.type, name: tpl.typeName, category: tpl.category, thumb: tpl.thumb, items: [] };
        order.push(tpl.type);
      }
      byType[tpl.type].items.push(tpl);
    });
    return order.map(function (k) { return byType[k]; });
  }

  function byId(id) { return state.templates.filter(function (x) { return x.id === id; })[0]; }
  function typeOf(key) { return state.types.filter(function (x) { return x.type === key; })[0]; }

  function failView(message) {
    view.innerHTML = '<div class="pdfp-tpl__empty"><p>' + esc(message || t.loadFailed) + '</p><button type="button" class="pdfp-tpl__btn" data-act="retry">' + esc(t.retry) + "</button></div>";
  }

  var preloaded = false;
  function preloadThumbs() {
    if (preloaded) return;
    preloaded = true;
    var seen = {};
    state.templates.forEach(function (tpl) {
      if (!tpl.thumb || seen[tpl.thumb]) return;
      seen[tpl.thumb] = true;
      var img = new Image();
      img.decoding = "async";
      img.src = tpl.thumb;
    });
  }

  /** `quiet`: fetched ahead while the page is idle, before the popup is opened. */
  function load(quiet) {
    if (state.loading) {
      if (!quiet && !wrap.hidden) say(t.loading);
      return;
    }
    state.loading = true;
    if (!quiet) {
      view.innerHTML = "";
      say(t.loading);
    }
    post("pdfp_templates_list").then(function (r) {
      state.loading = false;
      say("");
      if (!r || !r.success || !r.data || !r.data.templates) { failView(r && r.data && r.data.message); return; }
      state.loaded = true;
      state.templates = r.data.templates;
      state.types = group(r.data.templates);
      state.categories = r.data.categories || [];
      preloadThumbs();
      renderCats();
      render();
    }).catch(function () {
      state.loading = false;
      say("");
      failView();
    });
  }

  /** Category list on the left, each with how many templates it holds (Free only counts). */
  function renderCats() {
    var counts = { "": 0 };
    state.templates.forEach(function (tpl) {
      if (state.free && tpl.plan !== "free") return;
      counts[""]++;
      counts[tpl.category] = (counts[tpl.category] || 0) + 1;
    });
    var home = '<button type="button" class="pdfp-tpl__cat pdfp-tpl__cat--home' + (state.cat === HOME ? " is-on" : "") + '" data-cat="' + HOME + '" aria-pressed="' + (state.cat === HOME) + '">' +
      '<span class="pdfp-tpl__catname"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/></svg>' + esc(t.forYou) + "</span></button>";
    cats.innerHTML = home + state.categories.map(function (c) {
      return '<button type="button" class="pdfp-tpl__cat' + (state.cat === c ? " is-on" : "") + '" data-cat="' + esc(c) + '" aria-pressed="' + (state.cat === c) + '">' +
        '<span class="pdfp-tpl__catname">' + esc(c) + '</span><span class="pdfp-tpl__catn">' + (counts[c] || 0) + "</span></button>";
    }).join("");
  }

  function matchesFilters(tpl) {
    if (state.cat && state.cat !== HOME && tpl.category !== state.cat) return false;
    if (state.free && tpl.plan !== "free") return false;
    return true;
  }

  function matchesQuery(tpl, words) {
    var hay = (tpl.title + " " + tpl.typeName + " " + tpl.styleName + " " + tpl.group + " " + tpl.desc + " " + tpl.category + " " + tpl.terms).toLowerCase();
    return words.every(function (w) { return hay.indexOf(w) !== -1; });
  }

  function planBadge(tpl) {
    return tpl.plan === "pro"
      ? '<span class="pdfp-tpl__plan pdfp-tpl__plan--pro">' + esc(t.pro) + "</span>"
      : '<span class="pdfp-tpl__plan">' + esc(t.free) + "</span>";
  }

  function actionFor(tpl, label) {
    return tpl.plan === "pro" && !cfg.isPremium
      ? '<a class="pdfp-tpl__btn pdfp-tpl__btn--pro" href="' + esc(cfg.pricingUrl) + '" target="_blank" rel="noopener noreferrer">' + esc(t.unlock) + "</a>"
      : '<button type="button" class="pdfp-tpl__btn pdfp-tpl__btn--primary" data-act="import" data-id="' + esc(tpl.id) + '">' + esc(label || t.import) + "</button>";
  }

  function previewSrc(id, fit) {
    return cfg.previewUrl + (cfg.previewUrl.indexOf("?") === -1 ? "?" : "&") + "id=" + encodeURIComponent(id) + (fit ? "&fit=" + fit : "");
  }

  var PAD = 48;
  var EXTRA_KEY = "pdfpTplExtra";
  var extra = (function () {
    try { return JSON.parse(window.localStorage.getItem(EXTRA_KEY) || "{}") || {}; } catch (e) { return {}; }
  })();
  function saveExtra() {
    try { window.localStorage.setItem(EXTRA_KEY, JSON.stringify(extra)); } catch (e) { }
  }

  var warmed = {}, warmTimer = null, warming = false, warmNext = "";
  function warm(id) {
    if (!id || warmed[id]) return;
    if (warming) { warmNext = id; return; }
    warming = true;
    warmed[id] = true;
    post("pdfp_templates_warm", { id: id }).catch(function () { warmed[id] = false; }).then(function () {
      warming = false;
      var next = warmNext;
      warmNext = "";
      if (next) warm(next);
    });
  }
  function warmLater(id) {
    clearTimeout(warmTimer);
    warmTimer = setTimeout(function () { warm(id); }, 200);
  }
  /** A card stands for its type: warm the style its preview opens on. */
  function firstStyleOf(typeKey) {
    var ty = typeOf(typeKey);
    if (!ty) return "";
    var items = ty.items.filter(matchesFilters);
    if (!items.length) items = ty.items;
    return (items.filter(function (x) { return x.plan === "free" || cfg.isPremium; })[0] || items[0]).id;
  }

  /** Load the selected style at the frame's height, less the room its buttons took last time. */
  function loadPreview() {
    var tpl = byId(state.style);
    var frame = pv.querySelector(".pdfp-tpl__frame");
    if (!tpl || !frame) return;
    var iframe = frame.querySelector("iframe");
    var room = Math.floor(iframe.clientHeight - PAD);
    var known = extra[tpl.id + "|" + state.device];
    var fit = Math.max(200, room - (known != null ? known : (extra["|" + state.device] || 0)));
    frame.classList.add("is-loading");
    iframe.title = String(t.previewOf || "%s").replace("%s", tpl.title);
    iframe.setAttribute("data-room", room);
    iframe.setAttribute("data-fit", fit);
    iframe.src = previewSrc(tpl.id, fit);
  }

  /** Handle postMessage reports from the preview page. */
  function onPreviewLoad(frame, iframe) {
    setTimeout(function () { frame.classList.remove("is-loading"); }, 200);
  }

  function onPreviewMessage(e) {
    var data = e.data;
    if (!data || typeof data !== "object" || !data.pdfpTpl || !state.type) return;
    var iframe = pv.querySelector(".pdfp-tpl__frame iframe");
    if (!iframe || e.source !== iframe.contentWindow) return;

    if (data.pdfpTpl === "escape") { closeStudio(); return; }
    if (data.pdfpTpl !== "fit") return;

    var over = Math.round(Number(data.over) || 0);
    var fit = parseInt(iframe.getAttribute("data-fit"), 10) || 0;
    var room = parseInt(iframe.getAttribute("data-room"), 10) || fit;
    var learned = Math.max(0, Math.min(400, room - fit + over));
    extra[state.style + "|" + state.device] = learned;
    if (over >= 0) extra["|" + state.device] = learned;
    saveExtra();
  }

  function renderGrid() {
    var types = state.types.map(function (ty) {
      return { ty: ty, n: ty.items.filter(matchesFilters).length };
    }).filter(function (x) { return x.n > 0; });
    say("");
    view.innerHTML = types.length
      ? '<div class="pdfp-tpl__grid">' + types.map(function (x) {
          return '<button type="button" class="pdfp-tpl__card" data-act="type" data-type="' + esc(x.ty.type) + '">' +
            '<span class="pdfp-tpl__shot">' + (x.ty.thumb ? '<img src="' + esc(x.ty.thumb) + '" alt="" loading="lazy" onload="this.classList.add(\'is-in\')" onerror="this.parentNode.classList.add(\'is-noimg\')">' : "") +
              '<span class="pdfp-tpl__hover" aria-hidden="true">' + esc(t.preview) + "</span></span>" +
            '<span class="pdfp-tpl__cardname">' + esc(x.ty.name) + "</span>" +
            '<span class="pdfp-tpl__cardmeta">' + esc(x.ty.category) + " · " + esc(fmt(t.styles, x.n)) + "</span>" +
          "</button>";
        }).join("") + "</div>"
      : '<div class="pdfp-tpl__empty"><p>' + esc(t.noResults) + "</p></div>";
  }

  var BEST_PICKS = [
    "brochures/flipbook",
    "menus/slider",
    "magazines/scroll",
    "reports/reader",
    "presentations/slider",
    "manuals/thumbs",
    "ebooks/reader-mode",
    "catalogues/cover-first",
    "portfolios/popup-cover",
    "schedules/dark",
  ];

  function tplCard(tpl) {
    return '<button type="button" class="pdfp-tpl__card pdfp-tpl__card--tpl" data-act="open" data-id="' + esc(tpl.id) + '">' +
      '<span class="pdfp-tpl__shot">' + (tpl.thumb ? '<img src="' + esc(tpl.thumb) + '" alt="" loading="lazy" onload="this.classList.add(\'is-in\')" onerror="this.parentNode.classList.add(\'is-noimg\')">' : "") +
        '<span class="pdfp-tpl__hitbadge">' + planBadge(tpl) + "</span>" +
        '<span class="pdfp-tpl__stylechip">' + styleIcon(tpl) + esc(tpl.styleName) + "</span>" +
        '<span class="pdfp-tpl__hover" aria-hidden="true">' + esc(t.preview) + "</span></span>" +
      '<span class="pdfp-tpl__cardname">' + esc(tpl.styleName) + "</span>" +
      '<span class="pdfp-tpl__cardmeta">' + esc(tpl.typeName) + "</span>" +
    "</button>";
  }

  function renderHome() {
    say("");
    var scratch = '<a class="pdfp-tpl__card pdfp-tpl__scratch" href="' + esc(cfg.newUrl) + '">' +
      '<span class="pdfp-tpl__shot pdfp-tpl__scratchshot"><span class="pdfp-tpl__plus" aria-hidden="true"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg></span></span>' +
      '<span class="pdfp-tpl__cardname">' + esc(t.scratchTitle) + "</span>" +
      '<span class="pdfp-tpl__cardmeta">' + esc(t.scratchSub) + "</span></a>";
    var picks = BEST_PICKS.map(byId).filter(function (tpl) { return tpl && matchesFilters(tpl); });
    view.innerHTML =
      '<div class="pdfp-tpl__home">' +
        '<div class="pdfp-tpl__homehead"><h3 class="pdfp-tpl__rowtitle">' + esc(t.bestPicks) + '</h3><p class="pdfp-tpl__homesub">' + esc(t.bestPicksSub) + "</p></div>" +
        '<div class="pdfp-tpl__grid">' + scratch + picks.map(tplCard).join("") + "</div>" +
      "</div>";
  }

  function renderSearch(words) {
    var hits = state.templates.filter(function (tpl) { return matchesFilters(tpl) && matchesQuery(tpl, words); });
    say(hits.length ? fmt(t.results, hits.length) : "");
    view.innerHTML = hits.length
      ? '<div class="pdfp-tpl__grid pdfp-tpl__hits">' + hits.map(function (tpl) {
          return '<div class="pdfp-tpl__hit">' +
            '<button type="button" class="pdfp-tpl__hitopen" data-act="open" data-id="' + esc(tpl.id) + '" aria-label="' + esc(t.preview + ": " + tpl.title) + '">' +
              '<span class="pdfp-tpl__shot">' + (tpl.thumb ? '<img src="' + esc(tpl.thumb) + '" alt="" loading="lazy" onload="this.classList.add(\'is-in\')" onerror="this.parentNode.classList.add(\'is-noimg\')">' : "") +
                '<span class="pdfp-tpl__hitbadge">' + planBadge(tpl) + "</span>" +
                '<span class="pdfp-tpl__hover" aria-hidden="true">' + esc(t.preview) + "</span></span>" +
              '<span class="pdfp-tpl__hithead">' + styleIcon(tpl) +
                '<span class="pdfp-tpl__hitname"><span class="pdfp-tpl__hitstyle">' + esc(tpl.styleName) + "</span>" +
                '<span class="pdfp-tpl__hittype">' + esc(tpl.typeName) + "</span></span>" +
              "</span>" +
              '<span class="pdfp-tpl__hitdesc">' + esc(tpl.desc) + "</span>" +
            "</button>" +
            '<div class="pdfp-tpl__hitacts">' +
              '<button type="button" class="pdfp-tpl__link" data-act="open" data-id="' + esc(tpl.id) + '">' + esc(t.preview) + ' <span aria-hidden="true">→</span></button>' +
              actionFor(tpl) +
            "</div>" +
            '<span class="pdfp-tpl__msg" role="status"></span>' +
          "</div>";
        }).join("") + "</div>"
      : '<div class="pdfp-tpl__empty"><p>' + esc(t.noResults) + "</p></div>";
  }

  var DEVICES = ["desktop", "tablet", "mobile"];
  var ICONS = {
    desktop: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="4" width="20" height="13" rx="1"/><path d="M8 21h8M12 17v4"/></svg>',
    tablet: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="4" y="2" width="16" height="20" rx="2"/><path d="M11 18h2"/></svg>',
    mobile: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/></svg>',
  };

  var P = {
    book: '<path d="M2 5c3-1.5 6-1.5 10 1 4-2.5 7-2.5 10-1v14c-3-1.5-6-1.5-10 1-4-2.5-7-2.5-10-1z"/><path d="M12 6v14"/>',
    slides: '<rect x="5" y="5" width="14" height="14" rx="1"/><path d="M2 9v6M22 9v6"/>',
    scroll: '<rect x="6" y="2" width="12" height="20" rx="1"/><path d="M9 7h6M9 11h6M9 15h4"/>',
    moon: '<path d="M20 14.5A8 8 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5z"/>',
    doc: '<path d="M14 2H6a1 1 0 0 0-1 1v18a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V7z"/><path d="M14 2v5h5M9 13h6M9 17h6"/>',
    thumbs: '<rect x="3" y="3" width="6" height="6"/><rect x="3" y="11" width="6" height="6"/><rect x="11" y="3" width="10" height="18"/>',
    read: '<path d="M4 6h16M4 10h16M4 14h10M4 18h12"/>',
    pages: '<rect x="3" y="4" width="8" height="16" rx="1"/><rect x="13" y="4" width="8" height="16" rx="1"/>',
    cover: '<rect x="5" y="3" width="14" height="18" rx="1"/><path d="m10 9 5 3-5 3z"/>',
    popup: '<rect x="3" y="3" width="18" height="18" rx="1"/><rect x="7" y="7" width="10" height="10"/>',
    button: '<rect x="3" y="8" width="18" height="8" rx="2"/><path d="M8 12h8"/>',
    lightbox: '<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>',
    page: '<path d="M14 2H6a1 1 0 0 0-1 1v18a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V7z"/><path d="M9 14l2 2 4-4"/>',
    download: '<path d="M12 3v12M7 10l5 5 5-5M4 20h16"/>',
    share: '<circle cx="18" cy="5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="19" r="2.5"/><path d="m8.2 10.8 7.6-4.4M8.2 13.2l7.6 4.4"/>',
    shield: '<path d="M12 2 4 5v6c0 5 3.5 9 8 11 4.5-2 8-6 8-11V5z"/>',
    lock: '<rect x="4" y="10" width="16" height="11" rx="1"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
    eye: '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
    corner: '<rect x="3" y="3" width="18" height="18" rx="1"/><rect x="14" y="14" width="4" height="4"/>',
    user: '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4.5-6 8-6s7 2 8 6"/>',
    image: '<rect x="3" y="4" width="18" height="16" rx="1"/><circle cx="9" cy="10" r="2"/><path d="m21 17-5-5-9 8"/>',
    imagetext: '<rect x="3" y="4" width="18" height="16" rx="1"/><circle cx="8" cy="9" r="1.5"/><path d="M12 9h5M7 15h10"/>',
    stamp: '<path d="M9 13V9a3 3 0 1 1 6 0v4M5 13h14v4H5zM5 21h14"/>',
    text: '<path d="M5 6V4h14v2M12 4v16M9 20h6"/>',
  };
  var STYLE_ICON = {
    flipbook: "book", slider: "slides", scroll: "scroll", dark: "moon", adobe: "doc", "adobe-inline": "doc",
    "adobe-sized": "pages", thumbs: "thumbs", reader: "doc", "reader-mode": "read",
    "cover-first": "cover", "popup-cover": "popup", "popup-button": "button", "adobe-lightbox": "lightbox", "start-page": "page",
    download: "download", share: "share", protect: "shield", secure: "lock", "view-only": "eye",
    "wm-corner": "corner", "wm-dynamic": "user", "wm-logo": "image", "wm-logo-text": "imagetext", "wm-stamp": "stamp", "wm-text": "text",
  };
  function styleIcon(tpl) {
    var d = P[STYLE_ICON[tpl.style]] || P.doc;
    return '<span class="pdfp-tpl__styleicon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">' + d + "</svg></span>";
  }

  /** The preview popup: its own full-screen layer above the template grid. */
  function renderStudio(ty, items) {
    pv.innerHTML =
      '<div class="pdfp-tpv__bar">' +
        '<button type="button" class="pdfp-tpv__back" data-act="back"><span aria-hidden="true">←</span> <span class="pdfp-tpv__backtext">' + esc(state.from === "search" ? t.backToResults : state.from === "home" ? t.backPlain : t.back) + "</span></button>" +
        '<div class="pdfp-tpv__name"><span class="pdfp-tpv__type">' + esc(ty.name) + '</span><span class="pdfp-tpv__style"></span></div>' +
        '<div class="pdfp-tpv__devices" role="group" aria-label="' + esc(t.screenSize) + '">' +
          DEVICES.map(function (d) {
            return '<button type="button" class="pdfp-tpv__dev" data-act="device" data-device="' + d + '" aria-pressed="false" title="' + esc(t[d]) + '">' + ICONS[d] + '<span class="pdfp-tpv__devname">' + esc(t[d]) + "</span></button>";
          }).join("") +
        "</div>" +
        '<div class="pdfp-tpv__act pdfp-tpl__stageact"></div>' +
        '<button type="button" class="pdfp-tpv__close" data-act="back" aria-label="' + esc(t.closePreview) + '"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg></button>' +
      "</div>" +
      '<div class="pdfp-tpv__main">' +
        '<aside class="pdfp-tpv__side">' +
          '<p class="pdfp-tpv__label">' + esc(fmt(t.styles, items.length)) + "</p>" +
          '<div class="pdfp-tpl__styles" role="listbox" aria-label="' + esc(t.stylesLabel) + '">' +
            items.map(function (tpl) {
              return '<button type="button" class="pdfp-tpl__style" role="option" aria-selected="false" data-act="style" data-id="' + esc(tpl.id) + '">' +
                '<span class="pdfp-tpl__stylename">' + esc(tpl.styleName) + "</span>" + planBadge(tpl) +
              "</button>";
            }).join("") +
          "</div>" +
          '<div class="pdfp-tpv__about"><p class="pdfp-tpl__stagedesc"></p><p class="pdfp-tpl__pvnote">' + esc(t.previewNote) + "</p></div>" +
        "</aside>" +
        '<div class="pdfp-tpv__canvas">' +
          '<span class="pdfp-tpl__msg pdfp-tpl__stagemsg" role="status"></span>' +
          '<div class="pdfp-tpv__device pdfp-tpl__frame is-loading"><iframe title="" allow="fullscreen" allowfullscreen></iframe><span class="pdfp-tpl__spin" aria-hidden="true"></span></div>' +
        "</div>" +
      "</div>";

    var frame = pv.querySelector(".pdfp-tpl__frame");
    var iframe = frame.querySelector("iframe");
    iframe.addEventListener("load", function () {
      if (iframe.getAttribute("src")) onPreviewLoad(frame, iframe);
    });
    setDevice(state.device, true);
  }

  function setDevice(d, quiet) {
    if (DEVICES.indexOf(d) === -1) d = "desktop";
    var changed = state.device !== d;
    state.device = d;
    var dev = pv.querySelector(".pdfp-tpv__device");
    if (dev) dev.setAttribute("data-device", d);
    Array.prototype.forEach.call(pv.querySelectorAll(".pdfp-tpv__dev"), function (b) {
      b.setAttribute("aria-pressed", b.getAttribute("data-device") === d ? "true" : "false");
    });
    if (changed && !quiet) loadPreview();
  }

  function selectStyle(id, focus) {
    var tpl = byId(id);
    if (!tpl) return;
    state.style = id;
    Array.prototype.forEach.call(pv.querySelectorAll(".pdfp-tpl__style"), function (b) {
      var on = b.getAttribute("data-id") === id;
      b.classList.toggle("is-on", on);
      b.setAttribute("aria-selected", on ? "true" : "false");
      b.tabIndex = on ? 0 : -1;
      if (on && focus) b.focus();
      if (on) b.scrollIntoView({ block: "nearest", inline: "nearest" });
    });
    pv.querySelector(".pdfp-tpv__style").innerHTML = esc(tpl.styleName) + " " + planBadge(tpl);
    var descEl = pv.querySelector(".pdfp-tpl__stagedesc");
    descEl.textContent = tpl.desc;
    if (tpl.plan === "pro" && !cfg.isPremium) {
      var proNote = document.createElement("span");
      proNote.className = "pdfp-tpl__adobenote pdfp-tpl__pronote";
      proNote.innerHTML = esc(t.proNote) +
        ' <span class="pdfp-tpl__notelinks"><a href="' + esc(tpl.demo || cfg.demoUrl) + '" target="_blank" rel="noopener noreferrer">' + esc(t.proDemo) + "</a>" +
        ' <a href="' + esc(cfg.pricingUrl) + '" target="_blank" rel="noopener">' + esc(t.proPricing) + "</a></span>";
      descEl.appendChild(proNote);
    } else if (tpl.adobe && !cfg.adobeReady) {
      var note = document.createElement("span");
      note.className = "pdfp-tpl__adobenote";
      note.innerHTML = esc(t.adobeNote) + ' <a href="' + esc(cfg.adobeSettingsUrl) + '" target="_blank" rel="noopener">' + esc(t.adobeAdd) + "</a>";
      descEl.appendChild(note);
    }
    pv.querySelector(".pdfp-tpl__stageact").innerHTML = actionFor(tpl, t.importThis);
    pv.querySelector(".pdfp-tpl__stagemsg").textContent = "";
    loadPreview();
  }

  /** Open the preview popup on a type, on `id` or the type's first (free first) style. */
  function openStudio(typeKey, id, from, trigger) {
    var ty = typeOf(typeKey);
    if (!ty) return;
    var items = ty.items.filter(matchesFilters);
    if (!items.length) items = ty.items;
    state.type = typeKey;
    state.from = from || "grid";
    pvFocus = trigger || document.activeElement;
    renderStudio(ty, items);
    pv.hidden = false;
    requestAnimationFrame(function () { pv.classList.add("is-open"); });
    var pick = id && items.some(function (x) { return x.id === id; }) ? id
      : (items.filter(function (x) { return x.plan === "free" || cfg.isPremium; })[0] || items[0]).id;
    selectStyle(pick, true);
  }

  /** Close the preview popup; the grid (or results) under it is still there. */
  function closeStudio(quiet) {
    if (!state.type) return;
    state.type = "";
    state.style = "";
    pv.classList.remove("is-open");
    pv.hidden = true;
    pv.innerHTML = "";
    if (quiet) return;
    if (pvFocus && document.body.contains(pvFocus)) pvFocus.focus();
    else if (q) q.focus();
  }

  function render() {
    if (!state.loaded) return;
    var words = state.query.toLowerCase().split(/\s+/).filter(Boolean);
    if (words.length) renderSearch(words);
    else if (state.cat === HOME) renderHome();
    else renderGrid();
    if (body) body.scrollTop = 0;
  }

  function doImport(btn) {
    var id = btn.getAttribute("data-id");
    var holder = btn.closest(".pdfp-tpl__hit") || (state.type ? pv : view);
    var msg = holder.querySelector(".pdfp-tpl__msg");
    var all = wrap.querySelectorAll('[data-act="import"]');
    Array.prototype.forEach.call(all, function (b) { b.disabled = true; });
    var label = btn.textContent;
    btn.textContent = t.importing;
    if (msg) msg.textContent = "";
    var fail = function (text) {
      Array.prototype.forEach.call(all, function (b) { b.disabled = false; });
      btn.textContent = label;
      if (msg) msg.textContent = text || t.importFailed;
    };
    post("pdfp_templates_import", { id: id }).then(function (r) {
      if (r && r.success && r.data && r.data.redirect) {
        if (window.jQuery) window.jQuery(window).off("beforeunload");
        window.onbeforeunload = null;
        window.location.href = r.data.redirect;
        return;
      }
      fail(r && r.data && r.data.message);
    }).catch(function () { fail(); });
  }

  function focusables() {
    return Array.prototype.filter.call((state.type ? pv : dialog).querySelectorAll("button, a[href], input, iframe"), function (el) {
      return !el.disabled && el.offsetParent !== null && el.tabIndex !== -1;
    });
  }

  function open(trigger) {
    lastFocus = trigger || document.activeElement;
    if (state.cat !== HOME || state.query) {
      state.cat = HOME;
      state.query = "";
      q.value = "";
      if (state.loaded) { renderCats(); render(); }
    }
    wrap.hidden = false;
    document.body.classList.add("pdfp-tpl-open");
    requestAnimationFrame(function () { wrap.classList.add("is-open"); q.focus(); });
    if (!state.loaded) load(false);
  }

  function close() {
    wrap.classList.remove("is-open");
    wrap.hidden = true;
    document.body.classList.remove("pdfp-tpl-open");
    closeStudio(true);
    if (lastFocus && typeof lastFocus.focus === "function") lastFocus.focus();
  }

  function init() {
    wrap = document.getElementById("pdfp-templates");
    if (!wrap) return;
    document.body.appendChild(wrap);
    dialog = wrap.querySelector(".pdfp-tpl__dialog");
    pv = document.createElement("div");
    pv.className = "pdfp-tpv";
    pv.hidden = true;
    pv.setAttribute("role", "dialog");
    pv.setAttribute("aria-modal", "true");
    pv.setAttribute("aria-label", t.preview || "Preview");
    wrap.appendChild(pv);
    view = wrap.querySelector(".pdfp-tpl__view");
    body = wrap.querySelector(".pdfp-tpl__body");
    status = wrap.querySelector(".pdfp-tpl__status");
    q = wrap.querySelector(".pdfp-tpl__q");
    cats = wrap.querySelector(".pdfp-tpl__cats");
    freeOnly = wrap.querySelector(".pdfp-tpl__freeonly");
    var freeLabel = wrap.querySelector(".pdfp-tpl__free span");
    if (freeLabel) freeLabel.textContent = t.freeOnly;

    document.addEventListener("click", function (e) {
      if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      var a = e.target.closest ? e.target.closest("a[href]") : null;
      if (!a || wrap.contains(a)) return;
      var href = a.getAttribute("href") || "";
      if (!/post-new\.php\?(?:[^#]*&)?post_type=pdfposter(?:&|#|$)/.test(href) || /pdfp_scratch=1/.test(href)) return;
      if (!cfg.openOnNew) return;
      e.preventDefault();
      open(a);
    }, true);

    document.addEventListener("click", function (e) {
      var trigger = e.target.closest("[data-pdfp-templates]");
      if (!trigger) return;
      e.preventDefault();
      var welcome = document.getElementById("pdfp-welcome");
      if (welcome && !welcome.hidden) {
        var x = welcome.querySelector(".pdfp-welcome__close");
        if (x) x.click();
      }
      open(trigger);
    });

    wrap.addEventListener("click", function (e) {
      if (e.target.closest("[data-pdfp-tpl-close]")) { close(); return; }
      var c = e.target.closest("[data-cat]");
      if (c) { state.cat = c.getAttribute("data-cat"); renderCats(); render(); return; }
      var b = e.target.closest("[data-act]");
      if (!b) return;
      var act = b.getAttribute("data-act");
      if (act === "type") openStudio(b.getAttribute("data-type"), "", "grid", b);
      else if (act === "open") { var tpl = byId(b.getAttribute("data-id")); if (tpl) openStudio(tpl.type, tpl.id, state.query ? "search" : (state.cat === HOME ? "home" : "grid"), b); }
      else if (act === "device") setDevice(b.getAttribute("data-device"));
      else if (act === "style") selectStyle(b.getAttribute("data-id"), false);
      else if (act === "back") closeStudio();
      else if (act === "import") doImport(b);
      else if (act === "retry") load();
    });

    wrap.addEventListener("keydown", function (e) {
      if ((e.key === "ArrowDown" || e.key === "ArrowUp" || e.key === "ArrowLeft" || e.key === "ArrowRight") && e.target.classList && e.target.classList.contains("pdfp-tpl__style")) {
        e.preventDefault();
        var list = Array.prototype.slice.call(pv.querySelectorAll(".pdfp-tpl__style"));
        var cols = list.filter(function (x) { return x.offsetTop === list[0].offsetTop; }).length || 1;
        var step = e.key === "ArrowDown" || e.key === "ArrowUp" ? cols : 1;
        var i = list.indexOf(e.target) + (e.key === "ArrowDown" || e.key === "ArrowRight" ? step : -step);
        if (list[i]) selectStyle(list[i].getAttribute("data-id"), true);
        return;
      }
      if (e.key === "Escape") {
        e.preventDefault();
        if (state.type) closeStudio();
        else close();
        return;
      }
      if (e.key !== "Tab") return;
      var els = focusables();
      if (!els.length) return;
      var first = els[0], last = els[els.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    });

    window.addEventListener("message", onPreviewMessage);

    var idle = window.requestIdleCallback || function (fn) { return setTimeout(fn, 1200); };
    idle(function () { if (!state.loaded) load(true); }, { timeout: 3000 });

    /** Pointer resting on (or focus on) a card, a result or a style: start its PDF copy. */
    var warmFrom = function (e) {
      var el = e.target && e.target.closest ? e.target.closest('[data-act="type"], [data-act="open"], [data-act="style"]') : null;
      if (!el) return;
      warmLater(el.getAttribute("data-act") === "type" ? firstStyleOf(el.getAttribute("data-type")) : el.getAttribute("data-id"));
    };
    wrap.addEventListener("mouseover", warmFrom);
    wrap.addEventListener("focusin", warmFrom);

    var resizeTimer, lastH = 0;
    window.addEventListener("resize", function () {
      clearTimeout(resizeTimer);
      resizeTimer = setTimeout(function () {
        var iframe = state.type && pv.querySelector(".pdfp-tpl__frame iframe");
        if (!iframe || document.fullscreenElement) return;
        if (Math.abs(iframe.clientHeight - lastH) > 40) loadPreview();
        lastH = iframe.clientHeight;
      }, 400);
    });

    document.addEventListener("focusin", function (e) {
      if (wrap.hidden) return;
      var layer = state.type ? pv : dialog;
      if (layer.contains(e.target)) return;
      var els = focusables();
      if (els.length) els[0].focus();
    });

    var timer;
    q.addEventListener("input", function () {
      clearTimeout(timer);
      timer = setTimeout(function () {
        state.query = q.value.trim();
        closeStudio(true);
        render();
      }, 150);
    });
    q.addEventListener("keydown", function (e) { if (e.key === "Enter") e.preventDefault(); });
    var skipNew = wrap.querySelector(".pdfp-tpl__skipnew");
    if (skipNew) {
      skipNew.checked = !cfg.openOnNew;
      skipNew.addEventListener("change", function () {
        cfg.openOnNew = skipNew.checked ? "" : "1";
        post("pdfp_templates_skip_on_new", { skip: skipNew.checked ? "1" : "0" });
      });
    }

    freeOnly.addEventListener("change", function () { state.free = freeOnly.checked; renderCats(); render(); });
  }

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init);
  else init();
})();

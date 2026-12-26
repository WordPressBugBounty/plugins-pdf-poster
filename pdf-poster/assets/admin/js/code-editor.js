/**
 * PDF Poster: the Custom CSS fields, on WordPress core's CodeMirror (wp.codeEditor).
 * Replaces Codestar's code_editor field, which loaded CodeMirror from a CDN.
 */
(function ($) {
  "use strict";

  var settings = window.pdfpCodeEditor || {};

  function init(textarea) {
    if (textarea.getAttribute("data-pdfp-ready") || !window.wp || !wp.codeEditor) {
      return;
    }
    textarea.setAttribute("data-pdfp-ready", "1");

    var codemirror = wp.codeEditor.initialize(textarea, settings).codemirror;

    // Keep the textarea current, so every way the form is read (normal save, live preview,
    // the block editor's meta box save) gets the latest CSS, as with the old field.
    codemirror.on("change", function () {
      codemirror.save();
      $(textarea).trigger("change");
    });

    // Codestar tabs and sections start hidden; CodeMirror draws blank until refreshed once visible.
    if ("IntersectionObserver" in window) {
      new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          if (entry.isIntersecting) {
            codemirror.refresh();
          }
        });
      }).observe(codemirror.getWrapperElement());
    }
  }

  $(function () {
    $("textarea.pdfp-code-editor").each(function () {
      init(this);
    });
  });
})(jQuery);

/* PDF Poster > Quick Embedder: link -> [pdf_embed] shortcode, plus the "Customize one PDF" popup. */
(function ($) {
	'use strict';

	var t = (window.pdfpQuickEmbed && window.pdfpQuickEmbed.i18n) || {};

	$(function () {
		var $root = $('#pdfp-qe-gen');
		if (!$root.length) {
			return;
		}

		/* "Watch tutorial" button beside Save. CSF has no hook inside its header, so it is
		   added here, and only when a video link is set. */
		var video = window.pdfpQuickEmbed && window.pdfpQuickEmbed.videoUrl;
		if (video && /^https:\/\//i.test(video)) {
			$('<a class="button pdfp-qe-video" target="_blank" rel="noopener"></a>')
				.attr({ href: video, title: t.watchHint })
				.append('<span class="pdfp-qe-video-play" aria-hidden="true"></span>')
				.append(document.createTextNode(t.watch))
				.append($('<span class="screen-reader-text"></span>').text(' (' + t.watchHint + ')'))
				.prependTo('.pdfp-qe-options .csf-header .csf-buttons');
		}

		var $url = $('#pdfp-qe-url');
		var $out = $('#pdfp-qe-output');
		var $msg = $('#pdfp-qe-msg');
		var $modal = $('#pdfp-qe-modal');
		var $modalCode = $('#pdfp-qe-modal-code');
		var state = { url: '', attrs: {} };
		var order = [];
		var frame = null;
		var opener = null;

		function say(text, kind) {
			$msg.text(text || '').attr('data-kind', kind || '');
		}

		function clean(value) {
			return String(value).replace(/"/g, '&quot;').replace(/[\[\]]/g, '');
		}

		function build() {
			var parts = ['[pdf_embed url="' + clean(state.url || 'your_file_url') + '"'];
			order.forEach(function (key) {
				if (Object.prototype.hasOwnProperty.call(state.attrs, key)) {
					parts.push(key + '="' + clean(state.attrs[key]) + '"');
				}
			});
			return parts.join(' ') + ']';
		}

		function syncChips() {
			$modal.find('.pdfp-qe-chip').each(function () {
				var $c = $(this);
				var on = state.attrs[$c.data('key')] === String($c.data('value'));
				$c.toggleClass('is-on', on).attr('aria-pressed', on ? 'true' : 'false');
			});
		}

		function render() {
			var code = build();
			$out.val(code);
			$modalCode.text(code);
			$root.toggleClass('has-shortcode', !!state.url || order.length > 0);
			syncChips();
		}

		/* Keep the popup in step when someone edits the shortcode by hand. */
		function parse(text) {
			var m = /\burl="([^"]*)"/.exec(text);
			state.url = m && m[1] !== 'your_file_url' ? m[1] : state.url;
			state.attrs = {};
			order = [];
			var re = /\b([a-z_]+)="([^"]*)"/g;
			var hit;
			while ((hit = re.exec(text))) {
				if (hit[1] !== 'url') {
					state.attrs[hit[1]] = hit[2];
					order.push(hit[1]);
				}
			}
		}

		function generate() {
			var link = $.trim($url.val());

			if (!link) {
				say(t.needLink, 'error');
				$url.trigger('focus');
				return;
			}
			if (!/^https?:\/\/\S+$/i.test(link)) {
				say(t.badLink, 'error');
				$url.trigger('focus');
				return;
			}

			var isPdf = /\.pdf(\?|#|$)/i.test(link);
			state.url = link;
			render();
			say(isPdf ? t.ready : t.notPdf, isPdf ? 'ok' : 'warn');
		}

		/* The link and shortcode boxes are not settings: keep CSF from showing
		   "You have unsaved changes" (it listens for these events on .csf-content). */
		$url.add($out).on('change keypress', function (e) {
			e.stopPropagation();
		});

		$('#pdfp-qe-generate').on('click', generate);

		$url.on('keydown', function (e) {
			if (e.key === 'Enter') {
				e.preventDefault(); // the CSF form would otherwise submit
				generate();
			}
		});

		$('#pdfp-qe-media').on('click', function () {
			if (!window.wp || !wp.media) {
				return;
			}
			if (!frame) {
				frame = wp.media({
					title: t.chooseTitle,
					button: { text: t.chooseButton },
					library: { type: 'application/pdf' },
					multiple: false
				});
				frame.on('select', function () {
					var file = frame.state().get('selection').first().toJSON();
					$url.val(file.url);
					generate();
				});
			}
			frame.open();
		});

		$out.on('input', function () {
			parse($out.val());
			$modalCode.text($out.val());
			syncChips();
		}).on('keydown', function (e) {
			if (e.key === 'Enter') {
				e.preventDefault();
			}
		});

		/* ---- popup ---- */
		function openModal(from) {
			opener = from || null;
			render();
			$modal.prop('hidden', false);
			$('body').addClass('pdfp-qe-modal-open');
			$modal.find('.pdfp-qe-modal-x').trigger('focus');
		}

		function closeModal() {
			$modal.prop('hidden', true);
			$('body').removeClass('pdfp-qe-modal-open');
			if (opener) {
				$(opener).trigger('focus');
			}
		}

		$(document).on('click', '.pdfp-qe-open-modal', function () {
			openModal(this);
		});

		$modal.on('click', '.pdfp-qe-close', closeModal);

		$modal.on('click', function (e) {
			if (e.target === this) {
				closeModal();
			}
		});

		$(document).on('keydown', function (e) {
			if (e.key === 'Escape' && !$modal.prop('hidden')) {
				closeModal();
			}
		});

		$modal.on('click', '.pdfp-qe-chip', function () {
			var $c = $(this);
			var key = $c.data('key');
			var value = String($c.data('value'));

			if (state.attrs[key] === value) {
				delete state.attrs[key];
				order = order.filter(function (k) { return k !== key; });
			} else {
				if (!Object.prototype.hasOwnProperty.call(state.attrs, key)) {
					order.push(key);
				}
				state.attrs[key] = value;
			}
			render();
		});

		/* ---- copy (both the page button and the popup button) ---- */
		function copied($btn) {
			$btn.text(t.copied).addClass('is-copied');
			setTimeout(function () {
				$btn.text(t.copy).removeClass('is-copied');
			}, 1800);
		}

		$(document).on('click', '.pdfp-qe-copy', function () {
			var $btn = $(this);
			var text = $out.val();

			function fallback() {
				var $tmp = $('<textarea readonly class="screen-reader-text"></textarea>').val(text).appendTo($btn.parent());
				$tmp.trigger('select');
				var ok = false;
				try {
					ok = document.execCommand('copy');
				} catch (err) {
					ok = false;
				}
				$tmp.remove();
				if (ok) {
					copied($btn);
				} else {
					say(t.copyFailed, 'warn');
				}
			}

			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(text).then(function () { copied($btn); }, fallback);
			} else {
				fallback();
			}
		});

		render();
	});
})(jQuery);

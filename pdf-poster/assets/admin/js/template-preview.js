/**
 * PDF Poster: template preview frame (?pdfp_template_preview=1).
 * Loaded only on that preview document, enqueued by PDFP_Templates::maybe_render_preview().
 * 1. A cover picture that fails to load is swapped for a clickable stand-in.
 * 2. The document shrinks to fit the popup's frame and tells the popup how much it had to.
 * 3. Escape closes an open lightbox first, then asks the popup to step back.
 */
(function () {
	// Swap a cover picture that fails to load for a stand-in the visitor can still click.
	function standIn(img) {
		if (img.getAttribute('data-pdfp-nocover')) return;
		img.setAttribute('data-pdfp-nocover', '1');
		var box = document.createElement('span');
		box.className = 'pdfp-template-nocover';
		box.innerHTML = '<svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M14 2H6a1 1 0 0 0-1 1v18a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V7z"/><path d="M14 2v5h5M9 13h6M9 17h6"/></svg>';
		box.appendChild(document.createTextNode(img.alt || 'PDF'));
		img.style.display = 'none';
		img.parentNode.insertBefore(box, img);
		box.addEventListener('click', function () { img.click(); });
	}
	function check(img) {
		if (img.getAttribute('data-pdfp-checked')) return;
		img.setAttribute('data-pdfp-checked', '1');
		if (img.complete && !img.naturalWidth && img.getAttribute('src')) standIn(img);
		else img.addEventListener('error', function () { standIn(img); });
	}
	function scan() {
		Array.prototype.forEach.call(document.querySelectorAll('.pdfp-template-preview img'), check);
	}
	scan();
	window.addEventListener('load', scan);
	new MutationObserver(scan).observe(document.body, { childList: true, subtree: true });
})();
(function () {
	// Fit the frame it is shown in, with no scrollbar and no reload: anything taller
	// than the frame (buttons above the viewer, a slow PDF settling) is shrunk to fit.
	var root = document.documentElement;
	var box = document.querySelector('.pdfp-template-preview');
	var parentWin = window.parent !== window ? window.parent : null;
	var settleMs = 1500, loadedAt = 0, timer = null, zoom = 1, naturalOver = 0;

	function over() { return root.scrollHeight - window.innerHeight; }
	// Never reloads: whatever still does not fit is shrunk to fit at once. The
	// popup is told how much that was, so the next preview asks for less height.
	function squeeze() {
		if (!box) return;
		var natural = root.scrollHeight / zoom;
		naturalOver = Math.round(natural - window.innerHeight);
		if (naturalOver <= 0) {
			if (zoom !== 1) { zoom = 1; box.style.zoom = ''; }
			return;
		}
		root.style.overflowY = 'hidden';
		if (naturalOver <= 16) return;
		var next = Math.max(0.5, Math.floor((window.innerHeight / natural) * 1000) / 1000);
		if (Math.abs(next - zoom) > 0.002) { zoom = next; box.style.zoom = zoom; }
	}
	function tell() {
		if (parentWin) parentWin.postMessage({ pdfpTpl: 'fit', over: naturalOver, final: true }, '*');
	}
	window.addEventListener('load', function () {
		loadedAt = Date.now();
		squeeze();
		setTimeout(squeeze, 250);
		setTimeout(function () { squeeze(); tell(); }, settleMs);
	});
	if (window.ResizeObserver && box) {
		new ResizeObserver(function () {
			clearTimeout(timer);
			timer = setTimeout(squeeze, 120);
		}).observe(box);
	}

	// Escape: an open lightbox closes first, then the popup steps back.
	document.addEventListener('keydown', function (e) {
		if (e.key !== 'Escape' || document.fullscreenElement) return;
		var lightbox = document.querySelector('.pdfp_fullscreen_opened');
		if (lightbox) lightbox.classList.remove('pdfp_fullscreen_opened');
		else if (parentWin) parentWin.postMessage({ pdfpTpl: 'escape' }, '*');
	});
})();

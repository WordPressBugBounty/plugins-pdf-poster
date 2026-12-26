<?php

namespace PDFPro\Admin;

use PDFPro\Helper\PDFP_Functions as Utils;
use PDFPro\Base\PDFP_EnqueueAssets as Assets;
use PDFPro\Rest\PDFP_Track as Track;
use PDFPro\Rest\PDFP_RemoteProxy as RemoteProxy;

if (!defined('ABSPATH')) {
	exit;
}

if (!class_exists('PDFPro\Admin\PDFP_Templates')) {
	class PDFP_Templates {
		const POST_TYPE = 'pdfposter';
		const NONCE = 'pdfp_templates';
		const PREVIEW_VAR = 'pdfp_template_preview';
		const PREVIEW_NONCE = 'pdfp_template_preview';
		const SKIP_ON_NEW_META = 'pdfp_templates_skip_on_new';
		const BUNDLE = 'assets/templates/templates.json';
		const THUMBS = 'assets/templates/thumbs/';
		/** Uploads folder for this server's copies of the sample PDFs and covers. They are not Media Library items. */
		const SAMPLE_DIR = 'pdfp-templates';
		const COVER_MAX_BYTES = 500 * KB_IN_BYTES;
		/** The site the sample PDFs and their covers come from. */
		const HOST = 'templates.bplugins.com';

		public function register() {
			add_action('template_redirect', array($this, 'maybe_render_preview'));
			add_filter('pdfp_block_cover', array($this, 'template_cover'), 20, 2);
			add_filter('render_block_data', array($this, 'drop_sample_popup_image'));
			add_filter('csf__fpdf_save', array($this, 'clear_sample_popup_image'));
			add_filter('csf__fpdf_save', array($this, 'save_local_sample'), 20);
			add_action(Track::PRUNE_HOOK, array($this, 'delete_unused_samples'));
			add_action('rest_api_init', array($this, 'register_routes'));

			if (!is_admin()) {
				return;
			}
			add_action('admin_enqueue_scripts', array($this, 'enqueue'));
			add_action('admin_footer', array($this, 'render_modal'));
			add_action('wp_ajax_pdfp_templates_list', array($this, 'ajax_list'));
			add_action('wp_ajax_pdfp_templates_import', array($this, 'ajax_import'));
			add_action('wp_ajax_pdfp_templates_skip_on_new', array($this, 'ajax_skip_on_new'));
		}

		public static function enabled() {
			return (bool) apply_filters('pdfp_templates_enabled', true) && PDFP_SettingsTransfer::can_create() && file_exists(PDFPRO_PATH . self::BUNDLE);
		}

		/** How many templates the bundle holds (free and Pro), for "Browse N templates". */
		public static function count() {
			return count(self::bundle()['templates']);
		}

		/** The PDF Poster screens the popup is offered on: the list, Add New, Edit and every PDF Poster submenu page. */
		private function on_our_screen() {
			$screen = function_exists('get_current_screen') ? get_current_screen() : null;
			if (!$screen) {
				return false;
			}
			if (0 === strpos((string) $screen->id, self::POST_TYPE . '_page_')) {
				return true;
			}
			return self::POST_TYPE === $screen->post_type && in_array($screen->base, array('edit', 'post'), true);
		}

		/** The "Templates" button. */
		public static function button($class = '', $label = '') {
			if (!self::enabled()) {
				return '';
			}
			$label = $label ? $label : __('Templates', 'pdf-poster');
			return sprintf(
				'<button type="button" class="%s" data-pdfp-templates aria-haspopup="dialog" aria-controls="pdfp-templates">'
					. '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/><rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/></svg>'
					. '<span>%s</span></button>',
				esc_attr($class ? $class : 'pdfp-templates-btn'),
				esc_html($label)
			);
		}

		public function enqueue() {
			if (!self::enabled() || !$this->on_our_screen()) {
				return;
			}
			$css = 'assets/admin/css/templates.css';
			$js = 'assets/admin/js/templates.js';
			wp_enqueue_style('pdfp-templates', PDFPRO_PLUGIN_DIR . $css, array(), PDFPRO_VER);
			wp_enqueue_script('pdfp-templates', PDFPRO_PLUGIN_DIR . $js, array(), PDFPRO_VER, true);
			wp_localize_script('pdfp-templates', 'pdfpTemplates', array(
				'ajaxUrl' => admin_url('admin-ajax.php'),
				'nonce' => wp_create_nonce(self::NONCE),
				'adobeReady' => self::adobe_ready(),
				'newUrl' => admin_url('post-new.php?post_type=' . self::POST_TYPE . '&pdfp_scratch=1'),
				'openOnNew' => '1' !== get_user_meta(get_current_user_id(), self::SKIP_ON_NEW_META, true),
				'adobeSettingsUrl' => admin_url('edit.php?post_type=' . self::POST_TYPE . '&page=fpdf-settings#tab=cloud-api'),
				'pricingUrl' => Utils::pricing_url(),
				'demoUrl' => self::demo_url(),
				'previewUrl' => add_query_arg(array(self::PREVIEW_VAR => 1, '_wpnonce' => wp_create_nonce(self::PREVIEW_NONCE)), home_url('/')),
				'i18n' => array(
					'loading' => __('Loading templates…', 'pdf-poster'),
					'loadFailed' => __('The templates could not be loaded. Please reload the page and try again.', 'pdf-poster'),
					'retry' => __('Try again', 'pdf-poster'),
					'freeOnly' => __('Free only', 'pdf-poster'),
					/* translators: %d: number of styles (design variations) in a template group. */
					'styles' => _n('%d style', '%d styles', 2, 'pdf-poster'),
					'back' => __('All templates', 'pdf-poster'),
					'import' => __('Import', 'pdf-poster'),
					'importing' => __('Importing…', 'pdf-poster'),
					'preview' => __('Preview', 'pdf-poster'),
					'newTab' => __('(opens in a new tab)', 'pdf-poster'),
					'pro' => __('Pro', 'pdf-poster'),
					'free' => __('Free', 'pdf-poster'),
					'unlock' => __('Upgrade to Pro', 'pdf-poster'),
					'noResults' => __('No templates match your search.', 'pdf-poster'),
					/* translators: %d: number of templates that match the search. */
					'results' => _n('%d template found', '%d templates found', 2, 'pdf-poster'),
					// The right singular/plural form for every count the screen can show (languages differ in how many forms they have).
					'stylesN' => self::plural_map('styles'),
					'resultsN' => self::plural_map('results'),
					'importFailed' => __('This template could not be imported. Please try again.', 'pdf-poster'),
					/* translators: %s: template name. */
					'previewOf' => __('Preview: %s', 'pdf-poster'),
					'previewNote' => __('This is how the template looks with its sample PDF. After importing, replace the PDF with your own.', 'pdf-poster'),
					'importThis' => __('Import this template', 'pdf-poster'),
					'backToResults' => __('Back to results', 'pdf-poster'),
					'stylesLabel' => __('Styles', 'pdf-poster'),
					'forYou' => __('For you', 'pdf-poster'),
					'backPlain' => __('Back', 'pdf-poster'),
					'bestPicks' => __('Best picks', 'pdf-poster'),
					'bestPicksSub' => __('One of each way to show a PDF. Click any of them to see it live.', 'pdf-poster'),
					'scratchTitle' => __('Start from scratch', 'pdf-poster'),
					'scratchSub' => __('A blank PDF, set up your way', 'pdf-poster'),
					'adobeNote' => __('Uses Adobe’s viewer, which needs a free Adobe key for your website.', 'pdf-poster'),
					'adobeAdd' => __('Add your Adobe key', 'pdf-poster'),
					'screenSize' => __('Screen size', 'pdf-poster'),
					'desktop' => __('Desktop', 'pdf-poster'),
					'tablet' => __('Tablet', 'pdf-poster'),
					'mobile' => __('Mobile', 'pdf-poster'),
					'closePreview' => __('Close preview', 'pdf-poster'),
					'proNote' => __('A Pro template. See it live on our website, then upgrade to import it.', 'pdf-poster'),
					'proDemo' => __('Live Demo', 'pdf-poster'),
				),
			));
		}

		public function render_modal() {
			if (!self::enabled() || !$this->on_our_screen()) {
				return;
			}
			?>
			<div class="pdfp-tpl" id="pdfp-templates" hidden>
				<div class="pdfp-tpl__backdrop" data-pdfp-tpl-close></div>
				<div class="pdfp-tpl__dialog" role="dialog" aria-modal="true" aria-labelledby="pdfp-tpl-title">
					<div class="pdfp-tpl__head">
						<div class="pdfp-tpl__heading">
							<h2 class="pdfp-tpl__title" id="pdfp-tpl-title"><?php esc_html_e('Create a new PDF', 'pdf-poster'); ?></h2>
							<p class="pdfp-tpl__sub"><?php esc_html_e('Start from scratch, or pick a ready-made design: it opens as a new PDF with a sample document you can replace with your own.', 'pdf-poster'); ?></p>
						</div>
						<button type="button" class="pdfp-tpl__close" data-pdfp-tpl-close aria-label="<?php esc_attr_e('Close', 'pdf-poster'); ?>">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18"/></svg>
						</button>
					</div>
					<div class="pdfp-tpl__tools">
						<div class="pdfp-tpl__search">
							<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
							<label class="screen-reader-text" for="pdfp-tpl-q"><?php esc_html_e('Search templates', 'pdf-poster'); ?></label>
							<input type="search" id="pdfp-tpl-q" class="pdfp-tpl__q" placeholder="<?php esc_attr_e('Search: menu, brochure, flipbook, watermark…', 'pdf-poster'); ?>" autocomplete="off">
						</div>
						<label class="pdfp-tpl__free"><input type="checkbox" class="pdfp-tpl__freeonly"> <span></span></label>
					</div>
					<div class="pdfp-tpl__main">
						<nav class="pdfp-tpl__side" aria-labelledby="pdfp-tpl-cats-label">
							<p class="pdfp-tpl__sidelabel" id="pdfp-tpl-cats-label"><?php esc_html_e('Categories', 'pdf-poster'); ?></p>
							<div class="pdfp-tpl__cats" role="group" aria-labelledby="pdfp-tpl-cats-label"></div>
							<label class="pdfp-tpl__skip">
								<input type="checkbox" class="pdfp-tpl__skipnew">
								<span>
									<?php
									/* translators: %s: the "Add New PDF" button's name, in bold */
									printf(esc_html__('Don’t show this when I click %s', 'pdf-poster'), '<strong>' . esc_html__('Add New PDF', 'pdf-poster') . '</strong>');
									?>
								</span>
							</label>
						</nav>
						<div class="pdfp-tpl__body" tabindex="-1">
							<p class="pdfp-tpl__status" role="status" aria-live="polite"></p>
							<div class="pdfp-tpl__view"></div>
						</div>
					</div>
				</div>
			</div>
			<?php
		}

		/** Load the bundled templates once per request. */
		private static function bundle() {
			static $bundle = null;
			if (null !== $bundle) {
				return $bundle;
			}
			$bundle = array('categories' => array(), 'templates' => array());

			$raw = is_readable(PDFPRO_PATH . self::BUNDLE) ? Utils::filesystem()->get_contents(PDFPRO_PATH . self::BUNDLE) : '';
			if (!is_string($raw) || '' === $raw) {
				return $bundle;
			}
			$data = json_decode($raw, true);
			if (!is_array($data) || 'pdf-poster-templates' !== ($data['format'] ?? '') || !is_array($data['templates'] ?? null)) {
				return $bundle;
			}

			$bundle = array(
				'host' => rtrim((string) ($data['host'] ?? ''), '/'),
				'categories' => array_values(array_filter((array) ($data['categories'] ?? array()), 'is_string')),
				'templates' => (array) $data['templates'],
			);
			return $bundle;
		}

		private static function find($id) {
			foreach (self::bundle()['templates'] as $t) {
				if (is_array($t) && ($t['id'] ?? '') === $id) {
					return $t;
				}
			}
			return null;
		}

		/** The catalog for the popup: everything but the designs, thumbnails as URLs. */
		public function ajax_list() {
			if (!check_ajax_referer(self::NONCE, 'nonce', false) || !self::enabled()) {
				wp_send_json_error(array('message' => __('You are not allowed to do this.', 'pdf-poster')), 403);
			}

			$bundle = self::bundle();
			$list = array();
			foreach ($bundle['templates'] as $t) {
				if (!is_array($t) || empty($t['id'])) {
					continue;
				}
				$thumb = (string) ($t['thumb'] ?? '');
				$list[] = array(
					'id' => (string) $t['id'],
					'title' => (string) ($t['title'] ?? ''),
					'type' => (string) ($t['type'] ?? ''),
					'typeName' => (string) ($t['typeName'] ?? ''),
					'category' => (string) ($t['category'] ?? ''),
					'style' => (string) ($t['style'] ?? ''),
					'styleName' => (string) ($t['styleName'] ?? ''),
					'group' => (string) ($t['group'] ?? ''),
					'desc' => (string) ($t['desc'] ?? ''),
					'plan' => 'pro' === ($t['plan'] ?? '') ? 'pro' : 'free',
					'adobe' => 'adobe' === ($t['design']['settings']['viewer'] ?? ''),
					'thumb' => self::local_thumb($thumb),
					'terms' => (string) ($t['terms'] ?? ''),
					'demo' => 'pro' === ($t['plan'] ?? '') ? esc_url_raw(self::demo_url($t)) : '',
				);
			}
			if (!$list) {
				wp_send_json_error(array('message' => __('The templates could not be loaded. Please reload the page and try again.', 'pdf-poster')), 500);
			}

			wp_send_json_success(array(
				'count' => count($list),
				'categories' => $bundle['categories'],
				'templates' => $list,
			));
		}

		/**
		 * The bundled copy of a catalog thumbnail ('' when the plugin has none).
		 * Thumbnails ship in assets/templates/thumbs/ under the file name they have on the template site (as WebP, to stay small), so
		 * opening the popup (or any PDF Poster screen) never asks another server for an image.
		 */
		private static function local_thumb($url) {
			$name = sanitize_file_name(basename((string) wp_parse_url((string) $url, PHP_URL_PATH)));
			if ('' === $name) {
				return '';
			}
			foreach (array(pathinfo($name, PATHINFO_FILENAME) . '.webp', $name) as $file) {
				if (file_exists(PDFPRO_PATH . self::THUMBS . $file)) {
					return PDFPRO_PLUGIN_DIR . self::THUMBS . rawurlencode($file);
				}
			}
			return '';
		}

		/** Is $url the sample PDF of a bundled template? The host is compared first, so other URLs never load the bundle. */
		public static function is_sample_pdf($url) {
			if (!is_string($url) || self::HOST !== strtolower((string) wp_parse_url($url, PHP_URL_HOST))) {
				return false;
			}
			$path = wp_parse_url($url, PHP_URL_PATH);
			foreach (self::bundle()['templates'] as $t) {
				$source = is_array($t['design'] ?? null) ? (string) ($t['design']['source'] ?? '') : '';
				if ('' !== $source && $path === wp_parse_url($source, PHP_URL_PATH)) {
					return true;
				}
			}
			return false;
		}

		/** The sample cover called $name in the bundle => array(its address, its template's thumbnail), or null. */
		private static function sample_cover($name) {
			static $covers = null;
			if (null === $covers) {
				$covers = array();
				foreach (self::bundle()['templates'] as $t) {
					$url = is_array($t['design'] ?? null) ? (string) ($t['design']['cover'] ?? '') : '';
					if (self::HOST === strtolower((string) wp_parse_url($url, PHP_URL_HOST))) {
						$covers[wp_basename((string) wp_parse_url($url, PHP_URL_PATH))] = array($url, (string) ($t['thumb'] ?? ''));
					}
				}
			}
			return $covers[$name] ?? null;
		}

		private static function sample_path($name) {
			return trailingslashit(wp_get_upload_dir()['basedir']) . self::SAMPLE_DIR . '/' . $name;
		}

		private static function sample_url($name) {
			return trailingslashit(wp_get_upload_dir()['baseurl']) . self::SAMPLE_DIR . '/' . rawurlencode($name);
		}

		private static function make_sample_dir() {
			$index = self::sample_path('index.php');
			if (!wp_mkdir_p(dirname($index))) {
				return false;
			}
			if (!file_exists($index)) {
				Utils::filesystem()->put_contents($index, "<?php\n// Silence is golden.\n", 0644);
			}
			return true;
		}

		/**
		 * The path of this server's copy of a sample cover, downloaded once when $fetch is true ('' when there is none).
		 * Only covers named in the bundle can be asked for, so this never fetches any other address.
		 */
		private static function cover_file($url, $fetch) {
			$name = wp_basename((string) wp_parse_url((string) $url, PHP_URL_PATH));
			$sample = self::sample_cover($name);
			if (!$sample) {
				return '';
			}
			$path = self::sample_path($name);
			if (file_exists($path)) {
				return $path;
			}

			// One try at a time, and none for two minutes after a failure.
			$wait = 'pdfp_template_cover_' . md5($name);
			if (!$fetch || get_transient($wait) || !self::make_sample_dir()) {
				return '';
			}
			set_transient($wait, 1, 2 * MINUTE_IN_SECONDS);

			$response = wp_safe_remote_get($sample[0], array(
				'timeout' => 10,
				'limit_response_size' => self::COVER_MAX_BYTES + 1,
				'user-agent' => Utils::http_user_agent(),
			));
			$image = 200 === (int) wp_remote_retrieve_response_code($response) ? (string) wp_remote_retrieve_body($response) : '';
			$size = '' !== $image && strlen($image) <= self::COVER_MAX_BYTES ? getimagesizefromstring($image) : false;
			if (!$size || 'image/jpeg' !== $size['mime'] || !Utils::filesystem()->put_contents($path, $image, 0644)) {
				return '';
			}
			delete_transient($wait);
			return $path;
		}

		/**
		 * The address of a sample cover on this site: the server's copy, or a link on this site that makes the copy
		 * when a visitor first opens it. Never an address on the template site.
		 */
		private static function local_cover($url, $fetch = false) {
			$name = wp_basename((string) wp_parse_url((string) $url, PHP_URL_PATH));
			if ('' !== self::cover_file($url, $fetch)) {
				return self::sample_url($name);
			}
			$sample = self::sample_cover($name);
			if (!$sample) {
				return '';
			}
			return $fetch || !RemoteProxy::enabled() ? self::local_thumb($sample[1]) : add_query_arg('name', rawurlencode($name), rest_url('pdfp/v1/template-cover'));
		}

		public function register_routes() {
			register_rest_route('pdfp/v1', '/template-cover', array(
				'methods' => 'GET',
				'callback' => array($this, 'serve_cover'),
				// Public like the page the cover is on; it only ever serves the covers named in the bundle.
				'permission_callback' => '__return_true',
				'args' => array(
					'name' => array('type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_file_name'),
				),
			));
		}

		/** Send the visitor to this site's copy of a sample cover, or to the bundled thumbnail when it cannot be copied. */
		public function serve_cover(\WP_REST_Request $request) {
			$url = self::local_cover((string) $request->get_param('name'), RemoteProxy::enabled());
			if ('' === $url || false !== strpos($url, 'template-cover')) {
				return new \WP_Error('pdfp_cover_not_found', 'Not found.', array('status' => 404));
			}
			$response = new \WP_REST_Response(null, 302);
			$response->header('Location', $url);
			$response->header('Cache-Control', 'no-store');
			return $response;
		}

		/** A sample PDF and its cover have the same name: visitor-guide.pdf => visitor-guide.jpg. */
		private static function cover_name($pdf_url) {
			return (string) preg_replace('/\.pdf$/i', '.jpg', (string) wp_parse_url((string) $pdf_url, PHP_URL_PATH));
		}

		/** The template site's address of the sample PDF behind $url (that address, or this site's copy of it), or ''. */
		private static function sample_source($url) {
			if (self::is_sample_pdf($url)) {
				return $url;
			}
			$path = is_string($url) ? (string) wp_parse_url($url, PHP_URL_PATH) : '';
			if (self::SAMPLE_DIR !== wp_basename(dirname($path))) {
				return '';
			}
			foreach (self::bundle()['templates'] as $t) {
				$source = is_array($t['design'] ?? null) ? (string) ($t['design']['source'] ?? '') : '';
				if ('' !== $source && wp_basename((string) wp_parse_url($source, PHP_URL_PATH)) === wp_basename($path)) {
					return $source;
				}
			}
			return '';
		}

		/**
		 * The address of this site's copy of a sample PDF ('' when there is none). With $fetch, a missing copy and its
		 * cover are downloaded once, then reused by every poster: on Import, and on Save of a poster that still links
		 * to the template site.
		 */
		private static function local_sample($url, $fetch = false) {
			$source = self::sample_source($url);
			if ('' === $source) {
				return '';
			}
			$name = sanitize_file_name(wp_basename((string) wp_parse_url($source, PHP_URL_PATH)));
			$path = self::sample_path($name);
			if ($fetch) {
				if (!file_exists($path)) {
					$copy = RemoteProxy::copy_path($source);
					if ('' === $copy || !self::make_sample_dir() || !Utils::filesystem()->copy($copy, $path, true, 0644)) {
						return '';
					}
				}
				self::cover_file(self::cover_name($source), true);
			}
			return file_exists($path) ? self::sample_url($name) : '';
		}

		/**
		 * What the viewer should open for $url: null when it is not a sample PDF, else array(address, is it this site's
		 * copy?). When the copy is missing (an older poster, or a deleted file) the address is the template site's one,
		 * which the viewer only reaches through this server.
		 */
		public static function resolve_sample($url) {
			$source = self::sample_source($url);
			if ('' === $source) {
				return null;
			}
			$local = self::local_sample($source);
			return '' !== $local ? array($local, true) : array($source, false);
		}

		/** Posters imported before 2.7.3 link to the template site: once saved, they use this site's copy. */
		public function save_local_sample($data) {
			if (is_array($data) && self::is_sample_pdf($data['source'] ?? null)) {
				$local = self::local_sample($data['source'], true);
				if ('' !== $local) {
					$data['source'] = $local;
				}
			}
			return $data;
		}

		/** Nightly: delete the copy of a sample, and its cover, once nothing on the site names it any more. */
		public function delete_unused_samples() {
			global $wpdb;
			$samples = array();
			foreach (array_merge((array) glob(self::sample_path('*.pdf')), (array) glob(self::sample_path('*.jpg'))) as $file) {
				if (!$file) {
					continue;
				}
				$samples[pathinfo($file, PATHINFO_FILENAME)][] = $file;
			}

			foreach ($samples as $name => $copies) {
				// Fresh copies stay: a preview or an import may be using them right now.
				if (max(array_map('filemtime', $copies)) > time() - DAY_IN_SECONDS) {
					continue;
				}
				// Any mention counts, in any status and any plugin's data: keeping a file too long is harmless.
				$like = '%' . $wpdb->esc_like($name . '.') . '%';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$used = $wpdb->get_var($wpdb->prepare(
					"SELECT EXISTS (SELECT 1 FROM {$wpdb->postmeta} WHERE meta_value LIKE %s)
						OR EXISTS (SELECT 1 FROM {$wpdb->posts} WHERE post_content LIKE %s)
						OR EXISTS (SELECT 1 FROM {$wpdb->options} WHERE option_value LIKE %s)",
					$like,
					$like,
					$like
				));
				// Only a clear "no" deletes: a failed query returns null.
				if ('0' === (string) $used) {
					array_map('wp_delete_file', $copies);
				}
			}
		}

		/** Posters that show a sample PDF get that sample's cover, from this site. */
		public function template_cover($found, $attributes = array()) {
			if (is_array($found) && !empty($found['src'])) {
				return $found;
			}
			$source = self::sample_source((string) ($attributes['file'] ?? ''));
			$cover = '' !== $source ? self::local_cover(self::cover_name($source)) : '';
			return '' !== $cover ? array('src' => $cover) : $found;
		}

		/**
		 * Popup templates use their sample PDF's cover as the popup image. Saved as a fixed image it stays
		 * after the PDF is replaced, so it is left empty instead: an empty popup image shows the PDF's own cover
		 * (Settings → "Use cover as popup image"), which follows whatever PDF the poster has.
		 */
		private static function without_sample_popup_image(array $settings, $cover) {
			$image = $settings['popup_image'] ?? '';
			$url = is_array($image) ? (string) ($image['url'] ?? '') : (string) $image;
			if ('' !== $url && '' !== self::file_key($cover) && self::file_key($url) === self::file_key($cover)) {
				unset($settings['popup_image']);
			}
			return $settings;
		}

		/** A file's name, lower-cased, without WordPress's "-1" / "-300x200" suffixes. */
		private static function file_key($url) {
			$path = wp_parse_url((string) $url, PHP_URL_PATH);
			if (!is_string($path) || '' === $path) {
				return '';
			}
			$name = strtolower(rawurldecode(wp_basename($path)));
			return (string) preg_replace('/(-\d+x\d+|-\d+)+(\.[a-z0-9]+)$/', '$2', $name);
		}

		/** Every template's sample cover => its sample PDF (both as file_key()). */
		private static function sample_covers() {
			static $map = null;
			if (null !== $map) {
				return $map;
			}
			$map = array();
			foreach (self::bundle()['templates'] as $t) {
				$design = is_array($t['design'] ?? null) ? $t['design'] : array();
				$cover = self::file_key((string) ($design['cover'] ?? ''));
				$pdf = self::file_key((string) ($design['source'] ?? ''));
				if ('' !== $cover && '' !== $pdf) {
					$map[$cover] = $pdf;
				}
			}
			return $map;
		}

		/** Is $image a template's sample cover while $file is no longer that template's sample PDF? */
		private static function is_stale_sample_image($image, $file) {
			$key = self::file_key($image);
			$map = self::sample_covers();
			return '' !== $key && isset($map[$key]) && self::file_key($file) !== $map[$key];
		}

		/** Posters imported earlier: once the sample PDF is replaced, the popup shows the new PDF's cover. */
		public function drop_sample_popup_image($block) {
			if ('pdfp/pdfposter' !== ($block['blockName'] ?? '')) {
				return $block;
			}
			$image = $block['attrs']['popupOptions']['image'] ?? '';
			if (is_string($image) && '' !== $image && self::is_stale_sample_image($image, (string) ($block['attrs']['file'] ?? ''))) {
				$block['attrs']['popupOptions']['image'] = '';
			} elseif (is_string($image) && self::HOST === strtolower((string) wp_parse_url($image, PHP_URL_HOST))) {
				// Imported before 2.7.3: the sample cover was saved as a link to the template site.
				$block['attrs']['popupOptions']['image'] = self::local_cover($image);
			}
			return $block;
		}

		/** On save, clear a sample popup image left over from a template whose PDF was replaced. */
		public function clear_sample_popup_image($data) {
			if (!is_array($data) || empty($data['popup_image'])) {
				return $data;
			}
			$image = $data['popup_image'];
			$url = is_array($image) ? (string) ($image['url'] ?? '') : (string) $image;
			if ('' !== $url && self::is_stale_sample_image($url, (string) ($data['source'] ?? ''))) {
				$data['popup_image'] = is_array($image) ? array_fill_keys(array_keys($image), '') : '';
			}
			return $data;
		}

		/** "%d styles" / "%d templates found" in the correct plural form for 1..number of templates. */
		private static function plural_map($which) {
			$max = max(1, count(self::bundle()['templates']));
			$map = array();
			for ($n = 1; $n <= $max; $n++) {
				$map[$n] = 'styles' === $which
					/* translators: %d: number of styles (design variations) in a template group. */
					? sprintf(_n('%d style', '%d styles', $n, 'pdf-poster'), $n)
					/* translators: %d: number of templates that match the search. */
					: sprintf(_n('%d template found', '%d templates found', $n, 'pdf-poster'), $n);
			}
			return $map;
		}

		/** Has this site added its Adobe PDF Embed key (Settings → Cloud API)? */
		private static function adobe_ready() {
			$option = get_option('fpdf_option', array());
			return is_array($option) && '' !== trim((string) ($option['adobe_client_key'] ?? ''));
		}

		/** The preview of an Adobe template on a site with no Adobe key: its cover, and how to add one. */
		private static function adobe_key_card(array $design, $title) {
			$cover = self::local_cover((string) ($design['cover'] ?? ''), true);
			$settings_url = admin_url('edit.php?post_type=' . self::POST_TYPE . '&page=fpdf-settings#tab=cloud-api');
			$adobe_url = 'https://acrobatservices.adobe.com/dc-integration-creation-app-cdn/main.html?api=pdf-embed-api';
			ob_start();
			?>
			<div class="pdfp-template-adobe">
				<?php if ('' !== $cover) { ?>
					<img class="pdfp-template-adobe__cover" src="<?php echo esc_url($cover); ?>" alt="<?php echo esc_attr($title); ?>">
				<?php } ?>
				<div class="pdfp-template-adobe__text">
					<p class="pdfp-template-adobe__title"><?php esc_html_e('This template uses Adobe’s PDF viewer', 'pdf-poster'); ?></p>
					<p><?php esc_html_e('Adobe’s viewer needs a free Adobe key for your website. Add it once in Settings and every Adobe template works. You can import this template now and add the key later.', 'pdf-poster'); ?></p>
					<p class="pdfp-template-adobe__actions">
						<a class="pdfp-template-adobe__btn" href="<?php echo esc_url($adobe_url); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Get a free Adobe key', 'pdf-poster'); ?></a>
						<a class="pdfp-template-adobe__link" href="<?php echo esc_url($settings_url); ?>" target="_blank" rel="noopener"><?php esc_html_e('Add it in Settings → Cloud API', 'pdf-poster'); ?></a>
					</p>
				</div>
			</div>
			<?php
			return (string) ob_get_clean();
		}

		/** The pdfposter.com demo that shows each document type. */
		const DEMOS = array(
			'board-papers' => 'board-pack',
			'brochures' => 'visitor-guide',
			'catalogues' => 'product-catalog',
			'course-material' => 'protected-course-material',
			'datasheets' => 'product-datasheet',
			'ebooks' => 'recipe-ebook',
			'forms' => 'membership-form',
			'legal' => 'contract-draft',
			'magazines' => 'digital-magazine',
			'manuals' => 'user-manual',
			'menus' => 'restaurant-menu',
			'newsletters' => 'charity-newsletter',
			'portfolios' => 'studio-portfolio',
			'presentations' => 'pitch-deck',
			'reports' => 'annual-report',
			'schedules' => 'gym-timetable',
			'sheet-music' => 'score-preview',
		);

		/**
		 * Where the "See the live demo" link of a Pro template goes:
		 * pdfposter.com/demos/#demo={demo}#{style name}, e.g. forms/scroll → #demo=membership-form#scroll-viewer.
		 * A template can set its own 'demo' URL in templates.json; with no template, the demos page.
		 */
		private static function demo_url($template = null) {
			$url = 'https://pdfposter.com/demos/';
			if (is_array($template)) {
				$own = (string) ($template['demo'] ?? '');
				$demo = self::DEMOS[(string) ($template['type'] ?? '')] ?? '';
				$slug = sanitize_title((string) ($template['styleName'] ?? ($template['style'] ?? '')));
				if (preg_match('#^https?://#i', $own)) {
					$url = $own;
				} elseif ('' !== $demo) {
					$url .= '#demo=' . $demo . ('' !== $slug ? '#' . $slug : '');
				}
			}
			return (string) apply_filters('pdfp_templates_demo_url', $url, $template);
		}

		/** The preview of a Pro template on the free plugin: its cover, a live demo and pricing. */
		private static function pro_card($thumb, $title, $demo_url = '') {
			$cover = self::local_thumb($thumb);
			ob_start();
			?>
			<div class="pdfp-template-adobe pdfp-template-pro">
				<?php if ('' !== $cover) { ?>
					<img class="pdfp-template-adobe__cover" src="<?php echo esc_url($cover); ?>" alt="<?php echo esc_attr($title); ?>">
				<?php } ?>
				<div class="pdfp-template-adobe__text">
					<p class="pdfp-template-adobe__eyebrow"><?php esc_html_e('Pro template', 'pdf-poster'); ?></p>
					<p class="pdfp-template-adobe__title"><?php esc_html_e('This design is part of PDF Poster Pro', 'pdf-poster'); ?></p>
					<p><?php esc_html_e('See it working on our website first. Upgrade to Pro to import it here, along with every other Pro template.', 'pdf-poster'); ?></p>
					<p class="pdfp-template-adobe__actions">
						<a class="pdfp-template-adobe__btn" href="<?php echo esc_url('' !== $demo_url ? $demo_url : self::demo_url()); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Live Demo', 'pdf-poster'); ?></a>
						<a class="pdfp-template-adobe__link" href="<?php echo esc_url(Utils::pricing_url()); ?>" target="_blank" rel="noopener"><?php esc_html_e('Upgrade to Pro', 'pdf-poster'); ?></a>
					</p>
				</div>
			</div>
			<?php
			return (string) ob_get_clean();
		}

		/** This site's copy of a template's sample PDF ('' when it has none and cannot make one). */
		private static function local_copy($source) {
			$local = self::local_sample($source);
			return '' !== $local ? $local : (string) RemoteProxy::copy_url($source);
		}

		/** Remember whether this user wants the Templates popup when they click Add New PDF. */
		public function ajax_skip_on_new() {
			if (!check_ajax_referer(self::NONCE, 'nonce', false) || !self::enabled()) {
				wp_send_json_error(null, 403);
			}
			$skip = isset($_POST['skip']) && !in_array(sanitize_key(wp_unslash($_POST['skip'])), array('', '0'), true);
			if ($skip) {
				update_user_meta(get_current_user_id(), self::SKIP_ON_NEW_META, '1');
			} else {
				delete_user_meta(get_current_user_id(), self::SKIP_ON_NEW_META);
			}
			wp_send_json_success(array('skip' => $skip));
		}

		public function ajax_import() {
			if (!check_ajax_referer(self::NONCE, 'nonce', false) || !self::enabled()) {
				wp_send_json_error(array('message' => __('You are not allowed to do this.', 'pdf-poster')), 403);
			}

			$id = isset($_POST['id']) ? sanitize_text_field(wp_unslash($_POST['id'])) : '';
			$template = self::find($id);
			if (!$template || !is_array($template['design'] ?? null)) {
				wp_send_json_error(array('message' => __('That template is no longer available.', 'pdf-poster')), 404);
			}

			$design = $template['design'];
			// The poster gets this site's own copy of the sample PDF, never a link to the template site.
			$source = self::local_sample((string) ($design['source'] ?? ''), true);
			$transfer = new PDFP_SettingsTransfer();
			$result = $transfer->apply(array(
				'format' => PDFP_SettingsTransfer::FORMAT,
				'title' => (string) ($design['title'] ?? $template['title'] ?? ''),
				'source' => $source,
				'settings' => self::without_sample_popup_image((array) ($design['settings'] ?? array()), (string) ($design['cover'] ?? '')),
			), 0, true);
			if (is_wp_error($result)) {
				wp_send_json_error(array('message' => $result->get_error_message()));
			}
			if ('' === $source) {
				$result['redirect'] = add_query_arg('pdfp_imported', 'no-pdf', $result['redirect']);
			}

			wp_send_json_success($result);
		}

		/** Render the template preview frame with the real viewer. */
		public function maybe_render_preview() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified below.
			if (empty($_GET[self::PREVIEW_VAR])) {
				return;
			}
			$id = isset($_GET['id']) ? sanitize_text_field(wp_unslash($_GET['id'])) : '';
			$fit = isset($_GET['fit']) ? absint($_GET['fit']) : 0;
			$nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
			// phpcs:enable

			$template = self::find($id);
			$is_pro = $template && 'pro' === ($template['plan'] ?? '');
			if (!wp_verify_nonce($nonce, self::PREVIEW_NONCE) || !self::enabled() || !$template || (!$is_pro && !is_array($template['design'] ?? null))) {
				status_header(403);
				nocache_headers();
				wp_die(esc_html__('This preview is not available. Reload the page and try again.', 'pdf-poster'), '', array('response' => 403));
			}

			$design = is_array($template['design'] ?? null) ? $template['design'] : array();
			$settings = (array) ($design['settings'] ?? array());
			if (!empty($design['source'])) {
				$settings['source'] = (string) $design['source'];
				$copy = self::local_copy($settings['source']);
				if ('' !== $copy) {
					$settings['source'] = $copy;
				}
			}
			if ($fit >= 200) {
				$defaults = array('height' => 1122, 'height_tablet' => 700, 'height_mobile' => 500);
				foreach ($defaults as $key => $default_height) {
					$h = isset($settings[$key]) && is_array($settings[$key]) ? $settings[$key] : array('height' => $default_height, 'unit' => 'px');
					if ('px' === ($h['unit'] ?? 'px') && (int) ($h['height'] ?? 0) > $fit) {
						$settings[$key] = array('height' => $fit, 'unit' => 'px');
					}
				}
			}

			$meta = function ($key, $default = null, $is_boolean = false) use ($settings) {
				if (isset($settings[$key])) {
					return $is_boolean ? '1' === $settings[$key] : $settings[$key];
				}
				return $default;
			};
			$cover = self::local_cover((string) ($design['cover'] ?? ''), true);
			if ('' !== $cover) {
				add_filter('pdfp_block_cover', function ($found) use ($cover) {
					return $found ? $found : array('src' => $cover);
				});
			}

			$block = Utils::pdfp_block_from_meta($meta, 0, (string) ($design['title'] ?? ''));
			$block['attrs']['trackingEnabled'] = false;

			Assets::enqueue_viewer_assets();
			if ($is_pro) {
				$html = self::pro_card((string) ($template['thumb'] ?? ''), (string) ($template['title'] ?? ''), self::demo_url($template));
			} elseif ('adobe' === ($settings['viewer'] ?? '') && !self::adobe_ready()) {
				$html = self::adobe_key_card($design, (string) ($template['title'] ?? ''));
			} else {
				$html = render_block($block);
			}

			// The document's own layout, through WordPress's inline-style API.
			wp_register_style('pdfp-template-preview', false, array(), PDFPRO_VER);
			wp_add_inline_style('pdfp-template-preview', '
				html, body { margin: 0 !important; padding: 0 !important; background: #fff !important; }
				html, body { overflow-x: hidden !important; }
				html { margin-top: 0 !important; }
				/* Centred in the frame: a template that is only a button or a cover sits in the
				   middle, not at the top; a full viewer fills the height as before. */
				.pdfp-template-preview { box-sizing: border-box; display: flex; flex-direction: column; justify-content: center; min-height: 100vh; padding: 24px; max-width: 100%; }
				.pdfp-template-preview > * { flex: none; width: 100%; }
				/* A cover picture that cannot load: a clean stand-in instead of a broken image. */
				.pdfp-template-nocover { display: inline-flex; flex-direction: column; align-items: center; justify-content: center; gap: 10px; width: 150px; height: 200px; padding: 12px; box-sizing: border-box; border: 1px solid #d8dde6; background: #f7f8fb; color: #3b4352; font: 600 13px/1.35 -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; text-align: center; cursor: pointer; vertical-align: middle; }
				.pdfp-template-nocover svg { color: #1d5bd8; }
				.pdfp-template-adobe { display: flex; align-items: center; justify-content: center; gap: 32px; flex-wrap: wrap; max-width: 760px; margin: 0 auto; font: 14px/1.55 -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; color: #3b4352; }
				.pdfp-template-adobe__cover { display: block; width: 220px; max-width: 60vw; height: auto; border: 1px solid #d8dde6; box-shadow: 0 10px 30px rgba(16, 24, 40, .12); }
				.pdfp-template-adobe__text { flex: 1 1 280px; max-width: 420px; }
				.pdfp-template-adobe__text p { margin: 0 0 12px; }
				.pdfp-template-adobe__eyebrow { display: inline-block; margin-bottom: 10px !important; padding: 2px 8px; background: #1d5bd8; color: #fff; font-size: 10px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
				.pdfp-template-adobe__title { font-size: 18px; font-weight: 700; color: #141a26; }
				.pdfp-template-adobe__actions { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 18px; margin-top: 18px !important; }
				.pdfp-template-adobe__btn { display: inline-flex; align-items: center; height: 38px; padding: 0 18px; background: #1d5bd8; color: #fff !important; font-weight: 700; text-decoration: none; }
				.pdfp-template-adobe__btn:hover { background: #174bb4; }
				.pdfp-template-adobe__link { color: #1d5bd8 !important; font-weight: 600; }
			');
			wp_enqueue_style('pdfp-template-preview');
			// Stand-in covers, fit-to-frame and Escape handling for this document; footer, after the viewer.
			wp_enqueue_script('pdfp-template-preview', PDFPRO_PLUGIN_DIR . 'assets/admin/js/template-preview.js', array(), PDFPRO_VER, true);
			show_admin_bar(false);
			add_filter('show_admin_bar', '__return_false');
			nocache_headers();
			header('Content-Type: text/html; charset=' . get_option('blog_charset'));
			header('X-Robots-Tag: noindex, nofollow');
			?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo('charset'); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex,nofollow">
	<?php wp_head(); ?>
</head>
<body class="pdfp-template-preview-document">
	<div class="pdfp-template-preview">
		<?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- block markup, escaped in render.php. ?>
	</div>
	<?php wp_footer(); ?>
</body>
</html>
			<?php
			exit;
		}
	}
}

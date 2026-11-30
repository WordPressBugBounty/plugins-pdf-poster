<?php

namespace PDFPro\Admin;

use PDFPro\Helper\PDFP_Functions as Utils;

if (!defined('ABSPATH')) exit;

/**
 * PDF Poster > Quick Embedder -- its own submenu page for the [pdf_embed] defaults.
 */
if (!class_exists('PDFPro\Admin\PDFP_Quick_Embedder')) {
	class PDFP_Quick_Embedder {

		const OPTION = 'pdfp_quick_embedder';
		const STORE = 'fpdf_option';
		const SLUG = 'pdfp-quick-embedder';
		const PARENT = 'edit.php?post_type=pdfposter';
		const SCREEN = 'pdfposter_page_pdfp-quick-embedder';

		/**
		 * YouTube tutorial shown as a "Watch tutorial" button in the page header.
		 * Empty = no button. Can also be set with the `pdfp_quick_embedder_video_url` filter.
		 */
		const VIDEO_URL = 'https://youtu.be/y0sfraXxo_A';

		/** Every key the Quick Embedder owns inside fpdf_option (free + Pro). */
		const KEYS = array(
			'height',
			'width',
			'theme_mode',
			'print',
			'default_browser',
			'show_filename',
			'show_download_btn',
			'download_btn_text',
			'view_fullscreen_btn',
			'fullscreen_btn_text',
			'view_fullscreen_btn_target_blank',
			'protect',
			'disable_alert',
			'thumbnail_toggle_menu',
		);

		public function register() {
			// After Settings (priority 0), so on a fresh install Settings saves its own
			// defaults first, as it did when these fields lived on the Settings page.
			add_action('init', array($this, 'init'), 1);

			add_filter('pre_option_' . self::OPTION, array($this, 'read'));
			add_filter('pre_update_option_' . self::OPTION, array($this, 'write'), 10, 2);
			add_filter('csf_' . self::STORE . '_save', array($this, 'keep_on_settings_save'));

			add_action('admin_menu', array($this, 'place_menu'), 999);
			add_action('admin_head', array($this, 'menu_icon_style'));
			add_action('admin_enqueue_scripts', array($this, 'enqueue'));
			add_action('admin_footer', array($this, 'render_modal'));
		}

		public function init() {
			if (!class_exists('\CSF')) {
				return;
			}

			\CSF::createOptions(self::OPTION, array(
				'framework_title' => esc_html__('Quick Embedder', 'pdf-poster') . '<small>' . sprintf(
					/* translators: %s: the [pdf_embed] shortcode */
					esc_html__('Default settings for every %s shortcode. Attributes added to a shortcode override them.', 'pdf-poster'),
					'<code>[pdf_embed]</code>'
				) . '</small>',
				'class' => 'pdfp-qe-options',
				'menu_title' => __('Quick Embedder', 'pdf-poster'),
				'menu_slug' => self::SLUG,
				'menu_type' => 'submenu',
				'menu_parent' => self::PARENT,
				'theme' => 'light',
				'show_bar_menu' => false,
				'show_search' => false,
				'show_reset_all' => false,
				'show_all_options' => false,
				'footer_text' => 'Thank you for using PDF Poster',
			));

			// One flat CSF section: generator, the free settings under subheadings, the Pro list.
			// Every Printing & Protection setting is Pro, so that group appears only in the Pro list.
			\CSF::createSection(self::OPTION, array(
				'title' => __('Quick Embedder', 'pdf-poster'),
				'fields' => array_merge(
					array($this->generator_field()),
					array(array('type' => 'subheading', 'content' => __('Size & Look', 'pdf-poster'))),
					$this->fields('size'),
					array(array('type' => 'subheading', 'content' => __('Toolbar', 'pdf-poster'))),
					$this->fields('toolbar'),
					array($this->pro_features())
				),
			));
		}

		/** CSF reads the page's values from the Quick Embedder slice of fpdf_option. */
		public function read() {
			$store = get_option(self::STORE);
			$store = is_array($store) ? $store : array();

			return array_intersect_key($store, array_flip(self::KEYS));
		}

		/** CSF's save is merged into fpdf_option; the alias option itself is never written. */
		public function write($value, $old_value) {
			if (is_array($value)) {
				$store = get_option(self::STORE);
				$store = is_array($store) ? $store : array();

				update_option(self::STORE, array_merge($store, array_intersect_key($value, array_flip(self::KEYS))));
			}

			return $old_value;
		}

		/** Saving or resetting Settings must not wipe the values this page owns. */
		public function keep_on_settings_save($data) {
			$store = get_option(self::STORE);

			if (!is_array($data) || !is_array($store)) {
				return $data;
			}

			return $data + array_intersect_key($store, array_flip(self::KEYS));
		}

		/** Put the submenu between "Add New PDF" and "Settings". */
		public function place_menu() {
			global $submenu;

			if (empty($submenu[self::PARENT]) || !is_array($submenu[self::PARENT])) {
				return;
			}

			$items = $submenu[self::PARENT];
			$mine = null;

			foreach ($items as $key => $item) {
				if (isset($item[2]) && self::SLUG === $item[2]) {
					$mine = $item;
					unset($items[$key]);
					break;
				}
			}

			if (null === $mine) {
				return;
			}

			$mine[0] = self::menu_label($mine[0]);

			$ordered = array();
			$placed = false;
			$last = -1;

			$push = function ($item, $key) use (&$ordered, &$last) {
				$last = max($key, $last + 1);
				$ordered[$last] = $item;
			};

			foreach ($items as $key => $item) {
				if (!$placed && isset($item[2]) && 'fpdf-settings' === $item[2]) {
					$push($mine, $key);
					$placed = true;
				}

				$push($item, $key);

				if (!$placed && isset($item[2]) && 0 === strpos($item[2], 'post-new.php?post_type=pdfposter')) {
					$push($mine, $key + 1);
					$placed = true;
				}
			}

			if (!$placed) {
				$push($mine, $last + 1);
			}

			$submenu[self::PARENT] = $ordered;
		}

		/** Menu label: amber-to-pink gradient text, so the item stands out without an icon or motion. */
		private static function menu_label($label) {
			return '<span class="pdfp-qe-label">' . $label . '</span>';
		}

		public function menu_icon_style() {
			echo '<style id="pdfp-qe-menu-icon">'
				. '#adminmenu .pdfp-qe-label{font-weight:600;color:#ffc24d;white-space:nowrap;'
				. 'background:linear-gradient(90deg,#ffc24d,#ff5d8f);-webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent}'
				. '#adminmenu a:hover .pdfp-qe-label,#adminmenu .current .pdfp-qe-label{background-image:linear-gradient(90deg,#ffd27a,#ff7aa5)}'
				. '</style>';
		}

		public function enqueue($hook) {
			if (self::SCREEN !== $hook) {
				return;
			}

			wp_enqueue_media();

			$css = 'assets/admin/css/quick-embedder.css';
			$js = 'assets/admin/js/quick-embedder.js';

			wp_enqueue_style('pdfp-quick-embedder', PDFPRO_PLUGIN_DIR . $css, array(), PDFPRO_VER . '.' . (int) @filemtime(PDFPRO_PATH . $css));
			wp_enqueue_script('pdfp-quick-embedder', PDFPRO_PLUGIN_DIR . $js, array('jquery'), PDFPRO_VER . '.' . (int) @filemtime(PDFPRO_PATH . $js), true);
			wp_localize_script('pdfp-quick-embedder', 'pdfpQuickEmbed', array(
				'videoUrl' => esc_url_raw((string) apply_filters('pdfp_quick_embedder_video_url', self::VIDEO_URL)),
				'i18n' => array(
					'needLink' => __('Paste a link to your PDF first, or choose one from the Media Library.', 'pdf-poster'),
					'badLink' => __('That does not look like a web link. It should start with http:// or https://', 'pdf-poster'),
					'notPdf' => __('This link does not end in .pdf. It will still work if it opens a PDF file.', 'pdf-poster'),
					'ready' => __('Your shortcode is ready. Copy it and paste it into any page, post or widget.', 'pdf-poster'),
					'copy' => __('Copy', 'pdf-poster'),
					'copied' => __('Copied', 'pdf-poster'),
					'copyFailed' => __('Press Ctrl+C (Cmd+C on Mac) to copy.', 'pdf-poster'),
					'chooseTitle' => __('Choose a PDF', 'pdf-poster'),
					'chooseButton' => __('Use this PDF', 'pdf-poster'),
					'watch' => __('Watch tutorial', 'pdf-poster'),
					'watchHint' => __('Opens the Quick Embedder video on YouTube in a new tab', 'pdf-poster'),
				),
			));
		}

		/**
		 * The [pdf_embed] attributes that override a setting on this page.
		 * 'pro' rows only work in PDF Poster Pro; the free build shows them locked.
		 */
		private static function attributes() {
			$on = __('On', 'pdf-poster');
			$off = __('Off', 'pdf-poster');
			$bool = array(array('true', $on), array('false', $off));

			return array(
				array(
					'key' => 'width',
					'label' => __('Width', 'pdf-poster'),
					'desc' => __('How wide this PDF is. Use pixels (px) or a percentage of the page (%).', 'pdf-poster'),
					'setting' => __('Viewer Width', 'pdf-poster'),
					'values' => array(array('100%', '100%'), array('600px', '600px')),
					'pro' => false,
				),
				array(
					'key' => 'height',
					'label' => __('Height', 'pdf-poster'),
					'desc' => __('How tall this PDF is.', 'pdf-poster'),
					'setting' => __('Viewer Height', 'pdf-poster'),
					'values' => array(array('600px', '600px'), array('1000px', '1000px')),
					'pro' => false,
				),
				array(
					'key' => 'theme',
					'label' => __('Theme', 'pdf-poster'),
					'desc' => __('Light or dark toolbar. Auto follows the visitor\'s device.', 'pdf-poster'),
					'setting' => __('Viewer Theme', 'pdf-poster'),
					'values' => array(array('light', __('Light', 'pdf-poster')), array('dark', __('Dark', 'pdf-poster')), array('auto', __('Auto', 'pdf-poster'))),
					'pro' => true,
				),
				array(
					'key' => 'print',
					'label' => __('Printing', 'pdf-poster'),
					'desc' => __('Let visitors print this PDF, or stop them.', 'pdf-poster'),
					'setting' => __('Enable Printing', 'pdf-poster'),
					'values' => $bool,
					'pro' => false,
				),
				array(
					'key' => 'download_btn',
					'label' => __('Download button', 'pdf-poster'),
					'desc' => __('Show or hide the Download button above this PDF.', 'pdf-poster'),
					'setting' => __('Download Button', 'pdf-poster'),
					'values' => $bool,
					'pro' => false,
				),
				array(
					'key' => 'download_btn_text',
					'label' => __('Download button text', 'pdf-poster'),
					'desc' => __('The words on the Download button.', 'pdf-poster'),
					'setting' => __('Download Label', 'pdf-poster'),
					'values' => array(array(__('Get the PDF', 'pdf-poster'), __('Get the PDF', 'pdf-poster'))),
					'pro' => false,
				),
				array(
					'key' => 'fullscreen_btn',
					'label' => __('Fullscreen button', 'pdf-poster'),
					'desc' => __('Show or hide the Fullscreen button.', 'pdf-poster'),
					'setting' => __('Fullscreen Button', 'pdf-poster'),
					'values' => $bool,
					'pro' => true,
				),
				array(
					'key' => 'fullscreen_btn_text',
					'label' => __('Fullscreen button text', 'pdf-poster'),
					'desc' => __('The words on the Fullscreen button.', 'pdf-poster'),
					'setting' => __('Fullscreen Label', 'pdf-poster'),
					'values' => array(array(__('Read full screen', 'pdf-poster'), __('Read full screen', 'pdf-poster'))),
					'pro' => false,
				),
				array(
					'key' => 'new_window',
					'label' => __('Fullscreen in new tab', 'pdf-poster'),
					'desc' => __('Open the fullscreen view in a new browser tab.', 'pdf-poster'),
					'setting' => __('Open in New Tab', 'pdf-poster'),
					'values' => $bool,
					'pro' => true,
				),
				array(
					'key' => 'protect',
					'label' => __('Copy protection', 'pdf-poster'),
					'desc' => __('Block right-click and text selection on this PDF.', 'pdf-poster'),
					'setting' => __('Disable Context Menu', 'pdf-poster'),
					'values' => $bool,
					'pro' => true,
				),
				array(
					'key' => 'thumb_menu',
					'label' => __('Page thumbnails', 'pdf-poster'),
					'desc' => __('Show the side panel with small previews of each page.', 'pdf-poster'),
					'setting' => __('Enable Thumbnails', 'pdf-poster'),
					'values' => $bool,
					'pro' => true,
				),
			);
		}

		/** Shortcode generator, as one CSF field: [link | Generate] and [shortcode | Copy] as two joined boxes. */
		private function generator_field() {
			$html = '
			<div class="pdfp-qe-gen" id="pdfp-qe-gen">
				<div class="pdfp-qe-crow">
					<div class="pdfp-qe-group">
						<span class="dashicons dashicons-admin-links" aria-hidden="true"></span>
						<label class="screen-reader-text" for="pdfp-qe-url">' . esc_html__('PDF link', 'pdf-poster') . '</label>
						<input type="url" id="pdfp-qe-url" class="pdfp-qe-url" placeholder="https://example.com/brochure.pdf" autocomplete="off" spellcheck="false">
						<button type="button" class="button pdfp-qe-generate" id="pdfp-qe-generate">' . esc_html__('Generate', 'pdf-poster') . '</button>
					</div>
					<div class="pdfp-qe-group pdfp-qe-codebox">
						<label class="screen-reader-text" for="pdfp-qe-output">' . esc_html__('Your shortcode', 'pdf-poster') . '</label>
						<input type="text" id="pdfp-qe-output" class="pdfp-qe-output" value="[pdf_embed url=&quot;your_file_url&quot;]" spellcheck="false">
						<button type="button" class="button pdfp-qe-copy">' . esc_html__('Copy', 'pdf-poster') . '</button>
					</div>
				</div>
				<p class="pdfp-qe-msg" id="pdfp-qe-msg" role="status" aria-live="polite"></p>
				<div class="csf-desc-text">' . esc_html__('Paste a link to your PDF and press Generate.', 'pdf-poster') . '</div>
				<div class="pdfp-qe-links">
					<button type="button" class="pdfp-qe-link pdfp-qe-media" id="pdfp-qe-media">' . esc_html__('Or choose from the Media Library', 'pdf-poster') . '</button>
					<button type="button" class="pdfp-qe-link pdfp-qe-open-modal"><span class="dashicons dashicons-admin-settings" aria-hidden="true"></span>' . esc_html__('Customize one PDF', 'pdf-poster') . '</button>
				</div>
			</div>';

			// A titled CSF field: CSF puts the title in the left column, like the settings below.
			return array(
				'type' => 'content',
				'title' => __('Shortcode Generator', 'pdf-poster'),
				'content' => $html,
			);
		}

		/** The "Customize one PDF" popup, printed once in the footer so it works from any tab. */
		public function render_modal() {
			$screen = function_exists('get_current_screen') ? get_current_screen() : null;

			if (!$screen || self::SCREEN !== $screen->id) {
				return;
			}

			$rows = '';

			foreach (self::attributes() as $attr) {
				$locked = $attr['pro'];
				$chips = '';

				foreach ($attr['values'] as $value) {
					$chips .= sprintf(
						'<button type="button" class="pdfp-qe-chip" data-key="%1$s" data-value="%2$s" aria-pressed="false"%3$s>%4$s</button>',
						esc_attr($attr['key']),
						esc_attr($value[0]),
						$locked ? ' disabled' : '',
						esc_html($value[1])
					);
				}

				$rows .= sprintf(
					'<div class="pdfp-qe-mrow%1$s"><div class="pdfp-qe-mtext"><strong>%2$s</strong>%3$s<span>%4$s</span><small>%5$s</small></div><div class="pdfp-qe-chips">%6$s</div></div>',
					$locked ? ' is-locked' : '',
					esc_html($attr['label']),
					$locked ? ' <a class="pdfp-qe-pro" href="' . esc_url(Utils::pricing_url()) . '">PRO</a>' : '',
					esc_html($attr['desc']),
					/* translators: %s: name of a setting on the Quick Embedder page */
					esc_html(sprintf(__('Replaces: %s', 'pdf-poster'), $attr['setting'])),
					$chips
				);
			}
			?>
			<div class="pdfp-qe-modal" id="pdfp-qe-modal" hidden>
				<div class="pdfp-qe-modal-box" role="dialog" aria-modal="true" aria-labelledby="pdfp-qe-modal-title">
					<div class="pdfp-qe-modal-head">
						<div>
							<h2 id="pdfp-qe-modal-title"><?php esc_html_e('Customize one PDF', 'pdf-poster'); ?></h2>
							<p><?php esc_html_e('These change only the PDF in this shortcode. Your other PDFs keep the page settings.', 'pdf-poster'); ?></p>
						</div>
						<button type="button" class="pdfp-qe-modal-x pdfp-qe-close" aria-label="<?php esc_attr_e('Close', 'pdf-poster'); ?>"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
					</div>
					<code class="pdfp-qe-modal-code" id="pdfp-qe-modal-code">[pdf_embed url="your_file_url"]</code>
					<div class="pdfp-qe-modal-body"><?php echo $rows; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part escaped above ?></div>
					<div class="pdfp-qe-modal-foot">
						<span><?php esc_html_e('Click a choice to add it. Click it again to remove it.', 'pdf-poster'); ?></span>
						<span class="pdfp-qe-modal-actions">
							<button type="button" class="button pdfp-qe-close"><?php esc_html_e('Done', 'pdf-poster'); ?></button>
							<button type="button" class="button button-primary pdfp-qe-copy"><?php esc_html_e('Copy', 'pdf-poster'); ?></button>
						</span>
					</div>
				</div>
			</div>
			<?php
		}

		public static function page_url() {
			return admin_url(self::PARENT . '&page=' . self::SLUG);
		}

		/** The free settings fields of one group. */
		private function fields($group) {
			if ('size' === $group) {
				return array(
					array(
						'id' => 'height',
						'title' => __('Viewer Height', 'pdf-poster'),
						'type' => 'dimensions',
						'default' => [
							'height' => '800',
							'unit' => 'px'
						],
						'width' => false,
						'desc' => __('Set the height of the PDF viewer.', 'pdf-poster')
					),
					array(
						'id' => 'width',
						'title' => __('Viewer Width', 'pdf-poster'),
						'type' => 'dimensions',
						'default' => [
							'width' => '100',
							'unit' => '%'
						],
						'height' => false,
						'desc' => __('Set the width of the PDF viewer.', 'pdf-poster')
					),
				);
			}

			if ('toolbar' === $group) {
				return array(
					array(
						'id' => 'show_filename',
						'title' => __('Display Filename', 'pdf-poster'),
						'type' => 'switcher',
						'desc' => __('Show the filename at the top of the viewer.', 'pdf-poster')
					),
					array(
						'id' => 'show_download_btn',
						'title' => __('Download Button', 'pdf-poster'),
						'type' => 'switcher',
						'desc' => __('Display a download button at the top of the viewer.', 'pdf-poster')
					),
					array(
						'id' => 'download_btn_text',
						'title' => __('Download Label', 'pdf-poster'),
						'type' => 'text',
						'default' => 'Download File',
						'desc' => __('Custom text for the download button.', 'pdf-poster'),
						'dependency' => array('show_download_btn', '==', '1')
					),
					array(
						'id' => 'view_fullscreen_btn',
						'title' => __('Fullscreen Button', 'pdf-poster'),
						'type' => 'switcher',
						'default' => true,
						'desc' => __('Display a fullscreen toggle button at the top of the viewer.', 'pdf-poster')
					),
				);
			}

			return array();
		}

		/** The Pro-only Quick Embedder settings, shown once as a locked list (free's pattern for Pro features). */
		private function pro_features() {
			return Utils::pro_feature_list(array(
				__('Viewer Theme (Light, Dark, Auto)', 'pdf-poster'),
				__('Enable Printing', 'pdf-poster'),
				__('Default Browser Viewer Support', 'pdf-poster'),
				__('Custom Fullscreen Label', 'pdf-poster'),
				__('Open Fullscreen in New Tab', 'pdf-poster'),
				__('Advanced Content Protection (Disable Right-Click)', 'pdf-poster'),
				__('Suppress Blocked Warning Alerts', 'pdf-poster'),
				__('Enable Thumbnails Navigation', 'pdf-poster'),
			));
		}
	}
}

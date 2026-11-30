<?php

namespace PDFPro\Admin;

use PDFPro\Helper\PDFP_Functions as Utils;

if (!defined('ABSPATH'))
	exit;

if (!class_exists('PDFPro\Admin\PDFP_SettingsTransfer')) {
	class PDFP_SettingsTransfer
	{
		const FORMAT = 'pdf-poster-settings';
		const NONCE = 'pdfp_settings_transfer';
		const NONCE_NEW = 'pdfp_settings_transfer_new';
		const BOX_ID = 'pdfp-settings-transfer';
		const MAX_BYTES = 512000;
		const HIDE_WELCOME_META = 'pdfp_hide_import_welcome';

		/** The public demo gallery, where every demo has a "Export This Design" button. */
		public static function demos_url()
		{
			return (string) apply_filters('pdfp_demos_url', 'http://demo-bplguins.local/demos/');
		}

		/** How many demos the gallery holds, as shown in the welcome popup. */
		public static function demos_count()
		{
			return (int) apply_filters('pdfp_demos_count', 212);
		}

		public function register()
		{
			add_action('admin_notices', array($this, 'notice'));

			if (!self::ui_enabled()) {
				return;
			}

			add_action('add_meta_boxes_pdfposter', array($this, 'add_box'));
			add_action('pdfp_edit_bar_tools', array($this, 'render_menu'));
			add_action('admin_enqueue_scripts', array($this, 'enqueue'));
			add_action('wp_ajax_pdfp_import_settings', array($this, 'ajax_import'));
			add_action('admin_post_pdfp_export_settings', array($this, 'export'));

			add_action('admin_footer-post-new.php', array($this, 'render_welcome'));
			add_action('wp_ajax_pdfp_hide_import_welcome', array($this, 'ajax_hide_welcome'));
		}

		/** Whether the Import / Export Design feature is shown. */
		public static function ui_enabled()
		{
			return (bool) apply_filters('pdfp_settings_transfer_ui', false);
		}

		/** Show the welcome popup on a new classic-editor PDF, unless this user turned it off. */
		private function welcome_wanted()
		{
			$screen = function_exists('get_current_screen') ? get_current_screen() : null;
			if (!$screen || 'pdfposter' !== $screen->post_type || 'add' !== $screen->action) {
				return false;
			}
			if (method_exists($screen, 'is_block_editor') && $screen->is_block_editor()) {
				return false;
			}
			if (get_user_meta(get_current_user_id(), self::HIDE_WELCOME_META, true)) {
				return false;
			}
			return (bool) apply_filters('pdfp_show_import_welcome', true);
		}

		public function render_welcome()
		{
			global $post;
			if (!$post || !$this->welcome_wanted() || !current_user_can('edit_post', $post->ID)) {
				return;
			}
			$count = number_format_i18n(self::demos_count());
			$skin = (bool) apply_filters('pdfp_admin_skin', true, 'edit');
			?>
			<div class="pdfp-welcome" id="pdfp-welcome" hidden>
				<div class="pdfp-welcome__backdrop" data-pdfp-welcome-close></div>
				<div class="pdfp-welcome__dialog pdfp-transfer" role="dialog" aria-modal="true" aria-labelledby="pdfp-welcome-title"
					aria-describedby="pdfp-welcome-lead" data-post="<?php echo esc_attr($post->ID); ?>"
					data-nonce="<?php echo esc_attr(wp_create_nonce(self::NONCE . $post->ID)); ?>">

					<button type="button" class="pdfp-welcome__close" data-pdfp-welcome-close
						aria-label="<?php esc_attr_e('Close', 'pdf-poster'); ?>">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
							stroke-linecap="round" aria-hidden="true" focusable="false">
							<path d="M6 6l12 12M18 6L6 18" />
						</svg>
					</button>

					<div class="pdfp-welcome__head">
						<span class="pdfp-welcome__eyebrow"><?php esc_html_e('New PDF', 'pdf-poster'); ?></span>
						<h2 class="pdfp-welcome__title" id="pdfp-welcome-title">
							<?php esc_html_e('Start with a ready-made design?', 'pdf-poster'); ?></h2>
						<p class="pdfp-welcome__lead" id="pdfp-welcome-lead">
							<?php
							/* translators: %s: number of demos, e.g. 212 */
							printf(esc_html__('No need to set everything up yourself. Pick one of our %s live demos and copy its look in three easy steps.', 'pdf-poster'), esc_html($count));
							?>
						</p>
					</div>

					<ol class="pdfp-welcome__steps">
						<li class="pdfp-welcome__step">
							<span class="pdfp-welcome__num" aria-hidden="true">1</span>
							<div>
								<strong><?php esc_html_e('Find a demo you like', 'pdf-poster'); ?></strong>
								<span>
									<?php
									/* translators: %s: number of demos */
									printf(esc_html__('Browse %s examples — menus, catalogues, reports, flipbooks and more.', 'pdf-poster'), esc_html($count));
									?>
								</span>
								<a class="pdfp-welcome__link" href="<?php echo esc_url(self::demos_url()); ?>" target="_blank"
									rel="noopener noreferrer">
									<?php
									/* translators: %s: number of demos */
									printf(esc_html__('Browse all %s demos', 'pdf-poster'), esc_html($count));
									?>
									<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
										stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
										<path d="M7 17L17 7" />
										<path d="M8 7h9v9" />
									</svg>
									<span class="screen-reader-text"><?php esc_html_e('(opens in a new tab)', 'pdf-poster'); ?></span>
								</a>
							</div>
						</li>
						<li class="pdfp-welcome__step">
							<span class="pdfp-welcome__num" aria-hidden="true">2</span>
							<div>
								<strong><?php esc_html_e('Click “Export This Design”', 'pdf-poster'); ?></strong>
								<span><?php esc_html_e('Every demo has this button. It saves one small file to your computer.', 'pdf-poster'); ?></span>
							</div>
						</li>
						<li class="pdfp-welcome__step">
							<span class="pdfp-welcome__num" aria-hidden="true">3</span>
							<div>
								<strong><?php esc_html_e('Bring that file here', 'pdf-poster'); ?></strong>
								<span><?php esc_html_e('Click “Import Design File” below and choose it. Your new PDF gets the same look, with the demo’s sample PDF so you see it straight away. Swap in your own PDF and change anything you like afterwards.', 'pdf-poster'); ?></span>
							</div>
						</li>
					</ol>

					<input type="file" accept=".json,application/json" class="pdfp-transfer__file" hidden>
					<input type="checkbox" class="pdfp-transfer__usepdf" checked hidden>
					<p class="pdfp-transfer__status" role="status" aria-live="polite"></p>

					<div class="pdfp-welcome__actions">
						<?php
						if (class_exists('PDFPro\Admin\PDFP_Templates') && PDFP_Templates::enabled()) {
							/* translators: %s: number of templates */
							echo PDFP_Templates::button('pdfp-welcome__btn pdfp-welcome__btn--wide', sprintf(__('Browse %s templates', 'pdf-poster'), $count)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button()
						}
						?>
						<button type="button"
							class="pdfp-welcome__btn pdfp-welcome__btn--primary pdfp-transfer__import"><?php esc_html_e('Import Design File', 'pdf-poster'); ?></button>
						<button type="button" class="pdfp-welcome__btn"
							data-pdfp-welcome-close><?php esc_html_e('Start from scratch', 'pdf-poster'); ?></button>
					</div>

					<div class="pdfp-welcome__foot">
						<label class="pdfp-welcome__hide">
							<input type="checkbox" class="pdfp-welcome__dismiss">
							<?php esc_html_e('Don’t show this again', 'pdf-poster'); ?>
						</label>
						<span class="pdfp-welcome__later">
							<?php
							echo $skin
								? esc_html__('You can import later from “Import / Export Design” at the top of the page.', 'pdf-poster')
								: esc_html__('You can import later from the “Import / Export Design” box.', 'pdf-poster');
							?>
						</span>
					</div>
				</div>
			</div>
			<?php
		}

		public function ajax_hide_welcome()
		{
			check_ajax_referer('pdfp_hide_import_welcome', 'nonce');
			if (!current_user_can('edit_posts')) {
				wp_send_json_error(null, 403);
			}
			update_user_meta(get_current_user_id(), self::HIDE_WELCOME_META, 1);
			wp_send_json_success();
		}

		public function add_box()
		{
			add_meta_box(self::BOX_ID, __('Import / Export Design', 'pdf-poster'), array($this, 'render_box'), 'pdfposter', 'side', 'high');
		}

		public function enqueue($hook)
		{
			if (!in_array($hook, array('post.php', 'post-new.php', 'edit.php'), true)) {
				return;
			}
			$screen = function_exists('get_current_screen') ? get_current_screen() : null;
			if (!$screen || 'pdfposter' !== $screen->post_type) {
				return;
			}

			$css = 'assets/admin/css/settings-transfer.css';
			$js = 'assets/admin/js/settings-transfer.js';
			wp_enqueue_style('pdfp-settings-transfer', PDFPRO_PLUGIN_DIR . $css, array(), PDFPRO_VER . '.' . (int) @filemtime(PDFPRO_PATH . $css));
			wp_enqueue_script('pdfp-settings-transfer', PDFPRO_PLUGIN_DIR . $js, array(), PDFPRO_VER . '.' . (int) @filemtime(PDFPRO_PATH . $js), true);
			wp_localize_script('pdfp-settings-transfer', 'pdfpSettingsTransfer', array(
				'ajaxUrl' => admin_url('admin-ajax.php'),
				'format' => self::FORMAT,
				'maxBytes' => self::MAX_BYTES,
				'hideWelcomeNonce' => wp_create_nonce('pdfp_hide_import_welcome'),
				'i18n' => array(
					'tooLarge' => __('That file is too large to be a design file.', 'pdf-poster'),
					'invalid' => __('This is not a valid design file.', 'pdf-poster'),
					'notOurs' => __('This is not a PDF Poster design file.', 'pdf-poster'),
					'confirm' => __('Replace this PDF\'s design with the one in the file? Unsaved changes on this screen will be lost.', 'pdf-poster'),
					'importing' => __('Importing…', 'pdf-poster'),
					'creating' => __('Creating your PDF…', 'pdf-poster'),
					'failed' => __('Import failed.', 'pdf-poster'),
					'retry' => __('Import failed. Please try again.', 'pdf-poster'),
					'done' => __('Imported — reloading…', 'pdf-poster'),
				),
			));
		}

		/** The side meta box (default placement). */
		public function render_box($post)
		{
			$this->render_panel($post);
		}

		/** The top-bar menu (admin skin placement). */
		public function render_menu($post)
		{
			if (!$post || 'pdfposter' !== $post->post_type) {
				return;
			}
			?>
			<div class="pdfp-transfer-menu">
				<button type="button" class="pdfp-transfer-menu__toggle" aria-expanded="false"
					aria-controls="pdfp-transfer-menu-panel">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
						stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
						<path d="M7 10l5 5 5-5" />
						<path d="M12 15V3" />
						<path d="M5 21h14" />
					</svg>
					<span><?php esc_html_e('Import / Export Design', 'pdf-poster'); ?></span>
					<svg class="pdfp-transfer-menu__chevron" width="12" height="12" viewBox="0 0 24 24" fill="none"
						stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"
						focusable="false">
						<path d="M6 9l6 6 6-6" />
					</svg>
				</button>
				<div class="pdfp-transfer-menu__panel" id="pdfp-transfer-menu-panel" hidden>
					<?php $this->render_panel($post, true); ?>
				</div>
			</div>
			<?php
		}

		/** One panel for both placements. */
		private function render_panel($post, $sectioned = false)
		{
			$meta = get_post_meta($post->ID, '_fpdf', true);
			$has_meta = is_array($meta) && $meta;
			$has_pdf = $has_meta && !empty($meta['source']);
			$export_url = wp_nonce_url(admin_url('admin-post.php?action=pdfp_export_settings&post=' . $post->ID), self::NONCE . $post->ID);
			?>
			<div class="pdfp-transfer" data-post="<?php echo esc_attr($post->ID); ?>"
				data-nonce="<?php echo esc_attr(wp_create_nonce(self::NONCE . $post->ID)); ?>">
				<div class="pdfp-transfer__section">
					<?php if ($sectioned) { ?>
						<span class="pdfp-transfer__heading"><?php esc_html_e('Import', 'pdf-poster'); ?></span>
					<?php } ?>
					<p class="pdfp-transfer__lead">
						<?php esc_html_e('Downloaded a design from a PDF Poster demo or another site? Import it to get the same look.', 'pdf-poster'); ?>
					</p>
					<input type="file" accept=".json,application/json" class="pdfp-transfer__file" hidden>
					<button type="button"
						class="button button-primary pdfp-transfer__import"><?php esc_html_e('Import Design File', 'pdf-poster'); ?></button>
					<label class="pdfp-transfer__pdf">
						<input type="checkbox" class="pdfp-transfer__usepdf" <?php checked(!$has_pdf); ?>>
						<?php esc_html_e('Also use the PDF from the file', 'pdf-poster'); ?>
					</label>
					<p class="pdfp-transfer__status" role="status" aria-live="polite"></p>
				</div>
				<div class="pdfp-transfer__section">
					<?php if ($sectioned) { ?>
						<span class="pdfp-transfer__heading"><?php esc_html_e('Export', 'pdf-poster'); ?></span>
					<?php } ?>
					<?php if ($has_meta) { ?>
						<a class="button pdfp-transfer__export"
							href="<?php echo esc_url($export_url); ?>"><?php esc_html_e('Export this design', 'pdf-poster'); ?></a>
						<p class="description pdfp-transfer__note">
							<?php esc_html_e('Exports the design as last saved. Press Update first to include recent changes.', 'pdf-poster'); ?>
						</p>
					<?php } else { ?>
						<p class="description pdfp-transfer__note">
							<?php esc_html_e('Save this PDF first, then you can export its design.', 'pdf-poster'); ?></p>
					<?php } ?>
				</div>
			</div>
			<?php
		}

		/** Field id => field definition, for every field the metabox registers. */
		private function fields()
		{
			$out = array();
			if (!class_exists('\CSF') || empty(\CSF::$args['sections']['_fpdf'])) {
				return $out;
			}
			$walk = function ($fields) use (&$walk, &$out) {
				foreach ((array) $fields as $f) {
					if (!empty($f['fields']))
						$walk($f['fields']);
					if (empty($f['id']) || empty($f['type']))
						continue;
					if (in_array($f['type'], array('content', 'heading', 'subheading', 'notice', 'callback', 'submessage', 'gallery'), true))
						continue;
					if ('device_preview' === $f['id'] || 0 === strpos($f['id'], 'pdfp_autothumb'))
						continue;
					$out[$f['id']] = $f;
				}
			};
			foreach (\CSF::$args['sections']['_fpdf'] as $section) {
				$walk($section['fields'] ?? array());
			}
			return $out;
		}

		private static function num($v)
		{
			return (is_numeric($v) || '' === $v) ? $v : null;
		}

		private static function unit($v, $allowed = array('px', '%', 'vh', 'vw', 'em', 'rem'))
		{
			return in_array($v, $allowed, true) ? $v : 'px';
		}

		/** One value, checked against its field type. null = rejected. */
		private function clean($field, $value)
		{
			$type = $field['type'];
			$options = isset($field['options']) && is_array($field['options']) ? array_map('strval', array_keys($field['options'])) : null;

			switch ($type) {
				case 'switcher':
					return (true === $value || 1 === $value || '1' === $value || 'true' === $value) ? '1' : '0';

				case 'button_set':
				case 'select':
				case 'image_select':
				case 'radio':
					if (is_array($value))
						return null;
					$value = (string) $value;
					return (null === $options || in_array($value, $options, true)) ? $value : null;

				case 'checkbox':
					if (!is_array($value))
						return null;
					$value = array_values(array_map('strval', $value));
					return null === $options ? array_map('sanitize_text_field', $value) : array_values(array_intersect($value, $options));

				case 'color':
					$value = trim((string) $value);
					if ('' === $value)
						return '';
					return preg_match('/^(#[0-9a-fA-F]{3,8}|rgba?\(\s*[\d.\s%,]+\)|transparent)$/', $value) ? $value : null;

				case 'number':
				case 'slider':
					return self::num(is_array($value) ? reset($value) : $value);

				case 'dimensions':
					if (!is_array($value))
						return null;
					$clean = array();
					foreach (array('width', 'height') as $k) {
						if (isset($value[$k]) && null !== self::num($value[$k]))
							$clean[$k] = $value[$k];
					}
					if (!$clean)
						return null;
					$clean['unit'] = self::unit($value['unit'] ?? 'px');
					return $clean;

				case 'spacing':
					if (!is_array($value))
						return null;
					$clean = array();
					foreach (array('top', 'right', 'bottom', 'left') as $k) {
						if (isset($value[$k]) && null !== self::num($value[$k]))
							$clean[$k] = $value[$k];
					}
					if (isset($value['unit']))
						$clean['unit'] = self::unit($value['unit']);
					return $clean ?: null;

				case 'upload':
					$url = is_array($value) ? ($value['url'] ?? '') : $value;
					return esc_url_raw((string) $url);

				case 'media':
					$url = esc_url_raw((string) (is_array($value) ? ($value['url'] ?? '') : $value));
					return '' === $url ? array() : array('url' => $url, 'id' => '', 'width' => '', 'height' => '', 'thumbnail' => $url, 'alt' => '', 'title' => '', 'description' => '');

				case 'code_editor':
					return current_user_can('unfiltered_html') ? wp_strip_all_tags((string) $value) : null;

				case 'text':
				case 'textarea':
				default:
					return is_scalar($value) ? sanitize_text_field((string) $value) : null;
			}
		}

		/** May the current user create PDF posters? */
		public static function can_create()
		{
			$type = get_post_type_object('pdfposter');
			return $type && current_user_can($type->cap->create_posts);
		}

		/** Markup attributes for a panel that imports into a new poster. */
		public static function new_import_attrs()
		{
			if (!self::ui_enabled() || !self::can_create()) {
				return '';
			}
			return sprintf(' data-post="0" data-nonce="%s"', esc_attr(wp_create_nonce(self::NONCE_NEW)));
		}

		public function ajax_import()
		{
			$post_id = isset($_POST['post']) ? absint($_POST['post']) : 0;
			$create = (0 === $post_id);
			$allowed = $create
				? (check_ajax_referer(self::NONCE_NEW, 'nonce', false) && self::can_create())
				: (check_ajax_referer(self::NONCE . $post_id, 'nonce', false) && current_user_can('edit_post', $post_id) && 'pdfposter' === get_post_type($post_id));
			if (!$allowed) {
				wp_send_json_error(array('message' => __('You are not allowed to change this poster.', 'pdf-poster')), 403);
			}
			$raw = isset($_POST['data']) ? wp_unslash($_POST['data']) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, every value is validated below.
			if (strlen((string) $raw) > self::MAX_BYTES) {
				wp_send_json_error(array('message' => __('That file is too large to be a design file.', 'pdf-poster')));
			}
			$data = json_decode((string) $raw, true);
			if (!is_array($data) || self::FORMAT !== ($data['format'] ?? '') || !is_array($data['settings'] ?? null)) {
				wp_send_json_error(array('message' => __('This is not a PDF Poster design file.', 'pdf-poster')));
			}

			$result = $this->apply($data, $post_id, !empty($_POST['use_pdf']) && '1' === $_POST['use_pdf']);
			if (is_wp_error($result)) {
				wp_send_json_error(array('message' => $result->get_error_message()));
			}

			wp_send_json_success($result);
		}

		/** Apply a validated design file to a poster (0 creates a new one). */
		public function apply(array $data, $post_id, $use_pdf)
		{
			if (self::FORMAT !== ($data['format'] ?? '') || !is_array($data['settings'] ?? null)) {
				return new \WP_Error('pdfp_import_format', __('This is not a PDF Poster design file.', 'pdf-poster'));
			}
			$post_id = absint($post_id);
			$create = (0 === $post_id);

			$fields = $this->fields();
			if (!$fields) {
				return new \WP_Error('pdfp_import_fields', __('The poster settings could not be loaded. Please reload the page and try again.', 'pdf-poster'));
			}

			$clean = array();
			$skipped = array();
			foreach ($data['settings'] as $key => $value) {
				if ('source' === $key)
					continue;
				if (!isset($fields[$key])) {
					$skipped[] = $key;
					continue;
				}
				$v = $this->clean($fields[$key], $value);
				if (null === $v) {
					$skipped[] = $key;
					continue;
				}
				$clean[$key] = $v;
			}

			if ($create) {
				$post_id = wp_insert_post(array(
					'post_type' => 'pdfposter',
					'post_status' => 'auto-draft',
					'post_title' => '',
				), true);
				if (is_wp_error($post_id) || !$post_id) {
					return new \WP_Error('pdfp_import_create', __('A new PDF could not be created. Please try again.', 'pdf-poster'));
				}
			}

			$meta = get_post_meta($post_id, '_fpdf', true);
			$meta = is_array($meta) ? $meta : array();
			$new = array_replace($meta, $clean);

			$source = esc_url_raw((string) ($data['source'] ?? ($data['settings']['source'] ?? '')));
			if ($source && ($use_pdf || empty($new['source']))) {
				$new['source'] = $source;
				unset($new['source_id']);
			}

			update_post_meta($post_id, '_fpdf', $new);

			$post = get_post($post_id);
			$update = array();
			$untitled = '' === trim($post->post_title) || 'auto-draft' === $post->post_status;
			if ($untitled && !empty($data['title']) && is_string($data['title'])) {
				$update['post_title'] = sanitize_text_field($data['title']);
			} elseif ($create) {
				$update['post_title'] = __('Imported PDF', 'pdf-poster');
			}
			if ('auto-draft' === $post->post_status) {
				$update['post_status'] = 'draft';
			}
			if ($update) {
				wp_update_post(array('ID' => $post_id) + $update);
			}

			return array(
				'post_id' => (int) $post_id,
				'applied' => count($clean),
				'skipped' => $skipped,
				'redirect' => add_query_arg(array('pdfp_imported' => 1), get_edit_post_link($post_id, 'raw')),
			);
		}

		public function notice()
		{
			if (!isset($_GET['pdfp_imported']) || 'pdfposter' !== get_post_type(absint($_GET['post'] ?? 0)))
				return; // phpcs:ignore WordPress.Security.NonceVerification
			$text = __('Imported successfully. Review it and press Save to publish.', 'pdf-poster');
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($text) . '</p></div>';
		}

		public function export()
		{
			$post_id = isset($_GET['post']) ? absint($_GET['post']) : 0;
			if (!$post_id || !current_user_can('edit_post', $post_id) || 'pdfposter' !== get_post_type($post_id)) {
				wp_die(esc_html__('You are not allowed to export this poster.', 'pdf-poster'), 403);
			}
			check_admin_referer(self::NONCE . $post_id);

			$meta = get_post_meta($post_id, '_fpdf', true);
			$meta = is_array($meta) ? $meta : array();
			$source = (string) ($meta['source'] ?? '');
			unset($meta['source_id'], $meta['device_preview']);

			$block = Utils::generate_pdf_poster_block($post_id);
			$attrs = $block['attrs'] ?? array();
			unset($attrs['uniqueId'], $attrs['posterId'], $attrs['coverPdfId']);

			$title = get_the_title($post_id);
			$payload = array(
				'format' => self::FORMAT,
				'version' => 1,
				'title' => $title,
				'source' => $source,
				'exported' => gmdate('c'),
				'settings' => $meta,
				'block' => $attrs,
			);

			nocache_headers();
			header('Content-Type: application/json; charset=utf-8');
			header('Content-Disposition: attachment; filename="pdf-poster-' . (sanitize_title($title) ?: $post_id) . '.json"');
			echo wp_json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
			exit;
		}
	}
}

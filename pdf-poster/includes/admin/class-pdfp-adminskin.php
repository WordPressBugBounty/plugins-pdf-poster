<?php

namespace PDFPro\Admin;

use PDFPro\Helper\PDFP_Functions as Utils;

if (!defined('ABSPATH')) {
	exit;
}

if (!class_exists('PDFPro\Admin\PDFP_AdminSkin')) {
	class PDFP_AdminSkin
	{
		const POST_TYPE = 'pdfposter';
		const SETTINGS_SCREEN = 'pdfposter_page_fpdf-settings';

		public function register()
		{
			if (!is_admin()) {
				return;
			}

			add_action('admin_menu', array($this, 'menu_icon'), 999);
			add_action('admin_enqueue_scripts', array($this, 'menu_icon_style'));

			add_filter('admin_body_class', array($this, 'body_class'));
			add_action('admin_enqueue_scripts', array($this, 'enqueue'), 100);

			add_action('admin_notices', array($this, 'render_list_header'), 1);

			add_action('add_meta_boxes_' . self::POST_TYPE, array($this, 'relocate_publish_box'), 100);
			add_action('edit_form_top', array($this, 'render_edit_bar'));

		}

		/** Menu icon */

		private static function menu_icon_enabled()
		{
			return (bool) apply_filters('pdfp_admin_skin', true, 'menu');
		}

		/** Swap the post type's menu icon for the plugin's real icon (the wp.org tile). */
		public function menu_icon()
		{
			global $menu;
			if (!self::menu_icon_enabled() || !is_array($menu)) {
				return;
			}
			$target = 'edit.php?post_type=' . self::POST_TYPE;
			foreach ($menu as $i => $item) {
				if (isset($item[2]) && $item[2] === $target) {
					$menu[$i][6] = PDFPRO_PLUGIN_DIR . 'assets/admin/img/menu-icon.svg';
					break;
				}
			}
		}

		/** Core dims <img> menu icons to 60% until hover. */
		public function menu_icon_style()
		{
			if (!self::menu_icon_enabled()) {
				return;
			}
			wp_register_style('pdfp-menu-icon', false, array(), PDFPRO_VER);
			wp_enqueue_style('pdfp-menu-icon');
			wp_add_inline_style(
				'pdfp-menu-icon',
				'#adminmenu #menu-posts-' . sanitize_html_class(self::POST_TYPE) . ' .wp-menu-image img{'
				. 'width:20px;height:20px;padding:7px 0 0;opacity:1;box-sizing:content-box}'
			);
		}

		/** The plugin icon, decorative (the name always sits beside it). */
		private static function brand_mark($class)
		{
			printf(
				'<img class="%s" src="%s" alt="" width="40" height="40" aria-hidden="true">',
				esc_attr($class),
				esc_url(PDFPRO_PLUGIN_DIR . 'assets/admin/img/pdf-poster-icon.svg')
			);
		}

		/** Which of our screens this is: 'list', 'edit', 'settings', or '' for none. */
		private function screen()
		{
			static $cached = null;

			if ($cached !== null) {
				return $cached;
			}

			if (!function_exists('get_current_screen')) {
				return '';
			}

			$screen = get_current_screen();

			if (!$screen) {
				return '';
			}

			$which = '';

			if ($screen->id === self::SETTINGS_SCREEN || $screen->id === PDFP_Quick_Embedder::SCREEN) {
				$which = 'settings';
			} elseif ($screen->post_type === self::POST_TYPE && $screen->base === 'edit') {
				$which = 'list';
			} elseif ($screen->post_type === self::POST_TYPE && $screen->base === 'post' && !$screen->is_block_editor()) {
				$which = 'edit';
			}

			if ($which && !apply_filters('pdfp_admin_skin', true, $which)) {
				$which = '';
			}

			if ($screen) {
				$cached = $which;
			}

			return $which;
		}

		public function body_class($classes)
		{
			$which = $this->screen();

			if (!$which) {
				return $classes;
			}

			$classes .= ' pdfp-skin pdfp-skin-' . $which . ' ';
			if ('list' === $which && $this->library_is_empty()) {
				$classes .= ' pdfp-list-empty ';
			}
			return $classes;
		}

		/** Check whether the PDF list is empty. */
		private function library_is_empty()
		{
			static $empty = null;
			if (null !== $empty) {
				return $empty;
			}
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view state
			$searching = !empty($_GET['s']);
			$status = isset($_GET['post_status']) ? sanitize_key(wp_unslash($_GET['post_status'])) : '';
			// phpcs:enable
			$empty = 'list' === $this->screen() && !$searching && ('' === $status || 'all' === $status) && 0 === self::post_count();
			return $empty;
		}

		public function enqueue()
		{
			if (!$this->screen()) {
				return;
			}

			$css = 'assets/admin/css/admin-skin.css';

			wp_enqueue_style(
				'pdfp-admin-skin',
				PDFPRO_PLUGIN_DIR . $css,
				array(),
				PDFPRO_VER
			);

			if ('edit' === $this->screen()) {
				$js = 'assets/admin/js/source-field.js';
				wp_enqueue_script('pdfp-source-field', PDFPRO_PLUGIN_DIR . $js, array('jquery'), PDFPRO_VER, true);
				wp_localize_script('pdfp-source-field', 'pdfpSource', array(
					'cloudUrl' => admin_url('edit.php?post_type=' . self::POST_TYPE . '&page=fpdf-settings#tab=cloud-api'),
					'i18n' => array(
						'chooseTitle' => __('Choose a PDF', 'pdf-poster'),
						'chooseSub' => __('Upload or pick one from your Media Library.', 'pdf-poster'),
						'pickBtn' => __('Choose PDF', 'pdf-poster'),
						'linkPlaceholder' => __('Or paste a link to a PDF', 'pdf-poster'),
						'linkLabel' => __('Link to a PDF', 'pdf-poster'),
						'useLink' => __('Use link', 'pdf-poster'),
						'badLink' => __('Paste a full link that starts with http:// or https://', 'pdf-poster'),
						'notPdfLink' => __('That link is not a PDF. Paste a link that ends in .pdf, or a Google Drive or Dropbox link.', 'pdf-poster'),
						'notPdf' => __('That file is not a PDF. Choose a PDF file.', 'pdf-poster'),
						'alsoFrom' => __('Also from', 'pdf-poster'),
						'setupHint' => __('Not connected yet: opens Settings → Cloud API', 'pdf-poster'),
						'yourPdf' => __('Your PDF', 'pdf-poster'),
						'fromLibrary' => __('From your Media Library', 'pdf-poster'),
						'fromDrive' => __('From Google Drive', 'pdf-poster'),
						'fromDropbox' => __('From Dropbox', 'pdf-poster'),
						'fromLink' => __('From a link', 'pdf-poster'),
						'driveFile' => __('Google Drive file', 'pdf-poster'),
						'openPdf' => __('Open PDF', 'pdf-poster'),
						'newTab' => __('(opens in a new tab)', 'pdf-poster'),
						'replace' => __('Replace', 'pdf-poster'),
						'remove' => __('Remove', 'pdf-poster'),
					),
				));
			}
		}

		/** The 24x24 stroked icon used by the bars. */
		private static function icon($paths, $size = 18, $width = '1.8')
		{
			printf(
				'<svg width="%1$s" height="%1$s" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="%2$s"'
				. ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%3$s</svg>',
				esc_attr($size),
				esc_attr($width),
				wp_kses($paths, array(
					'path' => array('d' => array()),
					'circle' => array('cx' => array(), 'cy' => array(), 'r' => array()),
					'rect' => array('x' => array(), 'y' => array(), 'width' => array(), 'height' => array(), 'rx' => array()),
				))
			);
		}

		/** List screen */

		private static function post_count()
		{
			$counts = wp_count_posts(self::POST_TYPE);
			$total = 0;

			foreach (array('publish', 'future', 'draft', 'pending', 'private') as $status) {
				$total += isset($counts->$status) ? (int) $counts->$status : 0;
			}

			return $total;
		}

		/** The action bar. */
		public function render_list_header()
		{
			if ($this->screen() !== 'list') {
				return;
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- redisplaying a search term
			$search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
			$empty = $this->library_is_empty();
			?>
			<div class="pdfp-bar">
				<?php self::brand_mark('pdfp-bar__logo'); ?>
				<div class="pdfp-bar__id">
					<span class="pdfp-bar__eyebrow"><?php esc_html_e('PDF Poster', 'pdf-poster'); ?></span>
					<h1 class="pdfp-bar__title"><?php esc_html_e('All PDFs', 'pdf-poster'); ?></h1>
				</div>

				<form class="pdfp-bar__search" method="get" action="<?php echo esc_url(admin_url('edit.php')); ?>" role="search">
					<input type="hidden" name="post_type" value="<?php echo esc_attr(self::POST_TYPE); ?>">
					<label class="screen-reader-text" for="pdfp-bar-search"><?php esc_html_e('Search PDFs', 'pdf-poster'); ?></label>
					<?php self::icon('<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>', 16); ?>
					<input type="search" id="pdfp-bar-search" name="s" value="<?php echo esc_attr($search); ?>"
						placeholder="<?php esc_attr_e('Search PDFs', 'pdf-poster'); ?>">
				</form>

				<?php
				if (class_exists('PDFPro\Admin\PDFP_Templates')) {
					echo PDFP_Templates::button('pdfp-bar__btn'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button()
				}
				?>
				<a class="pdfp-bar__btn pdfp-bar__btn--pop"
					href="<?php echo esc_url(admin_url('post-new.php?post_type=' . self::POST_TYPE)); ?>">
					<?php self::icon('<path d="M12 5v14"/><path d="M5 12h14"/>', 16, '2.4'); ?>
					<?php esc_html_e('Add New PDF', 'pdf-poster'); ?>
				</a>
			</div>

			<?php
			if ($empty) {
				$this->render_empty_library();
				return;
			}
			?>

			<?php
		}

		/** The welcome card shown when there are no PDFs yet. */
		private function render_empty_library()
		{
			$new_url = admin_url('post-new.php?post_type=' . self::POST_TYPE);
			$templates = class_exists('PDFPro\Admin\PDFP_Templates') && PDFP_Templates::enabled();
			$count = $templates ? number_format_i18n(PDFP_Templates::count()) : '';
			$counts = wp_count_posts(self::POST_TYPE);
			$trashed = isset($counts->trash) ? (int) $counts->trash : 0;
			$trash_url = admin_url('edit.php?post_status=trash&post_type=' . self::POST_TYPE);
			$ways = array(
				__('Default viewer', 'pdf-poster'),
				__('FlipBook', 'pdf-poster'),
				__('Scroll', 'pdf-poster'),
				__('Slider', 'pdf-poster'),
				__('Popup', 'pdf-poster'),
			);
			?>
			<div class="pdfp-empty">
				<div class="pdfp-empty__hero">
					<?php self::brand_mark('pdfp-empty__logo'); ?>
					<h2 class="pdfp-empty__title"><?php esc_html_e('Add your first PDF', 'pdf-poster'); ?></h2>
					<p class="pdfp-empty__note">
						<?php
						if ($templates) {
							/* translators: %s: number of templates, e.g. 212 */
							printf(esc_html__('Add a new PDF and set it up your way, or start from one of our %s ready-made templates.', 'pdf-poster'), esc_html($count));
						} else {
							esc_html_e('Show any PDF on your site as a clean viewer, a flipbook or a popup. It takes about a minute.', 'pdf-poster');
						}
						?>
					</p>

					<div class="pdfp-empty__actions">
						<a class="pdfp-empty__cta" href="<?php echo esc_url($new_url); ?>">
							<?php self::icon('<path d="M12 5v14"/><path d="M5 12h14"/>', 18, '2.4'); ?>
							<?php esc_html_e('Add New PDF', 'pdf-poster'); ?>
						</a>
						<?php
						if ($templates) {
							/* translators: %s: number of templates */
							echo PDFP_Templates::button('pdfp-empty__ghost', sprintf(__('Browse %s templates', 'pdf-poster'), $count)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button()
						}
						?>
					</div>

					<div class="pdfp-empty__ways">
						<span class="pdfp-empty__ways-label"><?php esc_html_e('Ways to show it:', 'pdf-poster'); ?></span>
						<?php foreach ($ways as $way) { ?>
							<span class="pdfp-empty__way"><?php echo esc_html($way); ?></span>
						<?php } ?>
					</div>
				</div>

				<?php if ($trashed) { ?>
					<p class="pdfp-empty__foot">
						<?php
						/* translators: %s: number of PDFs in the Trash */
						printf(esc_html(_n('You have %s PDF in the Trash.', 'You have %s PDFs in the Trash.', $trashed, 'pdf-poster')), esc_html(number_format_i18n($trashed)));
						?>
						<a href="<?php echo esc_url($trash_url); ?>"><?php esc_html_e('Open the Trash', 'pdf-poster'); ?></a>
					</p>
				<?php } ?>
			</div>
			<?php
		}

		/** Remove core's Publish box; the top bar draws it instead. */
		public function relocate_publish_box()
		{
			if ($this->screen() !== 'edit') {
				return;
			}

			remove_meta_box('submitdiv', self::POST_TYPE, 'side');
		}

		/** The bar above the form. */
		public function render_edit_bar($post)
		{
			if ($this->screen() !== 'edit' || !($post instanceof \WP_Post)) {
				return;
			}

			if (!function_exists('post_submit_meta_box')) {
				require_once ABSPATH . 'wp-admin/includes/meta-boxes.php';
			}

			$is_new = ($post->post_status === 'auto-draft');
			?>
			<div class="pdfp-bar pdfp-bar--edit">
				<?php self::brand_mark('pdfp-bar__logo'); ?>
				<div class="pdfp-bar__id">
					<span class="pdfp-bar__eyebrow"><?php esc_html_e('PDF Poster', 'pdf-poster'); ?></span>
					<h1 class="pdfp-bar__title">
						<?php echo $is_new ? esc_html__('Add New PDF', 'pdf-poster') : esc_html__('Edit PDF', 'pdf-poster'); ?></h1>
				</div>

				<?php
				do_action('pdfp_edit_bar_tools', $post);
				?>

				<div class="pdfp-bar__actions" id="submitdiv">
					<?php post_submit_meta_box($post); ?>
				</div>
			</div>
			<?php
		}
	}
}

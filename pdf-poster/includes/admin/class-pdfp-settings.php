<?php

namespace PDFPro\Admin;

use PDFPro\Helper\PDFP_Functions as Utils;

if (! defined('ABSPATH')) exit;

if ( ! class_exists( 'PDFPro\Admin\PDFP_Settings' ) ) {
	class PDFP_Settings {

	/*
	 * Legacy, unprefixed name kept on purpose: every existing site stores its PDF Poster settings
	 * under 'fpdf_option'. Renaming it would reset all settings on update, so it stays.
	 */
	private $option_prefix = 'fpdf_option';
	public function register() {
		add_action('init', array($this, 'init'), 0);
	}


	public function init() {
		if (class_exists('\CSF')) {
			\CSF::createOptions($this->option_prefix, array(
				'framework_title' => __('PDF Poster Settings', 'pdf-poster'),
				'menu_title'  => __('Settings', 'pdf-poster'),
				'menu_slug'   => 'fpdf-settings',
				'menu_type'   => 'submenu',
				'menu_parent' => 'edit.php?post_type=pdfposter',
				'theme' => 'light',
				'show_bar_menu' => false,
				'footer_text' => __('Thank you for using PDF Poster', 'pdf-poster'),
			));
			

			$this->gutenberg_integration();
			$this->performance();
			$this->analytics();
			$this->custom_css();
			$this->preset();
			$this->cloud_api();
		}
	}

	public function gutenberg_integration() {
		\CSF::createSection($this->option_prefix, array(
			'title' => __('Shortcode', 'pdf-poster'),
			'fields' => array(
				array(
					'id' => 'pdfp_gutenberg_enable',
					'type' => 'switcher',
					'title' => __('Gutenberg Integration', 'pdf-poster'),
					'desc' => __('Enable the PDF Poster block and shortcode generator in the Gutenberg editor.', 'pdf-poster'),
					'default' => get_option('pdfp_gutenberg_enable', false)
				)
			)
		));
	}

	/** Performance -- how viewers load, site-wide. */
	public function performance() {
		\CSF::createSection($this->option_prefix, array(
			'title' => __('Performance', 'pdf-poster'),
			'fields' => array(
				array(
					'id' => 'pdfp_lazy_loading',
					'type' => 'switcher',
					'title' => __('Lazy Loading', 'pdf-poster'),
					'default' => true,
					'desc' => __('Load each viewer only when it is about to scroll into view or its popup is opened. Pages with many PDFs open faster and use less data. When off, viewers on the page load as soon as it opens; popups still load when opened.', 'pdf-poster'),
				),
				array(
					'id' => 'pdfp_remote_hosts',
					'type' => 'textarea',
					'title' => __('Allowed Remote PDF Sites', 'pdf-poster'),
					'attributes' => array('rows' => 5, 'placeholder' => 'files.example.com'),
					'sanitize' => function ($value) {
						return implode("\n", \PDFPro\Rest\PDFP_RemoteProxy::parse_hosts($value));
					},
					'desc' => __('One website per line. When another website blocks browsers from opening its PDF, PDF Poster can load it through your site instead, but only from the websites listed here. Websites your posts already used were added when you updated, and a website is added automatically when an Editor or Administrator publishes a PDF from it.', 'pdf-poster'),
				),
			)
		));
	}

	/** Analytics -- the site-wide counting switches. */
	public function analytics() {
		\CSF::createSection($this->option_prefix, array(
			'title' => __('Analytics', 'pdf-poster'),
			'fields' => array(
				array(
					'id' => 'pdfp_tracking_enable',
					'type' => 'switcher',
					'title' => __('Count Views & Downloads', 'pdf-poster'),
					'default' => true,
					'desc' => __('Record how often each PDF is opened and downloaded. Counting happens in the visitor\'s browser, so it keeps working behind a page cache. Today\'s figures appear on the PDF Posters list and beside each document.', 'pdf-poster'),
				),
				array(
					'id' => 'pdfp_tracking_exclude_editors',
					'type' => 'switcher',
					'title' => __('Exclude Logged-in Editors', 'pdf-poster'),
					'default' => true,
					'desc' => __('Do not count visits by users who can edit posts, so your own previews stay out of the numbers.', 'pdf-poster'),
					'dependency' => array('pdfp_tracking_enable', '==', '1'),
				),
				array(
					'id' => 'pdfp_tracking_respect_dnt',
					'type' => 'switcher',
					'title' => __('Respect "Do Not Track"', 'pdf-poster'),
					'default' => false,
					'desc' => __('Skip counting for visitors whose browser sends a Do Not Track header.', 'pdf-poster'),
					'dependency' => array('pdfp_tracking_enable', '==', '1'),
				),
				array(
					'type' => 'content',
					'content' => '<div class="pdfp-docs-notice"><div class="pdfp-docs-notice-content"><h4>'
						. esc_html__('What counts as a view', 'pdf-poster') . '</h4><p>'
						. esc_html__('A view is recorded once the viewer has actually rendered and been on screen for a second -- not on every page load. Repeat views by the same visitor are counted once per 30 minutes, and no IP address is ever stored.', 'pdf-poster')
						. '</p></div></div>',
				),
				array(
					'id' => 'pdfp_keep_history',
					'type' => 'switcher',
					'title' => __('Keep Earlier Days for PDF Poster Pro', 'pdf-poster'),
					'default' => false,
					'desc' => __('Off: keeps today’s data only and clears past days nightly. On: saves history locally for PDF Poster Pro (nothing is sent externally). Turning this off deletes saved history.', 'pdf-poster'),
					'dependency' => array('pdfp_tracking_enable', '==', '1'),
				),
			)
		));
	}

	/** Site-wide Custom CSS. */
	public function custom_css() {
		\CSF::createSection($this->option_prefix, array(
			'title' => __('Custom CSS', 'pdf-poster'),
			'fields' => array(
				array(
					'id' => 'custom_css',
					'type' => 'pdfp_code_editor',
					'title' => __('Custom CSS', 'pdf-poster'),
					'desc' => __('Add your custom CSS here to override the viewer styles. It is loaded on every page of your site, after the plugin stylesheet.', 'pdf-poster'),
					'settings' => array('mode' => 'css')
				)
			)
		));
	}

	/** Preset -- the site-wide defaults every new PDF Poster starts from. */
	public function preset() {
		\CSF::createSection($this->option_prefix, array(
			'title' => __('Preset', 'pdf-poster'),
			'fields' => array(
				array(
					'content' => __('These are the defaults for newly created PDF Posters. Existing posters are not changed.', 'pdf-poster'),
					'type' => 'heading'
				),
				array(
					'id' => 'preset_height',
					'title' => __('Viewer Height', 'pdf-poster'),
					'type' => 'dimensions',
					'width' => false,
					'desc' => __('Set the default height for preset viewers.', 'pdf-poster'),
					'default' => [
						'height' => 842,
						'unit' => 'px'
					]
				),
				array(
					'id' => 'preset_width',
					'title' => __('Viewer Width', 'pdf-poster'),
					'type' => 'dimensions',
					'height' => false,
					'desc' => __('Set the default width for preset viewers.', 'pdf-poster'),
					'default' => [
						'width' => '100',
						'unit' => '%'
					]
				),
				array(
					'id' => 'preset_print',
					'title' => __('Enable Printing', 'pdf-poster'),
					'type' => 'switcher',
					'default' => 0,
					'desc' => __('Allow visitors to print the PDF document.', 'pdf-poster')
				),
				array(
					'id' => 'preset_show_filename',
					'title' => __('Display Filename', 'pdf-poster'),
					'type' => 'switcher',
					'default' => true,
					'desc' => __('Show the filename at the top of the viewer.', 'pdf-poster')
				),
				array(
					'id' => 'preset_show_download_btn',
					'title' => __('Download Button', 'pdf-poster'),
					'type' => 'switcher',
					'default' => 0,
					'desc' => __('Display a download button at the top of the viewer.', 'pdf-poster')
				),
				array(
					'id' => 'preset_view_fullscreen_btn',
					'title' => __('Fullscreen Button', 'pdf-poster'),
					'type' => 'switcher',
					'default' => true,
					'desc' => __('Display a fullscreen toggle button at the top of the viewer.', 'pdf-poster')
				),
				array(
					'id' => 'preset_open_links_in_new_tab',
					'title' => __('Open PDF links in new tab', 'pdf-poster'),
					'type' => 'switcher',
					'default' => 0,
					'desc' => __('Open links clicked inside the PDF in a new browser tab, keeping your current page open.', 'pdf-poster')
				),
				array(
					'id' => 'preset_annotation_mode',
					'title' => __('Annotation Mode', 'pdf-poster'),
					'type' => 'switcher',
					'default' => 1,
					'desc' => __('Show notes, highlights, comments, and clickable links that are saved inside the PDF.', 'pdf-poster')
				),
				array(
					'id' => 'preset_keyboard_nav',
					'title' => __('Keyboard Navigation', 'pdf-poster'),
					'type' => 'switcher',
					'default' => 0,
					'desc' => __('Let visitors page through the document with the arrow keys.', 'pdf-poster')
				),
				array(
					'id' => 'preset_flipbook_sound',
					'title' => __('Page Flip Sound', 'pdf-poster'),
					'type' => 'switcher',
					'default' => true,
					'desc' => __('Play the page-turn sound in the FlipBook and Slider viewers.', 'pdf-poster')
				),
				array(
					'id' => 'preset_progressive_loading',
					'title' => __('Fast Loading (Progressive Rendering)', 'pdf-poster'),
					'type' => 'switcher',
					'default' => true,
					'desc' => __('Stream large PDFs so the first page appears sooner. Turn off only if your host mishandles range requests.', 'pdf-poster')
				),
				array(
					'id' => 'preset_default_browser',
					'title' => __('Google Doc Viewer', 'pdf-poster'),
					'type' => 'switcher',
					'default' => 0,
					'desc' => __('Enable Google Doc Viewer as a fallback (Recommended for Edge).', 'pdf-poster')
				),
				Utils::pro_feature_list(array(
					__('Download Button Label Default', 'pdf-poster'),
					__('Fullscreen Button Label Default', 'pdf-poster'),
					__('Reader Mode Default', 'pdf-poster'),
					__('Thumbnails & Auto-Open Sidebar Defaults', 'pdf-poster'),
					__('Content Protection Defaults (Right-Click, Warning Alerts)', 'pdf-poster'),
					__('Horizontal Scrollbar Default', 'pdf-poster'),
					__('Open Fullscreen in New Tab Default', 'pdf-poster'),
					__('Load Latest Document Version Default', 'pdf-poster'),
				)),
			)
		));
	}

	public function cloud_api() {
		\CSF::createSection($this->option_prefix, array(
			'title' => Utils::pdfp_pro_title(__('Cloud Integration', 'pdf-poster')),
			'fields' => array(
				Utils::pro_feature_list(array(
					__('Direct Dropbox Connectivity', 'pdf-poster'),
					__('Google Drive Cloud Picker', 'pdf-poster'),
					__('Premium Adobe PDF Embed API', 'pdf-poster'),
					__('Seamless External Hosting', 'pdf-poster'),
				)),
			)
		));
	}
}
}

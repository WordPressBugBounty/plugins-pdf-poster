<?php

namespace PDFPro\Admin;

if (!defined('ABSPATH'))
	exit;

if (!class_exists('PDFPro\Admin\PDFP_Privacy')) {
	/**
	 * Suggested privacy-policy text, shown under Settings › Privacy › Policy Guide.
	 *
	 * Facts it states, so they stay true when the code changes:
	 * - Stats table (`pdfposter_stats`): daily totals per document, no IP or user ID.
	 * - Rate limit: HMAC of the IP as a transient key, one minute (Rest\PDFP_Track::is_rate_limited()).
	 * - Duplicate check: salted hash of IP + User-Agent, salt rotates daily, kept up to 31 minutes
	 *   (Rest\PDFP_Track::DEDUPE['view'] + 60 s).
	 * - Watermark placeholders: returned to the visitor's own browser, never stored (Rest\PDFP_Visitor).
	 * - Google Docs Viewer and remote PDF copies: see "External services" in readme.txt.
	 */
	class PDFP_Privacy {

		public function register() {
			add_action('admin_init', array($this, 'add_policy_content'));
		}

		public function add_policy_content() {
			if (!function_exists('wp_add_privacy_policy_content')) {
				return;
			}

			$content = '<p class="privacy-policy-tutorial">'
				. esc_html__('PDF Poster keeps no personal data in its own database tables and sets no cookies for visitors. Copy the parts that apply to how you use it.', 'pdf-poster')
				. '</p>'
				. '<p><strong class="privacy-policy-tutorial">' . esc_html__('Suggested text:', 'pdf-poster') . ' </strong>'
				. esc_html__('When you open or download a PDF document on this site, we add it to a daily total for that document. To avoid counting the same visit twice and to stop abuse, a one-way hash of your IP address and browser is kept on our server for up to 31 minutes and then deleted. Your IP address itself is not stored, and no cookie is set.', 'pdf-poster')
				. '</p>'
				. '<p>'
				. esc_html__('If a document shows a watermark with your name, email address or IP address, these are read from your account or connection when the page loads and drawn over the document in your browser. They are not stored.', 'pdf-poster')
				. '</p>'
				. '<p>'
				. sprintf(
					/* translators: %s: link to Google's privacy policy */
					esc_html__('Some PDF documents hosted on other websites are shown through Google Docs Viewer. Your browser then sends the document\'s address and your IP address to Google, whose privacy policy is at %s.', 'pdf-poster'),
					'<a href="' . esc_url('https://policies.google.com/privacy') . '">policies.google.com/privacy</a>'
				)
				. '</p>'
				. '<p>'
				. esc_html__('When a PDF document hosted on another website cannot be loaded directly, our server downloads a copy and serves it from this site. That website sees our server\'s address, not yours.', 'pdf-poster')
				. '</p>';

			wp_add_privacy_policy_content('PDF Poster', wp_kses_post($content));
		}
	}
}

<?php

namespace PDFPro\Admin;

if (!defined('ABSPATH'))
	exit;

if (!class_exists('PDFPro\Admin\PDFP_SettingsTransfer')) {
	/**
	 * Applies a design (settings + PDF) to a PDF Poster after validating every value.
	 * Used by template import (PDFP_Templates::ajax_import); there is no file import/export UI.
	 */
	class PDFP_SettingsTransfer
	{
		/** The design-file format apply() accepts. Template import (PDFP_Templates) builds its data in this format. */
		const FORMAT = 'pdf-poster-settings';

		public function register() {
			// Shown after a template import redirects to the new poster.
			add_action('admin_notices', array($this, 'notice'));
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
				case 'pdfp_code_editor':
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
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag from our own redirect; no data is changed.
			$flag = sanitize_key(wp_unslash($_GET['pdfp_imported'] ?? ''));
			if ('' === $flag || 'pdfposter' !== get_post_type()) {
				return;
			}
			if ('no-pdf' === $flag) {
				$text = __('The design was imported, but its sample PDF could not be downloaded. Add your own PDF, then press Save to publish.', 'pdf-poster');
				echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html($text) . '</p></div>';
				return;
			}
			$text = __('Imported successfully. Review it and press Save to publish.', 'pdf-poster');
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($text) . '</p></div>';
		}
	}
}

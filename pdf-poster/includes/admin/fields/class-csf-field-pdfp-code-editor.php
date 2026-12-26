<?php
/**
 * Codestar field "pdfp_code_editor": the Custom CSS editor (Settings › Custom CSS and each poster's Custom CSS).
 *
 * It replaces Codestar's own `code_editor` field, which loaded CodeMirror from jsDelivr and is removed from the
 * bundled framework (vendor/codestar-framework/CHANGES.md). This one uses WordPress core's CodeMirror through
 * wp_enqueue_code_editor(), so nothing loads from a CDN. The saved value is the same plain string as before,
 * under the same field ID, so existing Custom CSS keeps working unchanged.
 *
 * The class name follows Codestar's rule (CSF_Field_<type>); "pdfp_" keeps it from clashing with other plugins.
 */

if (!defined('ABSPATH')) {
	exit;
}

if (!class_exists('CSF_Field_pdfp_code_editor') && class_exists('CSF_Fields')) {
	class CSF_Field_pdfp_code_editor extends CSF_Fields
	{
		/** Codestar's old `mode` values => the MIME types wp_enqueue_code_editor() expects. */
		const MODES = array(
			'css' => 'text/css',
			'javascript' => 'text/javascript',
			'htmlmixed' => 'text/html',
		);

		public function __construct($field, $value = '', $unique = '', $where = '', $parent = '')
		{
			parent::__construct($field, $value, $unique, $where, $parent);
		}

		/** The MIME type for this field, from its `settings.mode` (CSS by default, as before). */
		private function type()
		{
			$mode = isset($this->field['settings']['mode']) ? (string) $this->field['settings']['mode'] : 'css';
			return isset(self::MODES[$mode]) ? self::MODES[$mode] : 'text/css';
		}

		public function render()
		{
			$value = is_scalar($this->value) ? (string) $this->value : '';

			echo wp_kses($this->field_before(), CSF::allowed_html());
			echo wp_kses(
				'<textarea name="' . esc_attr($this->field_name()) . '" class="pdfp-code-editor" rows="12" data-pdfp-code-type="' . esc_attr($this->type()) . '"' . $this->field_attributes() . '>' . esc_textarea($value) . '</textarea>',
				CSF::allowed_html()
			);
			echo wp_kses($this->field_after(), CSF::allowed_html());
		}

		/** Called by Codestar on the screens that show this field. */
		public function enqueue()
		{
			// Same editor settings as the old field: 2-space indent, line numbers. Returns false when the user
			// turned syntax highlighting off in their profile; the field is then a plain textarea, as in core.
			$settings = wp_enqueue_code_editor(array(
				'type' => $this->type(),
				'codemirror' => array(
					'indentUnit' => 2,
					'tabSize' => 2,
					'indentWithTabs' => false,
				),
			));
			if (false === $settings || wp_script_is('pdfp-code-editor', 'enqueued')) {
				return;
			}

			wp_enqueue_script('pdfp-code-editor', PDFPRO_PLUGIN_DIR . 'assets/admin/js/code-editor.js', array('jquery', 'code-editor'), PDFPRO_VER, true);
			wp_add_inline_script('pdfp-code-editor', 'window.pdfpCodeEditor = ' . wp_json_encode($settings) . ';', 'before');
		}
	}
}

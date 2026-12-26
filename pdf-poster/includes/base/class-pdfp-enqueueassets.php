<?php

namespace PDFPro\Base;

use PDFPro\Helper\PDFP_Functions as Utils;

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! class_exists( 'PDFPro\Base\PDFP_EnqueueAssets' ) ) {
    class PDFP_EnqueueAssets {

    public function register() {
        add_action("wp_enqueue_scripts", [$this, 'publicAssets']);
        add_action('admin_enqueue_scripts', [$this, 'adminAssets']);
        add_action('elementor/frontend/after_enqueue_scripts', [$this, 'publicAssets']);
        add_action('elementor/preview/enqueue_scripts', [$this, 'publicAssets']);
        add_action('wp_enqueue_media', [$this, 'pdfp_media_button_js_file']);
        add_action('script_loader_tag', [$this, 'script_loader_tag'], 10, 3);
        add_action('init', [$this, 'init']);
        add_action('enqueue_block_assets', [$this, 'blockAssets']);
        add_action('enqueue_block_editor_assets', [$this, 'blockEditorAssets']);
    }

    /** inti action */
    public function init() {
        if (file_exists(PDFPRO_PATH . 'assets/dflip/js/dflip.min.js')) {
            wp_register_script('pdfp-dflip', PDFPRO_PLUGIN_DIR . 'assets/dflip/js/dflip.min.js', array('jquery'), PDFPRO_VER, true);
            wp_add_inline_script('pdfp-dflip', 'window.dFlipLocation = "' . PDFPRO_PLUGIN_DIR . 'assets/dflip/";', 'before');
            wp_register_style('pdfp-dflip-style', PDFPRO_PLUGIN_DIR . 'assets/dflip/css/dflip.min.css', array(), PDFPRO_VER);
        }

        self::register_public_assets();
    }

    /** Register (never enqueue) the viewer handles. */
    public static function register_public_assets() {
        if (wp_script_is('pdfp-public', 'registered')) {
            return;
        }

        wp_register_style('pdfp-public',  PDFPRO_PLUGIN_DIR . 'build/public.css', array(), PDFPRO_VER);
        wp_register_script('pdfp-public', PDFPRO_PLUGIN_DIR . 'build/public.js', array('jquery'), PDFPRO_VER, true);
        wp_register_script('pdfp-pdfposter-view-script', PDFPRO_PLUGIN_DIR . 'build/blocks/pdf-poster/view.js', array('react', 'react-dom', 'jquery'), PDFPRO_VER, true);

        $localize_data = [
            'dir' => PDFPRO_PLUGIN_DIR,
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'isPipe' => false,
            'is_rtl' => is_rtl(),
            'hasFlipbookEngine' => Utils::pdfp_has_flipbook_engine(),
            'canEdit' => current_user_can('edit_posts'),
            'trackUrl' => rest_url('pdfp/v1/track'),
            'track' => Utils::pdfp_tracking_enabled(),
            'visitorUrl' => add_query_arg(array(
                'action' => \PDFPro\Rest\PDFP_Visitor::ACTION,
                'nonce' => wp_create_nonce(\PDFPro\Rest\PDFP_Visitor::NONCE),
            ), admin_url('admin-ajax.php')),
            'lazyLoad' => Utils::pdfp_lazy_loading_enabled(),
            'i18n' => [
                'loadingPdf' => __('Loading PDF...', 'pdf-poster'),
            ],
        ];

        if (Utils::pdfp_has_flipbook_engine()) {
            $localize_data['dflipAssetsUrl'] = PDFPRO_PLUGIN_DIR . 'assets/dflip/';
        }

        wp_localize_script('pdfp-public', 'pdfp', $localize_data);
        wp_localize_script('pdfp-pdfposter-view-script', 'pdfp', $localize_data);
    }

    /** Enqueue everything the front-end viewer needs. */
    public static function enqueue_viewer_assets() {
        self::register_public_assets();

        wp_enqueue_style('pdfp-public');
        wp_enqueue_script('pdfp-public');
        wp_enqueue_script('pdfp-pdfposter-view-script');
    }

    /**
     * Front end: register the viewer handles everywhere, load them only where a viewer is.
     * The block loads pdfp-public through block.json; the shortcodes, Elementor and WPBakery
     * call enqueue_viewer_assets() when they render. A post that already holds a viewer gets
     * the stylesheet here, in the head, so it does not arrive late in the footer.
     */
    public function publicAssets() {
        self::register_public_assets();

        if (self::singular_has_viewer()) {
            wp_enqueue_style('pdfp-public');
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $is_elementor_preview = isset($_GET['elementor-preview']) || (isset($_REQUEST['action']) && 'elementor_ajax' === sanitize_key(wp_unslash($_REQUEST['action']))) || did_action('elementor/frontend/after_enqueue_scripts') || did_action('elementor/preview/enqueue_scripts');

        if ($is_elementor_preview) {
            self::enqueue_viewer_assets();
        }
    }

    /** Does the post being viewed contain a PDF Poster block or shortcode? */
    private static function singular_has_viewer() {
        if (!is_singular()) {
            return false;
        }
        $post = get_queried_object();
        if (!$post instanceof \WP_Post || '' === $post->post_content) {
            return false;
        }
        if (has_block('pdfp/pdfposter', $post) || has_block('pdfp/selector', $post)) {
            return true;
        }
        foreach (array('pdf', 'raw_pdf', 'pdf_embed') as $tag) {
            if (has_shortcode($post->post_content, $tag)) {
                return true;
            }
        }
        return false;
    }

    public function script_loader_tag($tag, $handle, $src) {
        return $tag;
    }

    /** Is this one of PDF Poster's own admin screens (its list, editor, settings or any page under its menu)? */
    public static function is_plugin_screen($hook = '') {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if ($screen && 'pdfposter' === $screen->post_type) {
            return true;
        }

        $id = $screen ? (string) $screen->id : (string) $hook;
        return false !== strpos($id, 'pdf-poster') || false !== strpos($id, 'pdfposter') || false !== strpos($id, 'fpdf');
    }

    /** enqueue admin assets -- only on PDF Poster's own screens, never site-wide. */
    function adminAssets($hook) {
        if (!self::is_plugin_screen($hook)) {
            return;
        }

        // The flipbook engine is only needed where a poster is edited (its live preview).
        $screen = get_current_screen();
        if ($screen && 'post' === $screen->base && Utils::pdfp_has_flipbook_engine()) {
            wp_enqueue_script('pdfp-dflip');
            wp_enqueue_style('pdfp-dflip-style');
        }

        wp_enqueue_script('pdfp-admin', PDFPRO_PLUGIN_DIR . 'build/admin.js', array('jquery'), PDFPRO_VER, true);
        wp_enqueue_style('pdfp-admin', PDFPRO_PLUGIN_DIR . 'build/admin.css', array(), PDFPRO_VER);

        $pdfpAdmin = array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'isPipe' => false,
            'hasFlipbookEngine' => Utils::pdfp_has_flipbook_engine()
        );

        wp_localize_script('pdfp-admin', 'pdfpAdmin', $pdfpAdmin);
    }

    /** Block editor (any post type the block can be added to): the flipbook preview needs the engine. */
    public function blockEditorAssets() {
        if (Utils::pdfp_has_flipbook_engine()) {
            wp_enqueue_script('pdfp-dflip');
        }
    }

    public function blockAssets() {
        if (is_admin() && Utils::pdfp_has_flipbook_engine()) {
            wp_enqueue_style('pdfp-dflip-style');
        }
    }

    public function pdfp_media_button_js_file() {
        wp_enqueue_script('pdfp-direct', PDFPRO_PLUGIN_DIR . 'assets/admin/js/pdf_button.js', array('jquery'), PDFPRO_VER, true);
    }
}
}

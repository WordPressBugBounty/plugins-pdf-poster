<?php
/** WPBakery Page Builder (js_composer) integration. */

namespace PDFPro\Integrations;

use PDFPro\Base\PDFP_EnqueueAssets;

if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'PDFPro\Integrations\PDFP_WPBakery' ) ) {
    class PDFP_WPBakery {

        const MAX_LISTED_POSTERS = 300;

        public function register() {
            if ( ! defined( 'WPB_VC_VERSION' ) ) {
                return;
            }

            add_action( 'vc_before_init', [ $this, 'map_elements' ] );
            add_action( 'vc_load_shortcode', [ $this, 'enqueue_editor_assets' ] );
            add_action( 'vc_load_iframe_jscss', [ $this, 'enqueue_editor_assets' ] );
        }

        /** Make sure the viewer's JS and CSS reach the frontend editor. */
        public function enqueue_editor_assets() {
            PDFP_EnqueueAssets::enqueue_viewer_assets();
        }

        /** Register the builder elements. */
        public function map_elements() {
            if ( ! function_exists( 'vc_map' ) ) {
                return;
            }

            if ( ! $this->is_editing_context() ) {
                return;
            }

            $category = __( 'Content', 'pdf-poster' );
            $icon     = PDFPRO_PLUGIN_DIR . 'assets/images/icn.png';

            vc_map( [
                'name'        => __( 'PDF Poster', 'pdf-poster' ),
                'base'        => 'pdf',
                'icon'        => $icon,
                'category'    => $category,
                'description' => __( 'Display a saved PDF Poster.', 'pdf-poster' ),
                'params'      => [
                    [
                        'type'        => 'dropdown',
                        'heading'     => __( 'PDF Poster', 'pdf-poster' ),
                        'param_name'  => 'id',
                        'value'       => $this->poster_options(),
                        'admin_label' => true,
                        'description' => __( 'Pick one of your saved PDF Posters. Create them under PDF Posters.', 'pdf-poster' ),
                    ],
                ],
            ] );

            vc_map( [
                'name'        => __( 'PDF Embed (by URL)', 'pdf-poster' ),
                'base'        => 'pdf_embed',
                'icon'        => $icon,
                'category'    => $category,
                'description' => __( 'Display a PDF straight from a file URL.', 'pdf-poster' ),
                'params'      => [
                    [
                        'type'        => 'attach_file',
                        'heading'     => __( 'PDF File', 'pdf-poster' ),
                        'param_name'  => 'url',
                        'description' => __( 'Choose a PDF from the media library, or leave empty and paste a URL below.', 'pdf-poster' ),
                    ],
                    [
                        'type'        => 'textfield',
                        'heading'     => __( 'Title', 'pdf-poster' ),
                        'param_name'  => 'title',
                        'admin_label' => true,
                    ],
                    [
                        'type'       => 'textfield',
                        'heading'    => __( 'Width', 'pdf-poster' ),
                        'param_name' => 'width',
                        'value'      => '100%',
                    ],
                    [
                        'type'       => 'textfield',
                        'heading'    => __( 'Height', 'pdf-poster' ),
                        'param_name' => 'height',
                        'value'      => '842px',
                    ],
                    [
                        'type'       => 'checkbox',
                        'heading'    => __( 'Show download button', 'pdf-poster' ),
                        'param_name' => 'download_btn',
                        'value'      => [ __( 'Yes', 'pdf-poster' ) => 'true' ],
                    ],
                    [
                        'type'       => 'checkbox',
                        'heading'    => __( 'Allow printing', 'pdf-poster' ),
                        'param_name' => 'print',
                        'value'      => [ __( 'Yes', 'pdf-poster' ) => 'true' ],
                    ],
                ],
            ] );
        }

        /** Are we somewhere the element mapping will actually be read? */
        private function is_editing_context() {
            if ( is_admin() ) {
                return true;
            }

            /** Load viewer assets for the WPBakery frontend editor. */
            if ( function_exists( 'vc_is_inline' ) && vc_is_inline() ) {
                return true;
            }

            return function_exists( 'vc_is_page_editable' ) && vc_is_page_editable();
        }

        /** Saved posters, shaped for a WPBakery dropdown (label => value). */
        private function poster_options() {
            $options = [ __( '— Select a PDF Poster —', 'pdf-poster' ) => '' ];

            $posters = get_posts( [
                'post_type'              => 'pdfposter',
                'post_status'            => 'publish',
                'posts_per_page'         => self::MAX_LISTED_POSTERS,
                'orderby'                => 'title',
                'order'                  => 'ASC',
                'suppress_filters'       => false,
                'no_found_rows'          => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            ] );

            foreach ( $posters as $poster ) {
                $title = $poster->post_title !== '' ? $poster->post_title : __( '(no title)', 'pdf-poster' );

                /* translators: 1: poster title, 2: poster ID */
                $options[ sprintf( __( '%1$s (#%2$d)', 'pdf-poster' ), $title, $poster->ID ) ] = (string) $poster->ID;
            }

            return $options;
        }
    }
}

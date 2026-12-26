<?php
/** Elementor integration. */

namespace PDFPro\Integrations;

use PDFPro\Base\PDFP_EnqueueAssets;

if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'PDFPro\Integrations\PDFP_Elementor' ) ) {
    class PDFP_Elementor {

        const CATEGORY = 'pdf-poster';

        const STYLE_HANDLE = 'pdfp-elementor';

        public function register() {
            add_action( 'init', [ $this, 'register_styles' ], 20 );
            add_action( 'elementor/elements/categories_registered', [ $this, 'register_category' ] );
            add_action( 'elementor/widgets/register', [ $this, 'register_widgets' ] );
            add_action( 'elementor/editor/after_enqueue_styles', [ $this, 'editor_styles' ] );
            add_action( 'elementor/editor/after_enqueue_scripts', [ $this, 'editor_scripts' ] );
            add_action( 'elementor/preview/enqueue_scripts', [ $this, 'preview_assets' ] );
            add_action( 'elementor/preview/enqueue_styles', [ $this, 'preview_assets' ] );
            add_filter( 'elementor/document/save/data', [ $this, 'filter_custom_css' ], 10, 2 );
        }

        /**
         * The widget's Custom CSS follows the same rule as the block and the metabox
         * (PDFP_CustomCss): only users with unfiltered_html may add or change it.
         * Elementor saves to _elementor_data and skips wp_insert_post_data, so it is checked
         * here, when the document is saved. CSS that is already saved on the page stays.
         *
         * @param array  $data     Document data about to be saved.
         * @param object $document Elementor document.
         * @return array
         */
        public function filter_custom_css( $data, $document ) {
            if ( current_user_can( 'unfiltered_html' ) || ! is_array( $data ) || empty( $data['elements'] ) || ! is_array( $data['elements'] ) ) {
                return $data;
            }

            $allowed = [];
            if ( is_object( $document ) && method_exists( $document, 'get_elements_data' ) ) {
                $allowed = self::collect_css( (array) $document->get_elements_data(), $allowed );
            }
            if ( is_object( $document ) && method_exists( $document, 'get_main_id' ) ) {
                $saved = json_decode( (string) get_post_meta( (int) $document->get_main_id(), '_elementor_data', true ), true );
                if ( is_array( $saved ) ) {
                    $allowed = self::collect_css( $saved, $allowed );
                }
            }

            $data['elements'] = self::strip_css( $data['elements'], $allowed );
            return $data;
        }

        /** Every Custom CSS value saved on a PDF Poster widget in these elements. */
        private static function collect_css( array $elements, array $found ) {
            foreach ( $elements as $element ) {
                if ( ! is_array( $element ) ) {
                    continue;
                }
                $css = self::widget_css( $element );
                if ( '' !== $css ) {
                    $found[] = $css;
                }
                if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
                    $found = self::collect_css( $element['elements'], $found );
                }
            }
            return $found;
        }

        /** Empty a PDF Poster widget's Custom CSS unless it is one that was already saved. */
        private static function strip_css( array $elements, array $allowed ) {
            foreach ( $elements as $i => $element ) {
                if ( ! is_array( $element ) ) {
                    continue;
                }
                $css = self::widget_css( $element );
                if ( '' !== $css && ! in_array( $css, $allowed, true ) ) {
                    $elements[ $i ]['settings']['custom_css'] = '';
                }
                if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
                    $elements[ $i ]['elements'] = self::strip_css( $element['elements'], $allowed );
                }
            }
            return $elements;
        }

        private static function widget_css( array $element ) {
            if ( 'widget' !== ( $element['elType'] ?? '' ) || 'pdfp-pdf-poster' !== ( $element['widgetType'] ?? '' ) ) {
                return '';
            }
            $settings = $element['settings'] ?? [];
            return is_array( $settings ) && isset( $settings['custom_css'] ) && is_string( $settings['custom_css'] ) ? $settings['custom_css'] : '';
        }

        /** Undo the parts of Elementor's global reset that change how the viewer looks. */
        public function register_styles() {
            if ( ! did_action( 'elementor/loaded' ) ) {
                return;
            }

            $deps = [ 'pdfp-public' ];
            foreach ( [ self::block_style_handle(), self::block_style_handle( 1 ) ] as $handle ) {
                if ( wp_style_is( $handle, 'registered' ) ) {
                    $deps[] = $handle;
                }
            }
            wp_register_style( self::STYLE_HANDLE, false, $deps, PDFPRO_VER );
            wp_add_inline_style(
                self::STYLE_HANDLE,
                '.pdfp-elementor-widget .pdfp_wrapper iframe{border-bottom:10px solid #2a2a2a}'
            );
        }

        /** The block's own stylesheet (block.json "style" => view.css). Index 1 is no longer registered. */
        public static function block_style_handle( $index = 0 ) {
            if ( function_exists( 'generate_block_asset_handle' ) ) {
                return generate_block_asset_handle( 'pdfp/pdfposter', 'style', $index );
            }
            return $index ? 'pdfp-pdfposter-style-' . ( $index + 1 ) : 'pdfp-pdfposter-style';
        }

        public function register_category( $elements_manager ) {
            $elements_manager->add_category( self::CATEGORY, [
                'title' => __( 'PDF Poster', 'pdf-poster' ),
                'icon'  => 'eicon-document-file',
            ] );
        }

        public function register_widgets( $widgets_manager ) {
            require_once PDFPRO_PATH . 'includes/integrations/elementor/class-pdfp-elementor-widget.php';
            $widgets_manager->register( new Elementor\PDFP_Elementor_Widget() );
        }

        /** Elementor widget icons are icon-font classes. */
        public function editor_styles() {
            wp_add_inline_style( 'elementor-editor', sprintf(
                '.pdfp-elementor-icon{display:inline-block;width:1em;height:1em;background:url(%s) center/contain no-repeat;vertical-align:middle}'
                . '.pdfp-elementor-icon::before{content:""}',
                esc_url( PDFPRO_PLUGIN_DIR . 'assets/images/icn.png' )
            ) . $this->pro_css() );
        }

        /** The "PDF Poster Pro" card at the foot of the widget's General section. */
        private function pro_css() {
            $blue = '#146ef5';
            return '
.pdfp-el-new{display:inline-block;margin-inline-start:6px;padding:0 5px;border-radius:3px;background:#08a143;color:#fff;font-size:9px;font-weight:700;line-height:15px;letter-spacing:.05em;vertical-align:middle;text-transform:uppercase}
.pdfp-el-covernote{font-size:12px;line-height:1.5;color:var(--e-a-color-txt,#515962);border-inline-start:3px solid ' . $blue . ';padding:6px 10px;background:var(--e-a-bg-hover,#f6f7f8);border-radius:3px}
.pdfp-el-pro{display:inline-block;padding:0 5px;border-radius:3px;background:' . $blue . ';color:#fff;font-size:9px;font-weight:700;line-height:15px;letter-spacing:.05em;vertical-align:middle;text-transform:uppercase}
.pdfp-el-procard{border:1px solid var(--e-a-border-color,#e6e8ea);border-top:3px solid ' . $blue . ';border-radius:4px;padding:14px;background:var(--e-a-bg-default,#fff);color:var(--e-a-color-txt,#515962)}
.pdfp-el-procard__head{display:flex;align-items:center;gap:6px;font-weight:600;font-size:13px;color:var(--e-a-color-txt-accent,#0c0d0e)}
.pdfp-el-procard__head .pdfp-el-pro{margin-inline-start:auto}
.pdfp-el-procard__intro{margin:6px 0 10px;font-size:12px;line-height:1.5}
.pdfp-el-procard dl{margin:0 0 12px}
.pdfp-el-procard dt{position:relative;padding-inline-start:16px;margin-top:9px;font-size:12px;font-weight:600;color:var(--e-a-color-txt-accent,#0c0d0e)}
.pdfp-el-procard dt::before{content:"";position:absolute;inset-inline-start:2px;top:5px;width:6px;height:6px;border-radius:50%;background:' . $blue . '}
.pdfp-el-procard dd{margin:2px 0 0;padding-inline-start:16px;font-size:12px;line-height:1.45}
a.pdfp-el-procard__btn{display:block;text-align:center;background:' . $blue . ';color:#fff;border-radius:3px;padding:8px 10px;font-weight:600;font-size:12px;text-decoration:none}
a.pdfp-el-procard__btn:hover{background:#0d5cd6;color:#fff}
.pdfp-el-procard__foot{margin-top:6px;text-align:center;font-size:11px;opacity:.8}';
        }

        /** Open the selected poster from the widget's Edit button. */
        public function editor_scripts() {
            wp_add_inline_script( 'elementor-editor', sprintf(
                '(function () {
                    var bind = function () {
                        elementor.channels.editor.on("pdfp:edit:poster", function (view) {
                            var settings = view.container ? view.container.settings : view.elementSettingsModel;
                            var id = settings && parseInt(settings.get("poster_id"), 10);
                            if (id) {
                                window.open(%s + id, "_blank");
                            }
                        });
                    };
                    if (window.elementor && elementor.channels) {
                        bind();
                    } else {
                        jQuery(window).on("elementor:init", bind);
                    }
                })();',
                wp_json_encode( admin_url( 'post.php?action=edit&post=' ) )
            ) );
        }

        /** Enqueue viewer assets inside the Elementor preview iframe. */
        public function preview_assets() {
            PDFP_EnqueueAssets::enqueue_viewer_assets();
            wp_enqueue_style( self::block_style_handle() );
            wp_enqueue_style( self::STYLE_HANDLE );

            if ( wp_script_is( 'pdfp-dflip', 'registered' ) ) {
                wp_enqueue_script( 'pdfp-dflip' );
                wp_enqueue_style( 'pdfp-dflip-style' );
            }
        }
    }
}

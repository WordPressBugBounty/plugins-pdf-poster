<?php

namespace PDFPro\Base;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PDFPro\Base\PDFP_CustomCss')) {
    /**
     * Custom CSS follows WordPress's rule for raw HTML: only users with unfiltered_html
     * (Administrators and Editors on a single site) may add or change it. CSS already saved stays as it is.
     */
    class PDFP_CustomCss {
        const BLOCK = 'pdfp/pdfposter';

        public function register()
        {
            add_filter('wp_insert_post_data', array($this, 'filter_block_css'), 10, 2);
            add_filter('csf__fpdf_save', array($this, 'filter_poster_css'), 10, 2);
            add_action('wp_enqueue_scripts', array($this, 'site_css'), 20);
        }

        public static function can_edit_css()
        {
            return current_user_can('unfiltered_html');
        }

        /** Site-wide CSS from Settings: printed only when there is some, through WordPress's inline-style API. */
        public function site_css()
        {
            $option = get_option('fpdf_option');
            $css = is_array($option) ? trim(wp_strip_all_tags((string) ($option['custom_css'] ?? ''))) : '';
            if ('' === $css) {
                return;
            }
            wp_register_style('pdfp-custom-css', false, array(), PDFPRO_VER);
            wp_enqueue_style('pdfp-custom-css');
            wp_add_inline_style('pdfp-custom-css', $css);
        }

        /** PDF Poster edit screen (Advanced > Custom CSS): keep the saved value for users who may not change it. */
        public function filter_poster_css($data, $post_id)
        {
            if (self::can_edit_css() || !is_array($data)) {
                return $data;
            }
            $saved = get_post_meta((int) $post_id, '_fpdf', true);
            $data['custom_css'] = is_array($saved) ? (string) ($saved['custom_css'] ?? '') : '';
            return $data;
        }

        /** Block editor (any post type): drop CSS a user without unfiltered_html added or changed. */
        public function filter_block_css($data, $postarr)
        {
            if (self::can_edit_css() || empty($data['post_content']) || false === strpos($data['post_content'], 'wp:' . self::BLOCK)) {
                return $data;
            }

            // No text check on the attribute key: JSON lets it be written escaped (e.g. "CSS"),
            // which parse_blocks() then decodes to "CSS". Only the parsed attributes can be trusted.
            // The block name check above is safe: the block delimiter must spell "wp:pdfp/pdfposter" literally.
            $content = wp_unslash($data['post_content']);

            // CSS that was already saved on this post stays; only new or changed CSS is removed.
            $allowed = array();
            $post_id = isset($postarr['ID']) ? (int) $postarr['ID'] : 0;
            if ($post_id > 0) {
                $allowed = self::collect_css(parse_blocks((string) get_post_field('post_content', $post_id, 'raw')));
            }

            $changed = false;
            $blocks = self::strip_css(parse_blocks($content), $allowed, $changed);
            if ($changed) {
                $data['post_content'] = wp_slash(serialize_blocks($blocks));
            }
            return $data;
        }

        private static function collect_css($blocks, $found = array())
        {
            foreach ($blocks as $block) {
                if (self::BLOCK === ($block['blockName'] ?? '') && !empty($block['attrs']['additional']['CSS'])) {
                    $found[] = (string) $block['attrs']['additional']['CSS'];
                }
                if (!empty($block['innerBlocks'])) {
                    $found = self::collect_css($block['innerBlocks'], $found);
                }
            }
            return $found;
        }

        private static function strip_css($blocks, $allowed, &$changed)
        {
            foreach ($blocks as $i => $block) {
                if (self::BLOCK === ($block['blockName'] ?? '') && !empty($block['attrs']['additional']['CSS'])) {
                    $css = (string) $block['attrs']['additional']['CSS'];
                    // WordPress's KSES has already turned ">" into "&gt;" for this user: compare the decoded CSS,
                    // and put the original back when it is unchanged (so a ">" selector keeps working).
                    $decoded = html_entity_decode($css, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if (in_array($css, $allowed, true)) {
                        continue;
                    } elseif (in_array($decoded, $allowed, true)) {
                        $blocks[$i]['attrs']['additional']['CSS'] = $decoded;
                    } else {
                        $blocks[$i]['attrs']['additional']['CSS'] = '';
                    }
                    $changed = true;
                }
                if (!empty($block['innerBlocks'])) {
                    $blocks[$i]['innerBlocks'] = self::strip_css($block['innerBlocks'], $allowed, $changed);
                }
            }
            return $blocks;
        }
    }
}

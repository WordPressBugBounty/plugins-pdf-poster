<?php

namespace PDFPro\Base;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PDFPro\Base\PDFP_BlockMigration')) {
    /**
     * The selector block was named meta-box/document-embedder before 2.7.3 (another plugin's namespace).
     * It is pdfp/selector now. This converts saved content once, and renders any old block that was missed.
     */
    class PDFP_BlockMigration {
        const OLD_NAME = 'meta-box/document-embedder';
        const NEW_NAME = 'pdfp/selector';
        const DONE_OPTION = 'pdfp_selector_block_migrated';

        public function register() {
            add_action('admin_init', array($this, 'maybe_migrate'));
            add_filter('render_block_data', array($this, 'rename_on_render'));
        }

        /** Front-end safety net: an old block still in some content renders exactly like the new one. */
        public function rename_on_render($parsed_block) {
            if (isset($parsed_block['blockName']) && self::OLD_NAME === $parsed_block['blockName']) {
                $parsed_block['blockName'] = self::NEW_NAME;
            }
            return $parsed_block;
        }

        /** Run the one-time conversion the first time an admin screen loads after the update. */
        public function maybe_migrate() {
            if (get_option(self::DONE_OPTION)) {
                return;
            }
            update_option(self::DONE_OPTION, PDFPRO_VER, true);

            self::migrate();
        }

        /** Swap the block name in saved content. Only the name changes; attributes stay as they are. */
        public static function migrate() {
            global $wpdb;

            $old = 'wp:' . self::OLD_NAME;
            $new = 'wp:' . self::NEW_NAME;
            $like = '%' . $wpdb->esc_like($old) . '%';

            // Posts, pages, reusable blocks, templates, template parts, navigation; not revisions.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} WHERE post_content LIKE %s AND post_type <> 'revision'",
                $like
            ));

            if ($ids) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->query($wpdb->prepare(
                    "UPDATE {$wpdb->posts} SET post_content = REPLACE(post_content, %s, %s) WHERE post_content LIKE %s AND post_type <> 'revision'",
                    $old,
                    $new,
                    $like
                ));
                foreach ($ids as $id) {
                    clean_post_cache((int) $id);
                }
            }

            // Block widgets.
            $widgets = get_option('widget_block');
            if (is_array($widgets)) {
                $changed = false;
                foreach ($widgets as $key => $widget) {
                    if (is_array($widget) && isset($widget['content']) && is_string($widget['content']) && false !== strpos($widget['content'], $old)) {
                        $widgets[$key]['content'] = str_replace($old, $new, $widget['content']);
                        $changed = true;
                    }
                }
                if ($changed) {
                    update_option('widget_block', $widgets);
                }
            }

            return count($ids);
        }
    }
}

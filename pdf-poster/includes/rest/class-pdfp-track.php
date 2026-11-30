<?php

namespace PDFPro\Rest;

use PDFPro\Helper\PDFP_Functions as Utils;

if (!defined('ABSPATH'))
    exit;

if (!class_exists('PDFPro\Rest\PDFP_Track')) {
    /** The one public write surface in the plugin. */
    class PDFP_Track
    {
        const EVENTS = array(
            'view'       => 'views',
            'download'   => 'downloads',
            'print'      => 'prints',
            'fullscreen' => 'fullscreens',
            'share'      => 'shares',
        );

        const DEDUPE = array(
            'view'       => 1800,
            'download'   => 2,
            'print'      => 2,
            'fullscreen' => 2,
            'share'      => 2,
        );

        const MAX_EVENTS_PER_REQUEST = 20;
        const MAX_REQUESTS_PER_MINUTE = 60;

        public function register()
        {
            add_action('rest_api_init', array($this, 'register_routes'));
        }

        public function register_routes()
        {
            register_rest_route('pdfp/v1', '/track', array(
                'methods' => 'POST',
                'callback' => array($this, 'track'),
                'permission_callback' => '__return_true',
                'args' => array(
                    'events' => array(
                        'required' => true,
                        'type' => 'array',
                    ),
                ),
            ));
        }

        /** Accept a batch of events. */
        public function track(\WP_REST_Request $request)
        {
            $noop = new \WP_REST_Response(null, 204);

            if (!Utils::pdfp_should_count()) {
                return $noop;
            }

            $events = $request->get_param('events');
            if (!is_array($events) || empty($events)) {
                return $noop;
            }

            $visitor = Utils::pdfp_visitor_hash();

            if ($this->is_rate_limited($visitor)) {
                return $noop;
            }

            $events = array_slice($events, 0, self::MAX_EVENTS_PER_REQUEST);

            $pending = array();

            foreach ($events as $event) {
                if (!is_array($event)) {
                    continue;
                }

                $type = isset($event['type']) ? sanitize_key($event['type']) : '';
                $doc = isset($event['doc']) ? sanitize_text_field($event['doc']) : '';
                $origin = isset($event['origin']) ? absint($event['origin']) : 0;

                if (!isset(self::EVENTS[$type]) || !Utils::pdfp_is_doc_key($doc)) {
                    continue;
                }

                if ($this->is_duplicate($visitor, $doc, $type)) {
                    continue;
                }

                $column = self::EVENTS[$type];
                if (!isset($pending[$doc])) {
                    $pending[$doc] = array('_origin' => 0);
                }
                $pending[$doc][$column] = (isset($pending[$doc][$column]) ? $pending[$doc][$column] : 0) + 1;

                if ($origin > 0) {
                    $pending[$doc]['_origin'] = $origin;
                }
            }

            foreach ($pending as $doc => $columns) {
                $this->record($doc, $columns);
            }

            return $noop;
        }

        /** Cheap flood guard. */
        protected function is_rate_limited($visitor)
        {
            $key = 'pdfp_rl_' . $visitor;
            $hits = (int) get_transient($key);

            if ($hits >= self::MAX_REQUESTS_PER_MINUTE) {
                return true;
            }

            set_transient($key, $hits + 1, MINUTE_IN_SECONDS);
            return false;
        }

        /** Has this visitor already been counted for this document and event? */
        protected function is_duplicate($visitor, $doc, $type)
        {
            $window = isset(self::DEDUPE[$type]) ? self::DEDUPE[$type] : 2;
            $key = 'pdfp_s_' . substr(md5($visitor . '|' . $doc . '|' . $type), 0, 24);

            if (get_transient($key)) {
                return true;
            }

            set_transient($key, 1, $window);
            return false;
        }

        /** Write the increments for one document. */
        protected function record($doc, $columns)
        {
            global $wpdb;

            $table = Utils::pdfp_stats_table();
            $post_id = Utils::pdfp_doc_post_id($doc);
            $day = current_time('Y-m-d');

            $origin = isset($columns['_origin']) ? (int) $columns['_origin'] : 0;
            unset($columns['_origin']);

            $names = array_keys($columns);
            $insert_cols = array();
            $insert_placeholders = array();
            $updates = array();
            $values = array($doc, $post_id, $day);

            foreach ($names as $name) {
                $insert_cols[] = $name;
                $insert_placeholders[] = '%d';
                $values[] = (int) $columns[$name];
                $updates[] = "{$name} = {$name} + VALUES({$name})";
            }

            $values[] = current_time('mysql');
            $values[] = $origin;

            $sql = "INSERT INTO {$table} (doc_id, post_id, day, " . implode(', ', $insert_cols) . ", last_seen, origin_post_id)"
                . " VALUES (%s, %d, %s, " . implode(', ', $insert_placeholders) . ", %s, %d)"
                . " ON DUPLICATE KEY UPDATE " . implode(', ', $updates)
                . ", last_seen = VALUES(last_seen)"
                . ", origin_post_id = IF(VALUES(origin_post_id) > 0, VALUES(origin_post_id), origin_post_id)";

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->query($wpdb->prepare($sql, $values));

            $this->mirror_meta($post_id, $columns);
        }

        /** Keep the all-time totals on the post itself. */
        protected function mirror_meta($post_id, $columns)
        {
            if ($post_id <= 0) {
                return;
            }

            $map = array('views' => '_pdfp_views', 'downloads' => '_pdfp_downloads');

            foreach ($map as $column => $meta_key) {
                if (empty($columns[$column])) {
                    continue;
                }
                $current = (int) get_post_meta($post_id, $meta_key, true);
                update_post_meta($post_id, $meta_key, $current + (int) $columns[$column]);
            }
        }
    }
}

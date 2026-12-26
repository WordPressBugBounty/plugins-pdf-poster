<?php

namespace PDFPro\Rest;

use PDFPro\Helper\PDFP_Functions as Utils;

if (!defined('ABSPATH'))
    exit;

if (!class_exists('PDFPro\Rest\PDFP_Track')) {
    /** The one public write surface in the plugin. */
    class PDFP_Track {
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
        const MAX_REQUESTS_PER_MINUTE = 60;      // per IP
        const MAX_SITE_REQUESTS_PER_MINUTE = 1200; // every visitor together
        const MAX_SEEN_PER_IP = 200;             // dedupe entries kept per IP

        const PRUNE_HOOK = 'pdfp_stats_prune';

        public function register() {
            add_action('rest_api_init', array($this, 'register_routes'));
            add_action('init', array($this, 'schedule_prune'));
            add_action('admin_init', array(Utils::class, 'pdfp_migrate_keep_history'));
            add_action(self::PRUNE_HOOK, array($this, 'prune_history'));
        }

        /**
         * The free plugin clears earlier days once a day, unless the site keeps them for Pro.
         * Deactivating this plugin (e.g. when PDF Poster Pro replaces it) clears the event.
         */
        public function schedule_prune() {
            if (!wp_next_scheduled(self::PRUNE_HOOK)) {
                wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::PRUNE_HOOK);
            }
        }

        /**
         * Delete rows from before today, when Settings > Analytics > Keep Earlier Days is off.
         * A site that had history before this setting existed starts with it On
         * (see pdfp_migrate_keep_history()).
         */
        public function prune_history() {
            global $wpdb;

            Utils::pdfp_migrate_keep_history();
            if (Utils::pdfp_keep_history()) {
                return;
            }

            $table = Utils::pdfp_stats_table();
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
                return;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->query(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $wpdb->prepare("DELETE FROM {$table} WHERE day < %s", current_time('Y-m-d'))
            );
        }

        public function register_routes() {
            register_rest_route('pdfp/v1', '/track', array(
                'methods' => 'POST',
                'callback' => array($this, 'track'),
                // Anonymous visitors must be able to count a view, so there is no login or nonce here (a nonce
                // would also break on cached pages). can_track() is the gate instead: counting must be on, the
                // caller must be under the per-IP and site-wide limits, and track() then accepts only documents
                // this site really shows.
                'permission_callback' => array($this, 'can_track'),
                'args' => array(
                    'events' => array(
                        'required' => true,
                        'type' => 'array',
                    ),
                ),
            ));
        }

        /** Who may post events: anyone, while counting is on and they stay under the flood limits. */
        public function can_track() {
            if (!Utils::pdfp_tracking_enabled()) {
                return new \WP_Error('pdfp_tracking_off', __('Counting is switched off.', 'pdf-poster'), array('status' => 403));
            }

            if ($this->is_rate_limited(Utils::pdfp_ip_hash())) {
                return new \WP_Error('pdfp_rate_limited', __('Too many requests.', 'pdf-poster'), array('status' => 429));
            }

            return true;
        }

        /** Accept a batch of events. */
        public function track(\WP_REST_Request $request) {
            $noop = new \WP_REST_Response(null, 204);

            if (!Utils::pdfp_should_count()) {
                return $noop;
            }

            $events = $request->get_param('events');
            if (!is_array($events) || empty($events)) {
                return $noop;
            }

            $visitor = Utils::pdfp_visitor_hash();
            $ip = Utils::pdfp_ip_hash();
            $seen = $this->seen_load($ip);
            $valid = array();

            $events = array_slice($events, 0, self::MAX_EVENTS_PER_REQUEST);

            $pending = array();

            foreach ($events as $event) {
                if (!is_array($event)) {
                    continue;
                }

                $type = isset($event['type']) ? sanitize_key($event['type']) : '';
                $doc = isset($event['doc']) ? sanitize_text_field($event['doc']) : '';
                $sig = isset($event['sig']) ? sanitize_key($event['sig']) : '';
                $origin = isset($event['origin']) ? absint($event['origin']) : 0;

                if (!isset(self::EVENTS[$type]) || !Utils::pdfp_is_doc_key($doc)) {
                    continue;
                }

                if (!isset($valid[$doc])) {
                    $valid[$doc] = $this->is_trackable_doc($doc, $sig);
                }
                if (!$valid[$doc]) {
                    continue;
                }

                if ($this->is_duplicate($seen, $visitor, $doc, $type)) {
                    continue;
                }

                if ($origin > 0 && !is_post_publicly_viewable($origin)) {
                    $origin = 0;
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

            $this->seen_save($ip, $seen);

            foreach ($pending as $doc => $columns) {
                $this->record($doc, $columns);
            }

            return $noop;
        }

        /**
         * Is this a document this site really shows?
         * p: keys must be a published PDF Poster. u: keys must carry the signature the page was rendered with,
         * or already be in the stats table (pages cached before signatures existed keep counting).
         */
        protected function is_trackable_doc($doc, $sig) {
            $post_id = Utils::pdfp_doc_post_id($doc);
            if ($post_id > 0) {
                $post = get_post($post_id);
                return $post && 'pdfposter' === $post->post_type && 'publish' === $post->post_status;
            }

            if ('' !== $sig && hash_equals(Utils::pdfp_doc_sig($doc), $sig)) {
                return true;
            }

            global $wpdb;
            $table = Utils::pdfp_stats_table();
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            return (bool) $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$table} WHERE doc_id = %s LIMIT 1", $doc));
        }

        /** Flood guard: per IP, plus one ceiling for the whole site. */
        protected function is_rate_limited($ip)
        {
            if (!$this->hit('pdfp_rl_' . $ip, self::MAX_REQUESTS_PER_MINUTE)) {
                return true;
            }
            return !$this->hit('pdfp_rl_site', self::MAX_SITE_REQUESTS_PER_MINUTE);
        }

        /** Count one hit in a fixed one-minute window; false once the window is full. */
        protected function hit($key, $limit)
        {
            $now = time();
            $slot = get_transient($key);

            if (!is_array($slot) || !isset($slot[0], $slot[1]) || $now - (int) $slot[1] >= MINUTE_IN_SECONDS) {
                $slot = array(0, $now);
            }

            if ((int) $slot[0] >= $limit) {
                return false;
            }

            $slot[0] = (int) $slot[0] + 1;
            set_transient($key, $slot, max(1, MINUTE_IN_SECONDS - ($now - (int) $slot[1])));
            return true;
        }

        /** This IP's recent events, one transient per IP however many documents it touches. */
        protected function seen_load($ip)
        {
            $seen = get_transient('pdfp_s_' . $ip);
            $seen = is_array($seen) ? $seen : array();

            $now = time();
            foreach ($seen as $k => $until) {
                if ((int) $until <= $now) {
                    unset($seen[$k]);
                }
            }
            return $seen;
        }

        protected function seen_save($ip, $seen)
        {
            if (empty($seen)) {
                delete_transient('pdfp_s_' . $ip);
                return;
            }

            if (count($seen) > self::MAX_SEEN_PER_IP) {
                arsort($seen);
                $seen = array_slice($seen, 0, self::MAX_SEEN_PER_IP, true);
            }

            set_transient('pdfp_s_' . $ip, $seen, max(self::DEDUPE) + MINUTE_IN_SECONDS);
        }

        /** Has this visitor already been counted for this document and event? */
        protected function is_duplicate(&$seen, $visitor, $doc, $type)
        {
            $window = isset(self::DEDUPE[$type]) ? self::DEDUPE[$type] : 2;
            $key = substr(md5($visitor . '|' . $doc . '|' . $type), 0, 16);

            if (isset($seen[$key]) && (int) $seen[$key] > time()) {
                return true;
            }

            $seen[$key] = time() + $window;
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

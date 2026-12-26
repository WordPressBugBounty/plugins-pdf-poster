<?php

namespace PDFPro\Model;

use PDFPro\Helper\PDFP_Functions as Utils;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PDFPro\Model\PDFP_Analytics')) {

    class PDFP_Analytics
    {
        /** Today's counts for one document (editor panel). */
        public function totals($data = array())
        {
            $doc = isset($data['doc']) ? sanitize_text_field($data['doc']) : '';
            $post = isset($data['post']) ? (int) $data['post'] : 0;
            $file = isset($data['file']) ? esc_url_raw($data['file']) : '';

            if ($doc === '' && $post > 0) {
                $doc = 'p:' . $post;
            }

            if ($doc === '' && $file !== '') {
                $doc = Utils::pdfp_doc_key($file, 0);
            }

            if (!Utils::pdfp_is_doc_key($doc)) {
                return new \WP_REST_Response(
                    array('error' => 'invalid document'),
                    400
                );
            }

            $post_id = Utils::pdfp_doc_post_id($doc);

            if ($post_id && !current_user_can('edit_post', $post_id)) {
                return new \WP_REST_Response(
                    array('error' => 'forbidden'),
                    403
                );
            }

            $payload = array(
                'doc' => $doc,
                'today' => Utils::pdfp_doc_today($doc),
                'firstDay' => Utils::pdfp_first_day($doc),
                'countingSince' => Utils::pdfp_counting_since_text($doc),
                'tracking' => Utils::pdfp_tracking_enabled(),
                'excludeEditors' => Utils::pdfp_excluding_editors(),
                'keepHistory' => Utils::pdfp_keep_history(),
                'settingsUrl' => admin_url('edit.php?post_type=pdfposter&page=fpdf-settings#tab=analytics'),
            );

            return new \WP_REST_Response($payload, 200);
        }

        /** Get available documents. */
        public function documents($data = array())
        {
            global $wpdb;

            $posters = array();
            $embeds = array();

            $posts = get_posts(array(
                'post_type' => 'pdfposter',
                'post_status' => array(
                    'publish',
                    'draft',
                    'pending',
                    'private',
                    'future'
                ),
                'numberposts' => 500,
                'orderby' => 'title',
                'order' => 'ASC',
                'suppress_filters' => false,
            ));

            foreach ($posts as $post) {

                if (!current_user_can('edit_post', $post->ID)) {
                    continue;
                }

                $title = $this->plain_title($post);

                $posters[] = array(
                    'doc' => 'p:' . (int) $post->ID,
                    'title' => $title !== '' ? $title : sprintf(
                        /* translators: %d: post ID of a PDF Poster that has no title. */
                        __('(no title) · %d', 'pdf-poster'),
                        (int) $post->ID
                    ),
                );
            }

            $table = Utils::pdfp_stats_table();

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $seen = $wpdb->get_col(
                $wpdb->prepare(
                    'SELECT DISTINCT doc_id
                     FROM %i
                     WHERE doc_id LIKE %s
                     LIMIT 500',
                    $table,
                    $wpdb->esc_like('u:') . '%'
                )
            );

            $keys = array_unique(
                array_merge(
                    (array) $seen,
                    array_keys(Utils::pdfp_embed_origin_map())
                )
            );

            foreach ($keys as $key) {

                if (strpos((string) $key, 'u:') !== 0) {
                    continue;
                }

                $origin = $this->origin_of(
                    $this->origin_for_doc($key),
                    $key
                );

                if (empty($origin)) {
                    continue;
                }

                $hash = substr((string) $key, 2, 6);

                $embeds[] = array(
                    'doc' => $key,
                    'title' => !empty($origin['title'])
                        ? sprintf(
                            /* translators: 1: title of the page the PDF is embedded on, 2: short ID of the embedded file. */
                            __('%1$s · %2$s', 'pdf-poster'),
                            $origin['title'],
                            $hash
                        )
                        : sprintf(
                            /* translators: %s: short ID of a PDF embedded by URL. */
                            __('Embedded file · %s', 'pdf-poster'),
                            $hash
                        ),
                );
            }

            usort($embeds, function ($a, $b) {
                return strcasecmp($a['title'], $b['title']);
            });

            return new \WP_REST_Response(array(
                'posters' => $posters,
                'embeds' => $embeds,
            ), 200);
        }

        /** Today's analytics. */
        public function today($data = array())
        {
            global $wpdb;

            $table = Utils::pdfp_stats_table();
            $doc = $this->resolve_doc($data);
            $day = current_time('Y-m-d');

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT doc_id,
                            MAX(post_id) AS post_id,
                            MAX(origin_post_id) AS origin_post_id,
                            SUM(views) AS views,
                            SUM(downloads) AS downloads
                     FROM %i
                     WHERE day = %s
                       AND (%s = '' OR doc_id = %s)
                     GROUP BY doc_id
                     ORDER BY views DESC, downloads DESC
                     LIMIT 20",
                    $table,
                    $day,
                    (string) $doc,
                    (string) $doc
                ),
                ARRAY_A
            );

            $views = 0;
            $downloads = 0;
            $docs = array();

            foreach ((array) $rows as $row) {

                $post_id = (int) $row['post_id'];

                if ($post_id && !current_user_can('edit_post', $post_id)) {
                    continue;
                }

                if (!$post_id) {
                    $origin_post_id = (int) $row['origin_post_id'];

                    if (
                        !$origin_post_id ||
                        !current_user_can('edit_post', $origin_post_id)
                    ) {
                        continue;
                    }
                }

                $views += (int) $row['views'];
                $downloads += (int) $row['downloads'];

                $title = $post_id ? $this->plain_title($post_id) : '';
                $origin = array();

                if ($title === '') {
                    $title = sprintf(
                        /* translators: %s: short ID of a PDF embedded by URL. */
                        __('Embedded file · %s', 'pdf-poster'),
                        substr((string) $row['doc_id'], 2, 6)
                    );

                    $origin = $this->origin_of(
                        (int) $row['origin_post_id'],
                        $row['doc_id']
                    );
                }

                $docs[] = array(
                    'doc' => $row['doc_id'],
                    'postId' => $post_id,
                    'title' => $title,
                    'editUrl' => $post_id
                        ? get_edit_post_link($post_id, 'raw')
                        : '',
                    'isEmbed' => $post_id === 0,
                    'origin' => $origin,
                    'views' => (int) $row['views'],
                    'downloads' => (int) $row['downloads'],
                );
            }

            $payload = array(
                'day' => $day,
                'doc' => $doc,
                'docTitle' => $doc ? $this->doc_title($doc) : null,
                'totals' => array(
                    'views' => $views,
                    'downloads' => $downloads
                ),
                'docs' => $docs,
                'docCount' => $this->window_doc_count($day, $day, $doc),
                'firstDay' => Utils::pdfp_first_day($doc),
                'countingSince' => Utils::pdfp_counting_since_text($doc),
                'tracking' => Utils::pdfp_tracking_enabled(),
                'excludeEditors' => Utils::pdfp_excluding_editors(),
                'keepHistory' => Utils::pdfp_keep_history(),
                'settingsUrl' => admin_url('edit.php?post_type=pdfposter&page=fpdf-settings#tab=analytics'),
            );

            return new \WP_REST_Response($payload, 200);
        }

        /** Resolve document key. */
        protected function resolve_doc($data)
        {
            $doc = isset($data['doc'])
                ? sanitize_text_field($data['doc'])
                : '';

            return Utils::pdfp_is_doc_key($doc) ? $doc : '';
        }

        /** Get embedded document origin. */
        protected function origin_of($origin_post_id, $doc = '')
        {
            $origin_post_id = (int) $origin_post_id;

            $post = $origin_post_id > 0
                ? get_post($origin_post_id)
                : null;

            if ((!$post || $post->post_status === 'trash') && $doc !== '') {
                $map = Utils::pdfp_embed_origin_map();

                if (isset($map[$doc])) {
                    $origin_post_id = (int) $map[$doc];
                    $post = get_post($origin_post_id);
                }
            }

            if (!$post || $post->post_status === 'trash') {
                return array();
            }

            if (!current_user_can('edit_post', $post->ID)) {
                return array();
            }

            $origin_post_id = (int) $post->ID;

            $title = $this->plain_title($post);

            $post_type_object = get_post_type_object($post->post_type);

            return array(
                'id' => $origin_post_id,
                'title' => $title !== ''
                    ? $title
                    : __('(no title)', 'pdf-poster'),
                'type' => $post_type_object
                    ? $post_type_object->labels->singular_name
                    : $post->post_type,
                'editUrl' => (string) get_edit_post_link($origin_post_id, 'raw'),
                'viewUrl' => (string) get_permalink($origin_post_id),
            );
        }

        /** Plain document title. */
        protected function plain_title($post)
        {
            $title = get_the_title($post);

            return html_entity_decode(
                (string) $title,
                ENT_QUOTES | ENT_HTML5,
                'UTF-8'
            );
        }

        /** Get document title. */
        protected function doc_title($doc)
        {
            $post_id = Utils::pdfp_doc_post_id($doc);

            if ($post_id && !current_user_can('edit_post', $post_id)) {
                return '';
            }

            $title = $post_id
                ? $this->plain_title($post_id)
                : '';

            if ($title !== '') {
                return $title;
            }

            return sprintf(
                /* translators: %s: short ID of a PDF embedded by URL. */
                __('Embedded file · %s', 'pdf-poster'),
                substr((string) $doc, 2, 6)
            );
        }

        /** Get most recent origin. */
        protected function origin_for_doc($doc)
        {
            global $wpdb;

            $table = Utils::pdfp_stats_table();

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            return (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT MAX(origin_post_id)
                     FROM %i
                     WHERE doc_id = %s",
                    $table,
                    $doc
                )
            );
        }

        /** Count distinct documents. */
        protected function window_doc_count($from, $to, $doc = '')
        {
            global $wpdb;

            $table = Utils::pdfp_stats_table();

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            return (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(DISTINCT doc_id)
                     FROM %i
                     WHERE day BETWEEN %s AND %s
                       AND (%s = '' OR doc_id = %s)",
                    $table,
                    $from,
                    $to,
                    (string) $doc,
                    (string) $doc
                )
            );
        }
    }
}

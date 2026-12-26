<?php

namespace PDFPro\Rest;

use PDFPro\Helper\PDFP_Functions as Utils;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PDFPro\Rest\PDFP_RemoteProxy')) {
    /** Serve a PDF that lives on another website from this site's own origin. */
    class PDFP_RemoteProxy {
        const CACHE_DIR = 'pdfp-remote';
        const CACHE_TTL = 12 * HOUR_IN_SECONDS;
        const STALE_AFTER = 7 * DAY_IN_SECONDS;
        const MAX_BYTES = 100 * MB_IN_BYTES;
        const CACHE_MAX_BYTES = 500 * MB_IN_BYTES;
        const TIMEOUT = 60;
        const FAIL_TTL = 2 * MINUTE_IN_SECONDS;

        /** Settings > Performance field (one host per line) holding the sites the proxy may fetch from. */
        const HOSTS_FIELD = 'pdfp_remote_hosts';
        /** Set once the list has been filled from the hosts existing content already uses. */
        const SEEDED_OPTION = 'pdfp_remote_hosts_seeded';

        const REASONS = array(
            'unreachable' => 'temporary',
            'unavailable' => 'temporary',
            'forbidden' => 'permanent',
            'not_found' => 'permanent',
            'too_large' => 'permanent',
            'not_pdf' => 'permanent',
        );

        public function register()
        {
            add_action('rest_api_init', array($this, 'register_routes'));

            // An Editor or Admin publishing a remote PDF approves its host for everyone.
            add_action('wp_after_insert_post', array($this, 'approve_on_publish'), 10, 2);
            add_action('elementor/document/after_save', array($this, 'approve_on_elementor_save'), 10, 1);
        }

        public function register_routes()
        {
            register_rest_route('pdfp/v1', '/remote', array(
                'methods' => 'GET',
                'callback' => array($this, 'serve'),
                'permission_callback' => '__return_true',
                'args' => array(
                    'u' => array('type' => 'string', 'required' => true),
                    'sig' => array('type' => 'string', 'required' => true),
                ),
            ));

            register_rest_route('pdfp/v1', '/remote-sign', array(
                'methods' => 'GET',
                'callback' => array($this, 'sign_for_editor'),
                'permission_callback' => function () {
                    return current_user_can('edit_posts');
                },
                'args' => array(
                    'url' => array('type' => 'string', 'required' => true),
                ),
            ));
        }

        public static function enabled() {
            return (bool) apply_filters('pdfp_remote_proxy', true);
        }

        /**
         * Get the same-origin proxy URL for $url, or '' when none is needed or allowed.
         * Only hosts on the allow-list are signed, so a Contributor previewing a block (or an Author)
         * cannot point the server at a new website. Editors and Admins may, and publishing approves it.
         */
        public static function proxy_url($url) {
            $url = self::normalise($url);
            if ('' === $url || !self::enabled() || self::is_local($url)) {
                return '';
            }
            if (self::is_drive($url)) {
                return '';
            }
            // The template samples are a fixed list of the plugin's own files, so they need no approval.
            if (!self::is_allowed($url) && !self::can_approve() && !\PDFPro\Admin\PDFP_Templates::is_sample_pdf($url)) {
                return '';
            }

            return add_query_arg(
                array('u' => self::encode($url), 'sig' => self::sign($url)),
                rest_url('pdfp/v1/remote')
            );
        }

        /** Get the local copy URL of $url for the Templates preview. */
        public static function copy_url($url) {
            $path = self::enabled() ? self::copy_path($url) : '';
            return '' !== $path ? (new self())->file_url($path) : '';
        }

        /** Get the path of this server's copy of $url, downloading it when needed ('' when it cannot). */
        public static function copy_path($url) {
            $url = self::normalise($url);
            if ('' === $url || self::is_local($url) || self::is_drive($url)) {
                return '';
            }

            $self = new self();
            $fresh = function () use ($self, $url) {
                clearstatcache();
                $cached = $self->cached_file($url);
                return ($cached && (time() - filemtime($cached)) <= self::CACHE_TTL) ? $cached : '';
            };

            $cached = $fresh();
            if ('' === $cached && false === get_transient($self->fail_key($url))) {
                $lock = 'pdfp_remote_lock_' . self::sign($url);
                // Another request is already downloading it: don't hold this one open waiting. The caller
                // falls back to the original link (or the older copy below) and the next request finds it ready.
                if (!get_transient($lock)) {
                    set_transient($lock, 1, MINUTE_IN_SECONDS);
                    $result = $self->download($url);
                    delete_transient($lock);
                    if (is_wp_error($result)) {
                        $data = $result->get_error_data();
                        set_transient($self->fail_key($url), is_array($data) ? ($data['reason'] ?? 'unavailable') : 'unavailable', self::FAIL_TTL);
                    } else {
                        $cached = $result;
                    }
                }
            }
            if ('' === $cached) {
                $cached = $self->cached_file($url);
            }

            return (string) $cached;
        }

        public function sign_for_editor(\WP_REST_Request $request) {
            $url = self::normalise((string) $request->get_param('url'));
            if ('' === $url || self::is_local($url) || self::is_drive($url)) {
                return rest_ensure_response(array('url' => ''));
            }

            if (!self::is_allowed($url) && !self::can_approve()) {
                return rest_ensure_response(array(
                    'url' => '',
                    'blocked' => true,
                    'host' => self::host_of($url),
                ));
            }

            delete_transient($this->fail_key($url));
            return rest_ensure_response(array('url' => self::proxy_url($url)));
        }

        /** Can the current user approve a new host (by previewing it now, and by publishing it)? */
        private static function can_approve() {
            return current_user_can('edit_others_posts');
        }

        private static function host_of($url) {
            return strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        }

        /** Is $url's host on the allow-list? */
        public static function is_allowed($url) {
            $host = self::host_of($url);
            return '' !== $host && in_array($host, self::allowed_hosts(), true);
        }

        /** The allow-list, filled once from the hosts existing content already uses. */
        public static function allowed_hosts() {
            if (!get_option(self::SEEDED_OPTION)) {
                self::seed();
            }
            $options = get_option('fpdf_option');
            return self::parse_hosts(is_array($options) ? ($options[self::HOSTS_FIELD] ?? '') : '');
        }

        /** Text (one per line, commas or spaces also fine, URLs reduced to their host) → clean host list. */
        public static function parse_hosts($raw) {
            $hosts = array();
            foreach (preg_split('/[\s,]+/', strtolower((string) $raw)) as $item) {
                if ('' === $item) {
                    continue;
                }
                if (false !== strpos($item, '/')) {
                    $item = (string) wp_parse_url((0 === strpos($item, 'http') ? '' : 'https://') . $item, PHP_URL_HOST);
                }
                if (preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $item)) {
                    $hosts[] = $item;
                }
            }
            return array_values(array_unique($hosts));
        }

        /** Add hosts to the list (kept in the settings field, so Admins see and can edit it). */
        public static function add_hosts($hosts) {
            $options = get_option('fpdf_option');
            $options = is_array($options) ? $options : array();
            $current = self::parse_hosts($options[self::HOSTS_FIELD] ?? '');
            $merged = array_values(array_unique(array_merge($current, self::parse_hosts(implode("\n", (array) $hosts)))));

            if ($merged !== $current) {
                $options[self::HOSTS_FIELD] = implode("\n", $merged);
                update_option('fpdf_option', $options);
            }
        }

        /** Remote hosts (not this site, not Google Drive) among $files. */
        private static function remote_hosts($files) {
            $hosts = array();
            foreach ((array) $files as $file) {
                $url = self::normalise($file);
                if ('' !== $url && !self::is_local($url) && !self::is_drive($url)) {
                    $hosts[] = self::host_of($url);
                }
            }
            return array_filter($hosts);
        }

        /** Every PDF file one post embeds: blocks and [pdf_embed] in its content, a poster's file, Elementor widgets. */
        private static function post_files($post_id, $content = null) {
            $post_id = (int) $post_id;
            $content = null === $content ? (string) get_post_field('post_content', $post_id) : (string) $content;
            $files = \PDFPro\Helper\PDFP_Functions::pdfp_extract_embed_files($content);

            if ('pdfposter' === get_post_type($post_id)) {
                $meta = get_post_meta($post_id, '_fpdf', true);
                if (is_array($meta) && !empty($meta['source']) && is_string($meta['source'])) {
                    $files[] = $meta['source'];
                }
            }

            $elementor = get_post_meta($post_id, '_elementor_data', true);
            if (is_string($elementor) && false !== strpos($elementor, 'file_url')) {
                $elementor = json_decode($elementor, true);
            }
            if (is_array($elementor)) {
                // The widget stores its link as file_url => array('url' => ...).
                $stack = array($elementor);
                while ($stack) {
                    $node = array_pop($stack);
                    foreach ($node as $key => $value) {
                        if ('file_url' === $key && is_array($value) && !empty($value['url']) && is_string($value['url'])) {
                            $files[] = $value['url'];
                        } elseif (is_array($value)) {
                            $stack[] = $value;
                        }
                    }
                }
            }

            return $files;
        }

        /** Once, after updating: trust every host existing content already embeds, so nothing that works today stops. */
        private static function seed() {
            update_option(self::SEEDED_OPTION, 1, true);

            global $wpdb;
            $hosts = array();
            $last = 0;

            do {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $ids = $wpdb->get_col($wpdb->prepare(
                    "SELECT DISTINCT p.ID FROM {$wpdb->posts} p
                     LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key IN ('_fpdf', '_elementor_data')
                     WHERE p.ID > %d AND p.post_status NOT IN ('trash', 'auto-draft', 'inherit')
                       AND (p.post_type = 'pdfposter'
                            OR p.post_content LIKE %s OR p.post_content LIKE %s
                            OR (m.meta_key = '_elementor_data' AND m.meta_value LIKE %s))
                     ORDER BY p.ID ASC LIMIT 200",
                    $last,
                    '%' . $wpdb->esc_like('pdfp/pdfposter') . '%',
                    '%' . $wpdb->esc_like('[pdf_embed') . '%',
                    '%' . $wpdb->esc_like('file_url') . '%'
                ));

                foreach ($ids as $id) {
                    $hosts = array_merge($hosts, self::remote_hosts(self::post_files($id)));
                    $last = max($last, (int) $id);
                }
            } while (count($ids) === 200);

            if ($hosts) {
                self::add_hosts($hosts);
            }
        }

        /** Publishing as an Editor/Admin approves the remote hosts the post embeds. */
        public function approve_on_publish($post_id, $post) {
            if (!$post instanceof \WP_Post || wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
                return;
            }
            if (!in_array($post->post_status, array('publish', 'future', 'private'), true) || !self::can_approve()) {
                return;
            }
            $hosts = self::remote_hosts(self::post_files($post_id, $post->post_content));
            if ($hosts) {
                self::add_hosts($hosts);
            }
        }

        /** Same for a page saved from Elementor. */
        public function approve_on_elementor_save($document) {
            if (!is_object($document) || !method_exists($document, 'get_main_id')) {
                return;
            }
            $post = get_post((int) $document->get_main_id());
            if ($post) {
                $this->approve_on_publish($post->ID, $post);
            }
        }

        public function serve(\WP_REST_Request $request) {
            $url = self::decode((string) $request->get_param('u'));

            if ('' === $url || !self::enabled() || !hash_equals(self::sign($url), (string) $request->get_param('sig'))) {
                return new \WP_Error('pdfp_remote_forbidden', 'Invalid signature.', array('status' => 403));
            }

            $cached = $this->cached_file($url);

            if (!$cached || (time() - filemtime($cached)) > self::CACHE_TTL) {
                $failed = get_transient($this->fail_key($url));
                $fresh = is_string($failed) && isset(self::REASONS[$failed]) ? self::failure($failed) : $this->download($url);

                if (is_wp_error($fresh)) {
                    if (false === $failed) {
                        set_transient($this->fail_key($url), $fresh->get_error_data()['reason'], self::FAIL_TTL);
                    }
                    if (!$cached || 'pdfp_remote_unavailable' !== $fresh->get_error_code()) {
                        if ($cached) {
                            $this->purge($url);
                        }
                        return $this->error_response($fresh);
                    }
                } else {
                    $cached = $fresh;
                    delete_transient($this->fail_key($url));
                }
            }

            $response = new \WP_REST_Response(null, 302);
            $response->header('Location', $this->file_url($cached));
            $response->header('Cache-Control', 'no-store');

            return $response;
        }

        /** Fetch $url into the cache. */
        private function download($url) {
            $dir = $this->entry_dir($url);
            if (!wp_mkdir_p($dir)) {
                return new \WP_Error('pdfp_remote_unavailable', 'Cache directory is not writable.', array('status' => 500, 'reason' => 'unavailable'));
            }
            $this->protect_root();

            $tmp = trailingslashit($dir) . '.download-' . wp_generate_password(12, false);
            $max_bytes = (int) apply_filters('pdfp_remote_max_bytes', self::MAX_BYTES);

            $result = wp_safe_remote_get($url, array(
                'timeout' => self::TIMEOUT,
                'stream' => true,
                'filename' => $tmp,
                'limit_response_size' => $max_bytes + 1,
                'user-agent' => Utils::http_user_agent(),
            ));

            $reason = $this->inspect($result, $tmp, $max_bytes);
            if ('' !== $reason) {
                wp_delete_file($tmp);
                Utils::filesystem()->rmdir($dir);
                return self::failure($reason);
            }

            return $this->store($tmp, $dir, $this->filename_from($result, $url));
        }

        /** '' for a usable PDF, else a reason from REASONS. */
        private function inspect($result, $tmp, $max_bytes) {
            if (!is_array($result)) {
                return 'unreachable';
            }

            $code = (int) wp_remote_retrieve_response_code($result);
            $readable = is_file($tmp) && is_readable($tmp);
            $size = $readable ? (int) filesize($tmp) : 0;
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the first 1 KB of a local temp file, to check the PDF signature.
            $head = $readable ? (string) file_get_contents($tmp, false, null, 0, 1024) : '';

            if ($size > $max_bytes) {
                return 'too_large';
            }
            if (200 === $code && false !== strpos($head, '%PDF-')) {
                return '';
            }
            if (401 === $code || 403 === $code) {
                return 'forbidden';
            }
            if (404 === $code || 410 === $code) {
                return 'not_found';
            }
            if ($code >= 500 || 0 === $code || 429 === $code) {
                return 'unavailable';
            }

            return 'not_pdf';
        }

        private function store($tmp, $dir, $name) {
            foreach (self::files(trailingslashit($dir) . '*.pdf') as $old) {
                if (basename($old) !== $name) {
                    wp_delete_file($old);
                }
            }

            $target = trailingslashit($dir) . $name;
            $fs = Utils::filesystem();
            if (!$fs->move($tmp, $target, true)) {
                wp_delete_file($tmp);
                return new \WP_Error('pdfp_remote_unavailable', 'Could not store the file.', array('status' => 500, 'reason' => 'unavailable'));
            }
            $fs->chmod($target, 0644);

            $this->sweep();
            $this->enforce_cap($dir);

            return $target;
        }

        /** The server's filename, else the link's, made safe -- the Download button keeps it. */
        private function filename_from($result, $url) {
            $disposition = (string) wp_remote_retrieve_header($result, 'content-disposition');
            $name = '';

            if (preg_match("/filename\\*=UTF-8''([^;]+)/i", $disposition, $m)) {
                $name = rawurldecode($m[1]);
            } elseif (preg_match('/filename="?([^";]+)"?/i', $disposition, $m)) {
                $name = $m[1];
            }
            if ('' === $name) {
                $name = rawurldecode(basename((string) wp_parse_url($url, PHP_URL_PATH)));
            }

            $name = sanitize_file_name($name);
            if ('' === $name || 'pdf' !== strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
                $name = ('' === $name ? 'document' : $name) . '.pdf';
            }

            return $name;
        }

        private static function failure($reason) {
            $temporary = 'temporary' === self::REASONS[$reason];

            return new \WP_Error(
                $temporary ? 'pdfp_remote_unavailable' : 'pdfp_remote_refused',
                $temporary ? 'The other website could not be reached.' : 'The other website did not return a PDF.',
                array('status' => 502, 'reason' => $reason)
            );
        }

        private function error_response(\WP_Error $error) {
            $response = rest_convert_error_to_response($error);
            $response->header('X-PDFP-Remote-Error', (string) ($error->get_error_data()['reason'] ?? 'unavailable'));
            $response->header('Cache-Control', 'no-store');

            return $response;
        }

        /** An absolute http(s) URL, or ''. */
        private static function normalise($url) {
            $url = trim((string) $url);
            if (0 === strpos($url, '//')) {
                $url = 'https:' . $url;
            }
            if (!preg_match('#^https?://#i', $url)) {
                return '';
            }
            return esc_url_raw($url);
        }

        /** Already on this site (home or site URL host): the browser can fetch it directly. */
        /** Google Drive links are left alone. */
        private static function is_drive($url) {
            $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
            return in_array($host, array('drive.google.com', 'docs.google.com', 'drive.usercontent.google.com'), true);
        }

        private static function is_local($url) {
            $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
            $own = array_filter(array(
                strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST)),
                strtolower((string) wp_parse_url(site_url(), PHP_URL_HOST)),
            ));
            return '' === $host || in_array($host, $own, true);
        }

        private static function encode($url) {
            return rtrim(strtr(base64_encode($url), '+/', '-_'), '=');
        }

        private static function decode($value) {
            $raw = base64_decode(strtr($value, '-_', '+/'), true);
            return is_string($raw) ? self::normalise($raw) : '';
        }

        private static function sign($url) {
            return substr(hash_hmac('sha256', 'remote|' . $url, wp_salt('nonce')), 0, 32);
        }

        private function fail_key($url) {
            return 'pdfp_remote_fail_' . self::sign($url);
        }

        private function root_dir() {
            return trailingslashit(wp_get_upload_dir()['basedir']) . self::CACHE_DIR;
        }

        /** Keyed by the signature, so the folder name reveals nothing and cannot be guessed. */
        private function entry_dir($url) {
            return trailingslashit($this->root_dir()) . self::sign($url);
        }

        private function cached_file($url) {
            $files = self::files(trailingslashit($this->entry_dir($url)) . '*.pdf');
            return !empty($files) ? $files[0] : '';
        }

        private function purge($url) {
            foreach (self::files(trailingslashit($this->entry_dir($url)) . '*') as $file) {
                wp_delete_file($file);
            }
            Utils::filesystem()->rmdir($this->entry_dir($url));
        }

        /** Drop copies nobody has refreshed in a week -- the embed was removed or changed. */
        private function sweep() {
            foreach (self::files(trailingslashit($this->root_dir()) . '*', GLOB_ONLYDIR) as $dir) {
                $files = self::files($dir . '/*.pdf');
                if (empty($files) || (time() - filemtime($files[0])) > self::STALE_AFTER) {
                    foreach (self::files($dir . '/*') as $file) {
                        wp_delete_file($file);
                    }
                    Utils::filesystem()->rmdir($dir);
                }
            }
        }

        /** Keep cached copies under the size cap, dropping the oldest first. */
        private function enforce_cap($keep_dir) {
            $cap = (int) apply_filters('pdfp_remote_cache_max_bytes', self::CACHE_MAX_BYTES);
            if ($cap <= 0) {
                return;
            }

            $entries = array();
            $total = 0;
            foreach (self::files(trailingslashit($this->root_dir()) . '*', GLOB_ONLYDIR) as $dir) {
                $size = 0;
                $mtime = 0;
                foreach (self::files($dir . '/*.pdf') as $file) {
                    $size += (int) filesize($file);
                    $mtime = max($mtime, (int) filemtime($file));
                }
                $total += $size;
                $entries[] = array('dir' => $dir, 'size' => $size, 'mtime' => $mtime);
            }
            if ($total <= $cap) {
                return;
            }

            usort($entries, function ($a, $b) {
                return $a['mtime'] - $b['mtime'];
            });
            foreach ($entries as $entry) {
                if ($total <= $cap) {
                    break;
                }
                if (untrailingslashit($entry['dir']) === untrailingslashit($keep_dir)) {
                    continue;
                }
                foreach (self::files($entry['dir'] . '/*') as $file) {
                    wp_delete_file($file);
                }
                Utils::filesystem()->rmdir($entry['dir']);
                $total -= $entry['size'];
            }
        }

        private function protect_root() {
            $index = trailingslashit($this->root_dir()) . 'index.php';
            if (!file_exists($index)) {
                Utils::filesystem()->put_contents($index, "<?php\n// Silence is golden.\n");
            }
        }

        private function file_url($path) {
            $uploads = wp_get_upload_dir();
            $relative = ltrim(substr($path, strlen(trailingslashit($uploads['basedir']))), '/');

            return trailingslashit($uploads['baseurl']) . implode('/', array_map('rawurlencode', explode('/', $relative)));
        }

        private static function files($pattern, $flags = 0) {
            $files = glob($pattern, $flags);
            return is_array($files) ? $files : array();
        }
    }
}

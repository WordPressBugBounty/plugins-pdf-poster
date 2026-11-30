<?php

namespace PDFPro\Rest;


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
                    return current_user_can('upload_files');
                },
                'args' => array(
                    'url' => array('type' => 'string', 'required' => true),
                ),
            ));
        }

        public static function enabled() {
            return (bool) apply_filters('pdfp_remote_proxy', true);
        }

        /** Get the same-origin proxy URL for $url, or '' when none is needed. */
        public static function proxy_url($url) {
            $url = self::normalise($url);
            if ('' === $url || !self::enabled() || self::is_local($url)) {
                return '';
            }
            if (self::is_drive($url)) {
                return '';
            }

            return add_query_arg(
                array('u' => self::encode($url), 'sig' => self::sign($url)),
                rest_url('pdfp/v1/remote')
            );
        }

        /** Get the local copy URL of $url for the Templates preview. */
        public static function copy_url($url, $fetch = true) {
            $url = self::normalise($url);
            if ('' === $url || !self::enabled() || self::is_local($url) || self::is_drive($url)) {
                return '';
            }

            $self = new self();
            $fresh = function () use ($self, $url) {
                clearstatcache();
                $cached = $self->cached_file($url);
                return ($cached && (time() - filemtime($cached)) <= self::CACHE_TTL) ? $cached : '';
            };

            $cached = $fresh();
            if ('' === $cached && $fetch && false === get_transient($self->fail_key($url))) {
                $lock = 'pdfp_remote_lock_' . self::sign($url);
                if (get_transient($lock)) {
                    for ($i = 0; $i < 80 && '' === $cached; $i++) {
                        usleep(250000);
                        $cached = $fresh();
                    }
                } else {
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

            return $cached ? $self->file_url($cached) : '';
        }

        public function sign_for_editor(\WP_REST_Request $request) {
            $url = self::normalise((string) $request->get_param('url'));
            if ('' !== $url) {
                delete_transient($this->fail_key($url));
            }
            return rest_ensure_response(array('url' => self::proxy_url($url)));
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
            ));

            $reason = $this->inspect($result, $tmp, $max_bytes);
            if ('' !== $reason) {
                @unlink($tmp);
                @rmdir($dir);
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
            $size = (int) @filesize($tmp);
            $head = (string) @file_get_contents($tmp, false, null, 0, 1024);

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
                    @unlink($old);
                }
            }

            $target = trailingslashit($dir) . $name;
            if (!@rename($tmp, $target)) {
                @unlink($tmp);
                return new \WP_Error('pdfp_remote_unavailable', 'Could not store the file.', array('status' => 500, 'reason' => 'unavailable'));
            }
            @chmod($target, 0644);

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
                @unlink($file);
            }
            @rmdir($this->entry_dir($url));
        }

        /** Drop copies nobody has refreshed in a week -- the embed was removed or changed. */
        private function sweep() {
            foreach (self::files(trailingslashit($this->root_dir()) . '*', GLOB_ONLYDIR) as $dir) {
                $files = self::files($dir . '/*.pdf');
                if (empty($files) || (time() - filemtime($files[0])) > self::STALE_AFTER) {
                    foreach (self::files($dir . '/*') as $file) {
                        @unlink($file);
                    }
                    @rmdir($dir);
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
                    $size += (int) @filesize($file);
                    $mtime = max($mtime, (int) @filemtime($file));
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
                    @unlink($file);
                }
                @rmdir($entry['dir']);
                $total -= $entry['size'];
            }
        }

        private function protect_root() {
            $index = trailingslashit($this->root_dir()) . 'index.php';
            if (!file_exists($index)) {
                @file_put_contents($index, "<?php\n// Silence is golden.\n");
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

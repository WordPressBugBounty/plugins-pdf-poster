<?php
namespace PDFPro\Helper;

if ( ! defined( 'ABSPATH' ) ) { exit; }

if (!class_exists('PDFPro\Helper\PDFP_Functions')) {
    class PDFP_Functions {

        protected static $meta = null;

        public static function i($array, $key1, $key2 = '', $default = false) {
            if (isset($array[$key1][$key2])) {
                return $array[$key1][$key2];
            } else if (isset($array[$key1])) {
                return $array[$key1];
            }
            return $default;
        }

        public static function isset($array, $key1, $default = false) {
            if (isset($array[$key1])) {
                return $array[$key1];
            }
            return $default;
        }

        public static function meta($id, $key, $default = null, $true = false) {
            $meta = metadata_exists('post', $id, '_fpdf') ? get_post_meta($id, '_fpdf', true) : '';
            if (isset($meta[$key]) && $meta != '') {
                if ($true == true) {
                    if ($meta[$key] == '1') {
                        return true;
                    } else if ($meta[$key] == '0') {
                        return false;
                    }
                } else {
                    return $meta[$key];
                }
            } else {
                return $default;
            }
        }

        /** Resolve a stored PDF reference to a URL this site can actually serve. */
        /** PDF Source keeps PDF links only: a .pdf file, a Google Drive / Dropbox link, or a Drive file in the Media Library (ccpigd). */
        public static function pdfp_sanitize_pdf_source($url) {
            $url = trim((string) $url);
            if ('' === $url) {
                return '';
            }
            $url = esc_url_raw($url, array('http', 'https'));
            if ('' === $url) {
                return '';
            }
            $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
            if (preg_match('/(^|\.)(drive|docs)\.google\.com$|(^|\.)dropbox(usercontent)?\.com$/', $host)) {
                return $url;
            }
            $path = strtolower(rawurldecode((string) wp_parse_url($url, PHP_URL_PATH)));
            $query = strtolower(rawurldecode((string) wp_parse_url($url, PHP_URL_QUERY)));
            if ('.pdf' === substr($path, -4) || preg_match('/\.pdf\b/', $query) || preg_match('#/ccpigd/(attachment|preview)/#', $path)) {
                return $url;
            }
            return '';
        }

        public static function pdfp_resolve_file_url($url, $attachment_id = 0) {
            $attachment_id = (int) $attachment_id;

            if ($attachment_id > 0 && 'attachment' === get_post_type($attachment_id)) {
                $resolved = wp_get_attachment_url($attachment_id);

                if (is_string($resolved) && '' !== $resolved
                    && self::pdfp_is_pdf_attachment($attachment_id, $resolved)
                    && self::pdfp_same_file_name($url, $resolved)) {
                    return $resolved;
                }
            }

            if (!is_string($url) || '' === $url) {
                return '';
            }

            return self::pdfp_safe_file_url(self::pdfp_rebase_uploads_url($url));
        }

        /** Allow only http, https or site-relative document URLs. */
        public static function pdfp_safe_file_url($url) {
            if (!is_string($url) || '' === trim($url)) {
                return '';
            }

            return esc_url_raw($url, array('http', 'https'));
        }

        /** Do the stored URL and the attachment's URL name the same file? */
        private static function pdfp_same_file_name($url, $resolved) {
            if (!is_string($url) || '' === trim($url)) {
                return true;
            }

            $stored = wp_parse_url($url, PHP_URL_PATH);
            $actual = wp_parse_url($resolved, PHP_URL_PATH);

            if (!is_string($stored) || !is_string($actual)) {
                return true;
            }

            return wp_basename(rawurldecode($stored)) === wp_basename(rawurldecode($actual));
        }

        /** Does this attachment id still name a PDF? */
        private static function pdfp_is_pdf_attachment($attachment_id, $url) {
            $mime = get_post_mime_type($attachment_id);

            if (is_string($mime) && in_array(strtolower($mime), array('application/pdf', 'application/x-pdf'), true)) {
                return true;
            }

            $path = wp_parse_url($url, PHP_URL_PATH);

            return is_string($path) && 'pdf' === strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        }

        /** Point a stale uploads URL at this install's uploads directory. */
        private static function pdfp_rebase_uploads_url($url) {
            $uploads = wp_get_upload_dir();

            if (!empty($uploads['error']) || empty($uploads['baseurl']) || empty($uploads['basedir'])) {
                return $url;
            }

            $path = wp_parse_url($url, PHP_URL_PATH);
            if (!is_string($path) || '' === $path) {
                return $url;
            }

            $marker = '/uploads/';
            $at = strrpos($path, $marker);
            if (false === $at) {
                return $url;
            }

            $relative = ltrim(substr($path, $at + strlen($marker)), '/');
            if ('' === $relative || false !== strpos($relative, '..')) {
                return $url;
            }

            $repaired = self::pdfp_unmangle_json_escapes($relative);

            $rebased = trailingslashit($uploads['baseurl']) . $relative;
            if (null === $repaired && $rebased === $url) {
                return $url;
            }

            $basedir = trailingslashit($uploads['basedir']);

            if (file_exists($basedir . rawurldecode($relative))) {
                return $rebased;
            }

            if (null !== $repaired && file_exists($basedir . rawurldecode($repaired))) {
                return trailingslashit($uploads['baseurl']) . $repaired;
            }

            return $url;
        }

        /** Restore JSON unicode escapes stripped by stripslashes(). */
        private static function pdfp_unmangle_json_escapes($relative) {
            if (!preg_match('/u[0-9a-fA-F]{4}/', $relative)) {
                return null;
            }

            $decoded = preg_replace_callback(
                '/(?:u[0-9a-fA-F]{4})+/',
                static function ($matches) {
                    $json = json_decode('"' . preg_replace('/u([0-9a-fA-F]{4})/', '\\\\u$1', $matches[0]) . '"');

                    return is_string($json) ? $json : $matches[0];
                },
                $relative
            );

            return (is_string($decoded) && $decoded !== $relative) ? $decoded : null;
        }

        /** scrambel data removed (premium only) */
        public static function scramble__premium_only($do = 'encode', $data = '') {
            return $data;
        }

        /** Detect Browser */
        public static function getBrowser() {
            $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
            $browser = "N/A";
            $browsers = array(
                '/msie/i' => 'Internet explorer',
                '/firefox/i' => 'Firefox',
                '/safari/i' => 'Safari',
                '/chrome/i' => 'Chrome',
                '/edge/i' => 'Edge',
                '/Edg/i' => 'Edge',
                '/opera/i' => 'Opera',
                '/mobile/i' => 'Mobile browser'
            );

            foreach ($browsers as $regex => $value) {
                if (preg_match($regex, $user_agent)) {
                    $browser = $value;
                }
            }

            return $browser;
        }

        public static function generate_pdf_poster_block($id) {

            if (!function_exists('pdfp__get_post_meta')) {
                return [
                    'blockName' => 'pdfp/pdfposter',
                ];
            }

            return self::pdfp_block_from_meta(pdfp__get_post_meta($id, '_fpdf', true), (int) $id, get_the_title($id));
        }

        /** The poster block for a set of `_fpdf` metabox values. */
        public static function pdfp_block_from_meta(callable $meta, $id = 0, $title = '') {
            $height = $meta('height', ['height' => 1122, 'unit' => 'px']);
            $width = $meta('width', ['width' => 100, 'unit' => '%']);
            $height_tablet = $meta('height_tablet', ['height' => 700, 'unit' => 'px']);
            $height_mobile = $meta('height_mobile', ['height' => 500, 'unit' => 'px']);
            $width_tablet = $meta('width_tablet', ['width' => 100, 'unit' => '%']);
            $width_mobile = $meta('width_mobile', ['width' => 100, 'unit' => '%']);

            $responsive_height = [
                'desktop' => $height['height'] . $height['unit'],
                'tablet' => $height_tablet['height'] . $height_tablet['unit'],
                'mobile' => $height_mobile['height'] . $height_mobile['unit'],
            ];

            $responsive_width = [
                'desktop' => $width['width'] . $width['unit'],
                'tablet' => $width_tablet['width'] . $width_tablet['unit'],
                'mobile' => $width_mobile['width'] . $width_mobile['unit'],
            ];

            $attrs = [
                'uniqueId' => wp_unique_id('pdf-poster'),
                'posterId' => (int) $id,
                'file' => self::pdfp_resolve_file_url($meta('source', ''), (int) $meta('source_id', 0, false)),
                'title' => $title,
                'height' => $responsive_height,
                'width' => $responsive_width,
                'print' => $meta('print', false, true),
                'showName' => $meta('show_filename', '1', true),
                'downloadButton' => $meta('show_download_btn', false, true),
                'downloadButtonText' => $meta('download_btn_text', 'Download File'),
                'fullscreenButton' => $meta('view_fullscreen_btn', '1', true),
                'fullscreenButtonText' => $meta('fullscreen_btn_text', 'View Fullscreen'),
                'newWindow' => $meta('new_window', false, true),
                'actionsPosition' => $meta('actions_position', 'top'),
                'protect' => $meta('protect', false, true),
                'keyboardNav' => $meta('keyboard_nav', false, true),
                'rtlMode' => $meta('rtl_mode', 'off'),
                'themeMode' => $meta('theme_mode', 'light'),
                'annotationMode' => $meta('annotation_mode', true, true),
                'openLinksInNewTab' => $meta('open_links_in_new_tab', false, true),
                'progressiveLoading' => $meta('progressive_loading', true, true),
                'defaultBrowser' => $meta('default_browser', false, true),
                'adobeEmbedder' => self::pdfp_resolve_viewer($meta('viewer', 'default', false)),
                'flipbookSourceType' => $meta('flipbook_source_type', 'pdf', false),
                'flipbookSound' => $meta('flipbook_sound', true, true),
            ];

            $fb_images_raw = $meta('flipbook_images', '', false);
            $fb_image_urls = [];
            if (!empty($fb_images_raw)) {
                $fb_ids = is_array($fb_images_raw) ? $fb_images_raw : explode(',', $fb_images_raw);
                foreach ($fb_ids as $fb_img_id) {
                    $fb_img_id = (int) trim($fb_img_id);
                    if (!$fb_img_id) {
                        continue;
                    }
                    $fb_img_url = wp_get_attachment_image_url($fb_img_id, 'full');
                    if ($fb_img_url) {
                        $fb_image_urls[] = $fb_img_url;
                    }
                }
            }
            $attrs['flipbookImages'] = $fb_image_urls;

            $popupBtnPadding = $meta('popup_btn_padding', ["top" => 10, "right" => 20, "bottom" => 10, "left" => 20]);
            $attrs['btnStyles'] = [
                "background" => $meta('popup_btn_bg', '#1e73be'),
                "color" => $meta('popup_btn_color', '#ffffff'),
                "fontSize" => $meta('popup_btn_font_size', 1) . 'rem',
                "padding" => $popupBtnPadding
            ];

            $attrs['additional'] = [
                'ID' => '',
                'Class' => $meta('custom_class', '', false),
                'CSS' => $meta('custom_css', '', false),
            ];

            $popup_image_height = $meta('popup_image_height', ['height' => 200, 'unit' => 'px']);
            $popup_image_width = $meta('popup_image_width', ['width' => 300, 'unit' => 'px']);
            $popup_image = $meta('popup_image', []);
            $popup_image = is_array($popup_image) ? ($popup_image['url'] ?? '') : $popup_image;

            $attrs['popupOptions'] = [
                "enabled" => $meta('popup', 0, true),
                "text" => $meta('popup_btn_text', 'Open PDF'),
                "triggerType" => $meta('popup_trigger_type', 'button'),
                "image" => $popup_image,
                "imageHeight" => $popup_image_height['height'] . $popup_image_height['unit'],
                "imageWidth" => $popup_image_width['width'] . $popup_image_width['unit'],
                "imagePdfIcon" => $meta('popup_image_pdf_icon', true, true),
                "triggerAlignment" => $meta('popup_trigger_alignment', 'center'),
                "btnStyle" => $attrs['btnStyles']
            ];

            $attrs['coverFirst'] = $meta('cover_first', 'default');
            $attrs['coverButtonText'] = (string) $meta('cover_btn_text', '');
            $attrs['coverPdfId'] = (int) $meta('source_id', 0, false);

            $wm_image = $meta('watermark_image', []);
            $attrs['watermark'] = self::pdfp_watermark_resolve([
                'enabled'    => $meta('watermark_enable', false, true),
                'markType'   => $meta('watermark_type', 'text', false),
                'theme'      => $meta('watermark_theme', 'confidential', false),
                'text'       => $meta('watermark_text', 'CONFIDENTIAL', false),
                'image'      => is_array($wm_image) ? ($wm_image['url'] ?? '') : $wm_image,
                'imageStyle' => $meta('watermark_image_style', 'grayscale', false),
                'color'      => $meta('watermark_color', '#808080', false),
                'coverage'   => $meta('watermark_coverage', 'normal', false),
                'position'   => $meta('watermark_position', 'center', false),
                'strength'   => $meta('watermark_strength', 'subtle', false),
                'size'       => $meta('watermark_size', 'medium', false),
                'angle'      => $meta('watermark_angle', 'diagonal', false),
                'apply'      => (array) $meta('watermark_apply', ['screen'], false),
                'pages'      => $meta('watermark_pages', 'all', false),
                'audience'   => $meta('watermark_audience', 'everyone', false),
                'antileak'   => $meta('watermark_antileak', false, true),
                'stamp'      => $meta('watermark_stamp', false, true),
                'lock'       => $meta('watermark_lock', false, true),
            ], $id);

            $attrs['socialShare'] = [
                'enabled' => $meta('social_share', false, true),
                'facebook' => $meta('social_share_facebook', true, true),
                'twitter' => $meta('social_share_twitter', true, true),
                'linkedin' => $meta('social_share_linkedin', true, true),
                'pinterest' => $meta('social_share_pinterest', true, true),
                'mailto' => $meta('social_share_mailto', true, true),
                'position' => $meta('social_share_position', 'top', false),
            ];

            return [
                "blockName" => "pdfp/pdfposter",
                "attrs" => $attrs
            ];
        }

        public function isUnsupportedDevice() {
            $userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';

            $isIPad = stripos($userAgent, 'iPad') !== false;

            $isIPhone6 = stripos($userAgent, 'iPhone') !== false &&
                isset($_SERVER['HTTP_USER_AGENT']) &&
                preg_match('/iPhone OS [0-10]\/', $userAgent) &&
                stripos($userAgent, '375x667') !== false;

            if ($isIPad) {
                return true;
            } elseif ($isIPhone6) {
                return true;
            } else {
                return false;
            }
        }

        public static function pdfp_pro_title($title, $badge = 'PRO') {

            if ($badge == 'New') {
                return '
                <div class="pdfp-field-title">
                    <h4>' . esc_html($title) . '</h4>
                    <span class="pdfp-new-badge">' . esc_html($badge) . '</span>
                </div>
            ';
            } else {
                return '
                <div class="pdfp-field-title">
                    <h4>' . esc_html($title) . '</h4>
                    <span class="pdfp-pro-badge">' . esc_html($badge) . '</span>
                </div>
            ';
            }
        }

        public static function pdfp_new_badge($label = 'NEW') {
            return '<span class="pdfp-new-badge">' . esc_html($label) . '</span>';
        }


        /** Put a badge on an admin submenu entry that is already registered. */
        public static function pdfp_badge_submenu($parent_slug, $menu_slug, $title_html)
        {
            if (empty($GLOBALS['submenu'][$parent_slug]) || !is_array($GLOBALS['submenu'][$parent_slug])) {
                return false;
            }

            foreach ($GLOBALS['submenu'][$parent_slug] as $index => $item) {
                if (isset($item[2]) && $item[2] === $menu_slug) {
                    $GLOBALS['submenu'][$parent_slug][$index][0] = $title_html;
                    return true;
                }
            }

            return false;
        }

        /** Standalone PRO badge for a single locked option inside an otherwise usable field. */
        public static function pdfp_pro_badge($label = 'PRO') {
            return '<span class="pdfp-pro-badge">' . esc_html($label) . '</span>';
        }



        /** Is the dFlip flipbook engine available in this build? */
        public static function pdfp_has_flipbook_engine() {
            static $has = null;

            if ($has === null) {
                $has = file_exists(PDFPRO_PATH . 'assets/dflip/js/dflip.min.js');
            }

            return $has;
        }

        /** Render the empty state for an embed with no document. */
        public static function pdfp_empty_state($context = 'block', $args = array())
        {
            static $styled = false;

            $width = isset($args['width']) && is_string($args['width']) && $args['width'] !== '' ? $args['width'] : '100%';
            $theme = isset($args['theme']) && in_array($args['theme'], array('light', 'dark', 'auto'), true) ? $args['theme'] : 'light';
            $poster_id = isset($args['poster_id']) ? absint($args['poster_id']) : 0;
            $align = isset($args['align']) && is_string($args['align']) && $args['align'] !== '' ? $args['align'] : 'none';
            $class = isset($args['class']) && is_string($args['class']) ? trim($args['class']) : '';

            $hint = '';
            if (is_user_logged_in() && current_user_can('edit_posts')) {
                switch ($context) {
                    case 'shortcode':
                        $hint = esc_html__('Add a PDF link to the shortcode, for example:', 'pdf-poster')
                            . ' <code>[pdf_embed url="https://example.com/file.pdf"]</code>';
                        break;
                    case 'poster':
                        $hint = esc_html__('This PDF Poster has no PDF file yet. Add one in the poster settings.', 'pdf-poster');
                        $edit = $poster_id ? get_edit_post_link($poster_id, 'raw') : '';
                        if ($edit) {
                            $hint .= ' <a href="' . esc_url($edit) . '">' . esc_html__('Edit poster', 'pdf-poster') . ' &rarr;</a>';
                        }
                        break;
                    case 'elementor':
                        $hint = esc_html__('Choose a PDF from the media library or paste its URL in the widget settings.', 'pdf-poster');
                        break;
                    case 'elementor-poster':
                        $hint = esc_html__('Select a PDF Poster in the widget settings.', 'pdf-poster');
                        break;
                    default:
                        $hint = esc_html__('Select a PDF file in this block\'s settings to show it here.', 'pdf-poster');
                }
            }

            $out = '';
            if (!$styled) {
                $styled = true;
                $out .= '<style id="pdfp-empty-state-css">'
                    . '.pdfp_empty_wrap{box-sizing:border-box}'
                    . '.pdfp_empty_state{box-sizing:border-box;max-width:100%;min-width:min(100%,340px);margin:0 auto;min-height:240px;display:flex;align-items:center;justify-content:center;padding:36px 24px;text-align:center;border:1.5px dashed #cbd2dc;border-radius:12px;background:linear-gradient(180deg,#fafbfc 0%,#f2f4f7 100%);color:#475467;font-family:inherit;line-height:1.5}'
                    . '.pdfp_empty_state *{box-sizing:border-box}'
                    . '.pdfp_empty_inner{max-width:420px;display:flex;flex-direction:column;align-items:center;gap:10px}'
                    . '.pdfp_empty_icon{width:64px;height:64px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:#fff;box-shadow:0 1px 2px rgba(16,24,40,.06),0 4px 12px rgba(16,24,40,.08);color:#e5484d;margin-bottom:4px}'
                    . '.pdfp_empty_icon svg{width:30px;height:30px;display:block}'
                    . '.pdfp_empty_state .pdfp_empty_title{margin:0;padding:0;font-size:17px;font-weight:600;color:#1d2939;line-height:1.35}'
                    . '.pdfp_empty_state .pdfp_empty_text{margin:0;padding:0;font-size:14px;color:#667085}'
                    . '.pdfp_empty_state .pdfp_empty_hint{margin:6px 0 0;padding:8px 12px;font-size:13px;color:#475467;background:#fff;border:1px solid #e4e7ec;border-radius:8px}'
                    . '.pdfp_empty_hint strong{color:#1d2939}'
                    . '.pdfp_empty_hint code{font-size:12px;padding:1px 5px;border-radius:4px;background:#f2f4f7;color:#1d2939;word-break:break-all}'
                    . '.pdfp_empty_hint a{color:#146ef5;text-decoration:none;font-weight:500;white-space:nowrap}'
                    . '.pdfp_empty_hint a:hover{text-decoration:underline}'
                    . '.pdfp_empty_state.pdfp_empty_dark{background:linear-gradient(180deg,#24262b 0%,#1c1d21 100%);border-color:#44474f;color:#c4c7cf}'
                    . '.pdfp_empty_dark .pdfp_empty_icon{background:#2e3036;box-shadow:none}'
                    . '.pdfp_empty_state.pdfp_empty_dark .pdfp_empty_title{color:#f2f3f5}'
                    . '.pdfp_empty_state.pdfp_empty_dark .pdfp_empty_text{color:#9a9ea8}'
                    . '.pdfp_empty_state.pdfp_empty_dark .pdfp_empty_hint{background:#2e3036;border-color:#44474f;color:#c4c7cf}'
                    . '.pdfp_empty_dark .pdfp_empty_hint strong,.pdfp_empty_dark .pdfp_empty_hint code{color:#f2f3f5}'
                    . '.pdfp_empty_dark .pdfp_empty_hint code{background:#1c1d21}'
                    . '@media (prefers-color-scheme:dark){'
                    . '.pdfp_empty_state.pdfp_empty_auto{background:linear-gradient(180deg,#24262b 0%,#1c1d21 100%);border-color:#44474f;color:#c4c7cf}'
                    . '.pdfp_empty_auto .pdfp_empty_icon{background:#2e3036;box-shadow:none}'
                    . '.pdfp_empty_state.pdfp_empty_auto .pdfp_empty_title{color:#f2f3f5}'
                    . '.pdfp_empty_state.pdfp_empty_auto .pdfp_empty_text{color:#9a9ea8}'
                    . '.pdfp_empty_state.pdfp_empty_auto .pdfp_empty_hint{background:#2e3036;border-color:#44474f;color:#c4c7cf}}'
                    . '@media (max-width:480px){.pdfp_empty_state{min-height:200px;padding:28px 16px}}'
                    . '</style>';
            }

            $icon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
                . '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>'
                . '<polyline points="14 2 14 8 20 8"/>'
                . '<line x1="9.5" y1="13.5" x2="14.5" y2="18.5"/><line x1="14.5" y1="13.5" x2="9.5" y2="18.5"/></svg>';

            $out .= '<div class="pdfp_empty_wrap align' . esc_attr($align) . ($class !== '' ? ' ' . esc_attr($class) : '') . '">'
                . '<div class="pdfp_empty_state pdfp_empty_' . esc_attr($theme) . '" role="status" style="width:' . esc_attr($width) . '">'
                . '<div class="pdfp_empty_inner">'
                . '<span class="pdfp_empty_icon">' . $icon . '</span>'
                . '<p class="pdfp_empty_title">' . esc_html__('No PDF to display', 'pdf-poster') . '</p>'
                . '<p class="pdfp_empty_text">' . esc_html__('This document isn\'t available right now. Please check back later.', 'pdf-poster') . '</p>'
                . ($hint !== '' ? '<p class="pdfp_empty_hint"><strong>' . esc_html__('Only you can see this:', 'pdf-poster') . '</strong> ' . $hint . '</p>' : '')
                . '</div></div></div>';

            return apply_filters('pdfp_empty_state_html', $out, $context, $args);
        }

        /** Resolve the viewer engine, enforcing capability server-side. */
        public static function pdfp_resolve_viewer($viewer) {
            if ($viewer === true) {
                $viewer = 'adobe';
            } elseif ($viewer === false || $viewer === '' || $viewer === null) {
                $viewer = 'default';
            }

            if (in_array($viewer, array('flipbook', 'slider'), true) && self::pdfp_has_flipbook_engine()) {
                return $viewer;
            }

            return 'default';
        }


        /** Where every "go Pro" link in the admin points. */
        public static function pricing_url() {
            return admin_url('edit.php?post_type=pdfposter&page=pdf-poster#/pricing');
        }

        public static function upgrade_section() {
            return array(
                'type' => 'content',
                'content' => '<div class="pdfp-metabox-upgrade-section">' . esc_html__('The Ultimate PDF Embedder Plugin for WordPress, Loved by Over 20,000+ Users.', 'pdf-poster') . ' <a class="button button-bplugins" href="' . esc_url(self::pricing_url()) . '">' . esc_html__('Upgrade to PRO', 'pdf-poster') . '</a></div>'
            );
        }

        /** The small lock used on every gated row, inline so it needs no asset and inherits the row colour. */
        public static function lock_icon() {
            return '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true" focusable="false"><rect x="4" y="11" width="16" height="10" rx="1.5"></rect><path d="M8 11V7a4 4 0 0 1 8 0v4"></path></svg>';
        }

        /** The card that lists the settings a section keeps shut on the free build. */
        public static function pro_feature_list($features) {
            $features = array_filter((array) $features);
            $total = count($features);

            if (!$total) {
                return array('type' => 'content', 'content' => '');
            }

            $html = '<div class="pdfp-ledger pdfp-ledger--wide">
                <div class="pdfp-ledger__rule">
                    <span>' . esc_html__('Pro version', 'pdf-poster') . '</span>
                    <span>' . esc_html__('Locked', 'pdf-poster') . '</span>
                </div>

                <div class="pdfp-ledger__pad">
                    <h4 class="pdfp-ledger__title">' . sprintf(
                        /* translators: %d: number of settings in this section available only in the Pro version. */
                        esc_html(_n('%d setting the free build keeps shut.', '%d settings the free build keeps shut.', $total, 'pdf-poster')),
                        absint($total)
                    ) . '</h4>

                    <ul class="pdfp-ledger__rows">';

            foreach ($features as $feature) {
                $html .= '<li>' . self::lock_icon() . esc_html($feature) . '</li>';
            }

            $html .= '</ul>

                    <div class="pdfp-ledger__actions">
                        <a class="pdfp-ledger__cta" href="' . esc_url(self::pricing_url()) . '">'
                            . esc_html__('See Pro pricing', 'pdf-poster') .
                        '</a>
                        <p class="pdfp-ledger__foot">' . esc_html__('14-day refund policy', 'pdf-poster') . '</p>
                    </div>
                </div>
            </div>';

            return array(
                'type' => 'content',
                'content' => $html
            );
        }

        public static function quick_embed_shortcode() {
            return [
                'type' => 'content',
                'content' => '
                <div class="pdfp-quick-embed-shortcode-wrapper">
                    <div class="shortcode-container">
                        <code id="pdfp-shortcode-text">[pdf_embed url="your_file_url"]</code>
                        <button type="button" class="pdfp-copy-shortcode" data-shortcode=\'[pdf_embed url="your_file_url"]\'>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="copy-icon"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                            <span class="copy-text">' . __('Copy', 'pdf-poster') . '</span>
                        </button>
                    </div>
                    <p class="description">' . __('Copy and paste this shortcode into any page or post. Replace <code>your_file_url</code> with your actual PDF link.', 'pdf-poster') . '</p>
                </div>
            '
            ];
        }

        public static function upcoming_section() {
            return array(
                'type' => 'content',
                'content' => '<div class="pdfp-metabox-upcoming-section">' . esc_html__('This feature is coming soon. Stay tuned for updates!', 'pdf-poster') . '</div>'
            );
        }

        public static function pdfp_preset($key, $default = false) {
            $settings = get_option('fpdf_option');
            return $settings[$key] ?? $default;
        }


        /** All-time totals for one document, straight from the rollup table. */
        public static function pdfp_doc_totals($doc_key)
        {
            global $wpdb;

            $empty = array('views' => 0, 'downloads' => 0, 'prints' => 0, 'last_day' => null);

            if (!self::pdfp_is_doc_key($doc_key)) {
                return $empty;
            }

            $table = self::pdfp_stats_table();

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $row = $wpdb->get_row(
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "SELECT SUM(views) AS views, SUM(downloads) AS downloads, SUM(prints) AS prints, MAX(day) AS last_day, MAX(last_seen) AS last_seen FROM {$table} WHERE doc_id = %s",
                    $doc_key
                ),
                ARRAY_A
            );

            if (!$row) {
                return $empty;
            }

            return array(
                'views' => (int) $row['views'],
                'downloads' => (int) $row['downloads'],
                'prints' => (int) $row['prints'],
                'last_day' => $row['last_day'] ?: null,
                'last_seen' => $row['last_seen'] ?: null,
            );
        }

        /** TODAY's counters for one document. */
        public static function pdfp_doc_today($doc_key)
        {
            global $wpdb;

            $empty = array('views' => 0, 'downloads' => 0);

            if (!self::pdfp_is_doc_key($doc_key)) {
                return $empty;
            }

            $table = self::pdfp_stats_table();

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $row = $wpdb->get_row(
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "SELECT views, downloads FROM {$table} WHERE doc_id = %s AND day = %s",
                    $doc_key,
                    current_time('Y-m-d')
                ),
                ARRAY_A
            );

            if (!$row) {
                return $empty;
            }

            return array(
                'views' => (int) $row['views'],
                'downloads' => (int) $row['downloads'],
            );
        }

        /** The first day anything was ever counted, site-wide or for one document. */
        public static function pdfp_first_day($doc_key = '')
        {
            global $wpdb;

            $table = self::pdfp_stats_table();
            $doc = self::pdfp_is_doc_key($doc_key) ? $doc_key : '';

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $day = $doc
                ? $wpdb->get_var(
                    $wpdb->prepare(
                        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                        "SELECT MIN(day) FROM {$table} WHERE doc_id = %s",
                        $doc
                    )
                )
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                : $wpdb->get_var("SELECT MIN(day) FROM {$table}");

            return $day ? $day : null;
        }

        /** Today's counters for every SAVED poster, keyed by post id. */
        public static function pdfp_today_rows_by_post()
        {
            static $rows = null;

            if ($rows !== null) {
                return $rows;
            }

            global $wpdb;

            $rows = array();
            $table = self::pdfp_stats_table();

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $found = $wpdb->get_results(
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "SELECT post_id, views, downloads FROM {$table} WHERE day = %s AND post_id > 0",
                    current_time('Y-m-d')
                ),
                ARRAY_A
            );

            foreach ((array) $found as $row) {
                $rows[(int) $row['post_id']] = array(
                    'views' => (int) $row['views'],
                    'downloads' => (int) $row['downloads'],
                );
            }

            return $rows;
        }

        /** One line of provenance to sit under a "today" number. */
        public static function pdfp_counting_since_text($doc_key)
        {
            if (!self::pdfp_tracking_enabled()) {
                return __('Counting is switched off in Settings > Analytics.', 'pdf-poster');
            }

            $first = self::pdfp_first_day($doc_key);

            if (!$first) {
                return __('Counting is on. Nothing recorded for this document yet.', 'pdf-poster');
            }

            return sprintf(
                /* translators: %s: the date counting began, e.g. "12 September 2026" */
                __('Counting since %s. Resets at midnight, site time.', 'pdf-poster'),
                date_i18n(get_option('date_format'), strtotime($first))
            );
        }

        /** How much history is already recorded, and therefore how much a licence reads back. */
        public static function pdfp_recorded_history($doc_key = '')
        {
            global $wpdb;

            static $cache = array();

            $table = self::pdfp_stats_table();
            $doc = self::pdfp_is_doc_key($doc_key) ? $doc_key : '';
            $today = current_time('Y-m-d');

            if (isset($cache[$doc])) {
                return $cache[$doc];
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $row = $wpdb->get_row(
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "SELECT COUNT(DISTINCT day) AS days, COUNT(*) AS rows_count
                     FROM {$table} WHERE day < %s" . ($doc ? " AND doc_id = %s" : ""),
                    $doc ? array($today, $doc) : array($today)
                ),
                ARRAY_A
            );

            $cache[$doc] = array(
                'days' => isset($row['days']) ? (int) $row['days'] : 0,
                'rows' => isset($row['rows_count']) ? (int) $row['rows_count'] : 0,
                'firstDay' => self::pdfp_first_day($doc),
            );

            return $cache[$doc];
        }

        /** The locked-history block for the classic editor's side box. */
        public static function pdfp_locked_history_html($doc_key) {
            $days = (int) self::pdfp_recorded_history($doc_key)['days'];

            $lock = '<svg class="pdfp-insights-lockglyph" viewBox="0 0 9 11" aria-hidden="true" focusable="false">'
                . '<path d="M2 4.5V3.2a2.5 2.5 0 0 1 5 0v1.3" fill="none" stroke="currentColor" stroke-width="1.2" />'
                . '<rect x="1" y="4.5" width="7" height="5.5" fill="currentColor" />'
                . '</svg>';

            $html = '<a class="pdfp-insights-locked-history" href="' . esc_url(self::pricing_url()) . '">';

            $html .= '<span class="pdfp-insights-lockline">' . $lock . esc_html(
                $days > 0
                    ? sprintf(
                        /* translators: %s: number of days of history already recorded */
                        _n('%s day recorded', '%s days recorded', $days, 'pdf-poster'),
                        number_format_i18n($days)
                    )
                    : __('Recording now', 'pdf-poster')
            ) . '<em>' . esc_html__('example', 'pdf-poster') . '</em></span>';

            $html .= '<svg class="pdfp-insights-veil" viewBox="0 0 260 44" role="presentation">'
                . '<polyline fill="none" stroke="#146ef5" stroke-width="2" stroke-linejoin="round"'
                . ' stroke-linecap="round" points="4,33 25,26 46,30 67,19 88,24 109,13 130,21 151,11'
                . ' 172,17 193,9 214,15 235,7 256,13" />'
                . '</svg>';

            $html .= '<p class="pdfp-insights-note">' . esc_html(
                $days > 0
                    ? sprintf(
                        /* translators: %s: number of days of history already recorded */
                        _n(
                            'Your last %s day is recorded in your own database. Pro reads it back as totals, a 14-day trend, your best-performing documents and a report you can export.',
                            'Your last %s days are recorded in your own database. Pro reads them back as totals, a 14-day trend, your best-performing documents and a report you can export.',
                            $days,
                            'pdf-poster'
                        ),
                        number_format_i18n($days)
                    )
                    : __('Yesterday and earlier are being recorded in your own database. Pro reads them back as totals, trends and a report.', 'pdf-poster')
            ) . '</p>';

            return $html . '</a>';
        }

        /** Daily view counts for one document, most recent last, zero-filled. */
        public static function pdfp_doc_series($doc_key, $days = 14) {
            global $wpdb;

            $days = max(1, min(90, (int) $days));

            if (!self::pdfp_is_doc_key($doc_key)) {
                return array_fill(0, $days, 0);
            }

            $table = self::pdfp_stats_table();
            $to = current_time('Y-m-d');
            $from = gmdate('Y-m-d', strtotime($to . ' -' . ($days - 1) . ' day'));

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "SELECT day, SUM(views) AS views FROM {$table}
                     WHERE doc_id = %s AND day BETWEEN %s AND %s GROUP BY day",
                    $doc_key,
                    $from,
                    $to
                ),
                ARRAY_A
            );

            $by_day = array();
            foreach ((array) $rows as $row) {
                $by_day[$row['day']] = (int) $row['views'];
            }

            $out = array();
            for ($i = 0; $i < $days; $i++) {
                $day = gmdate('Y-m-d', strtotime($from . ' +' . $i . ' day'));
                $out[] = isset($by_day[$day]) ? $by_day[$day] : 0;
            }

            return $out;
        }

        /** The 14-day trend graphic: sparkline plus its percentage change. */
        public static function pdfp_insights_trend_html($doc_key, $days = 14)
        {
            $series = self::pdfp_doc_series($doc_key, $days);
            $count = count($series);

            if ($count < 2) {
                return '';
            }

            $empty = array_sum($series) <= 0;
            $stroke = $empty ? '#cbd5e1' : '#146ef5';

            $width = 260;
            $height = 44;
            $pad = 4;
            $peak = max($series);
            $peak = $peak > 0 ? $peak : 1;
            $step = ($width - $pad * 2) / ($count - 1);
            $plot = $height - $pad * 3;

            $points = array();
            $last_x = $pad;
            $last_y = $pad;

            foreach ($series as $i => $value) {
                $x = $pad + ($i * $step);
                $y = $pad + ($plot * (1 - ($value / $peak)));
                $points[] = round($x, 1) . ',' . round($y, 1);
                $last_x = $x;
                $last_y = $y;
            }

            $half = (int) floor($count / 2);
            $recent = array_sum(array_slice($series, $half));
            $earlier = array_sum(array_slice($series, 0, $half));
            $trend = $earlier > 0 ? (int) round((($recent - $earlier) / $earlier) * 100) : null;

            $html = '<svg class="pdfp-insights-spark" viewBox="0 0 ' . $width . ' ' . $height . '"'
                . ' role="img" aria-label="' . esc_attr(sprintf(
                    $empty
                        /* translators: %d: number of days */
                        ? __('No views in the last %d days', 'pdf-poster')
                        /* translators: %d: number of days */
                        : __('View trend over the last %d days', 'pdf-poster'),
                    $days
                )) . '">'
                . '<polyline fill="none" stroke="' . esc_attr($stroke) . '" stroke-width="2" stroke-linejoin="round"'
                . ' stroke-linecap="round" points="' . esc_attr(implode(' ', $points)) . '" />';

            if (!$empty) {
                $html .= '<circle cx="' . esc_attr(round($last_x, 1)) . '" cy="' . esc_attr(round($last_y, 1)) . '"'
                    . ' r="3.2" fill="' . esc_attr($stroke) . '" stroke="#fff" stroke-width="2" />';
            }

            $html .= '</svg>';

            $html .= '<div class="pdfp-insights-trend">'
                . '<span>' . esc_html(sprintf(
                    /* translators: %d: number of days */
                    __('Last %d days', 'pdf-poster'),
                    $days
                )) . '</span>';

            if ($empty) {
                $html .= '<span class="pdfp-insights-flat">' . esc_html__('no views yet', 'pdf-poster') . '</span>';
            } elseif ($trend === null) {
                $html .= '<span class="pdfp-insights-flat">' . esc_html__('no baseline', 'pdf-poster') . '</span>';
            } else {
                $class = $trend >= 0 ? 'pdfp-insights-up' : 'pdfp-insights-down';
                $html .= '<span class="' . esc_attr($class) . '">'
                    . esc_html(($trend > 0 ? '+' : '') . $trend . '%') . '</span>';
            }

            return $html . '</div>';
        }

        /** Views and Downloads as two tiles, plus the trend graphic underneath. */
        public static function pdfp_render_insights_panel($post_id)
        {
            $post_id = (int) $post_id;

            if (!$post_id || !current_user_can('edit_post', $post_id)) {
                return;
            }

            $doc = 'p:' . $post_id;

            if (!self::pdfp_analytics_available()) {
                $counting = self::pdfp_tracking_enabled();
                $today = $counting ? self::pdfp_doc_today($doc) : array('views' => 0, 'downloads' => 0);

                echo '<div class="pdfp-insights pdfp-insights-compact">';
                echo '<div class="pdfp-insights-grid">';

                $tiles = array(
                    __('Views today', 'pdf-poster') => $today['views'],
                    __('Downloads today', 'pdf-poster') => $today['downloads'],
                );

                foreach ($tiles as $label => $value) {
                    $figure = $counting
                        ? '<span class="pdfp-insight-value">'
                            . esc_html(number_format_i18n((int) $value)) . '</span>'
                        : '<span class="pdfp-insight-value pdfp-insight-locked" aria-hidden="true">&mdash;</span>'
                            . '<span class="screen-reader-text">'
                            . esc_html__('Counting is switched off', 'pdf-poster') . '</span>';

                    printf(
                        '<div class="pdfp-insight"><span class="pdfp-insight-label">%s</span>%s</div>',
                        esc_html($label),
                        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped just above.
                        $figure
                    );
                }

                echo '</div>';

                printf(
                    '<p class="pdfp-insights-note">%s</p>',
                    esc_html(self::pdfp_counting_since_text($doc))
                );

                // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped -- built and escaped in pdfp_locked_history_html()
                echo self::pdfp_locked_history_html($doc);

                echo '</div>';
                return;
            }

            $totals = self::pdfp_doc_totals($doc);

            echo '<div class="pdfp-insights pdfp-insights-compact">';

            echo '<div class="pdfp-insights-grid">';
            printf(
                '<div class="pdfp-insight"><span class="pdfp-insight-label">%s</span><span class="pdfp-insight-value">%s</span></div>',
                esc_html__('Views', 'pdf-poster'),
                esc_html(number_format_i18n($totals['views']))
            );
            printf(
                '<div class="pdfp-insight"><span class="pdfp-insight-label">%s</span><span class="pdfp-insight-value">%s</span></div>',
                esc_html__('Downloads', 'pdf-poster'),
                esc_html(number_format_i18n($totals['downloads']))
            );
            echo '</div>';

            // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped -- built and escaped in pdfp_insights_trend_html()
            echo self::pdfp_insights_trend_html($doc);

            echo '</div>';
        }

        /** Every PDF URL embedded in a post's content, block or shortcode. */
        public static function pdfp_extract_embed_files($content)
        {
            $files = array();

            if (strpos($content, 'pdfp/pdfposter') !== false) {
                foreach (parse_blocks($content) as $block) {
                    $stack = array($block);

                    while ($stack) {
                        $current = array_pop($stack);

                        if (($current['blockName'] ?? '') === 'pdfp/pdfposter' && !empty($current['attrs']['file'])) {
                            $files[] = $current['attrs']['file'];
                        }

                        foreach (($current['innerBlocks'] ?? array()) as $inner) {
                            $stack[] = $inner;
                        }
                    }
                }
            }

            if (strpos($content, '[pdf_embed') !== false
                && preg_match_all('/\[pdf_embed[^\]]*\burl=[\"\']([^\"\']+)[\"\']/i', $content, $m)) {
                foreach ($m[1] as $url) {
                    $files[] = $url;
                }
            }

            return array_unique($files);
        }

        /** Which page each url-keyed embed currently lives on. */
        public static function pdfp_embed_origin_map()
        {
            $cached = get_transient('pdfp_embed_origins');
            if (is_array($cached)) {
                return $cached;
            }

            global $wpdb;

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_results(
                "SELECT ID, post_content FROM {$wpdb->posts}
                 WHERE post_status IN ('publish', 'private', 'draft', 'pending', 'future')
                   AND post_type NOT IN ('revision', 'attachment', 'pdfposter')
                   AND (post_content LIKE '%pdfp/pdfposter%' OR post_content LIKE '%[pdf_embed%')
                 ORDER BY post_modified DESC
                 LIMIT 500",
                ARRAY_A
            );

            $map = array();

            foreach ((array) $rows as $row) {
                foreach (self::pdfp_extract_embed_files($row['post_content']) as $file) {
                    $key = self::pdfp_doc_key($file, 0);

                    if ($key !== '' && !isset($map[$key])) {
                        $map[$key] = (int) $row['ID'];
                    }
                }
            }

            set_transient('pdfp_embed_origins', $map, 5 * MINUTE_IN_SECONDS);

            return $map;
        }

        /** Fully-qualified name of the daily rollup table. */
        public static function pdfp_stats_table()
        {
            global $wpdb;
            return $wpdb->prefix . 'pdfposter_stats';
        }

        /** Strip a file URL down to the part that identifies the document. */
        public static function pdfp_normalize_url($url)
        {
            $url = trim((string) $url);
            if ($url === '') {
                return '';
            }

            $parts = wp_parse_url($url);
            if (empty($parts)) {
                return $url;
            }

            $host = isset($parts['host']) ? strtolower($parts['host']) : '';
            $path = isset($parts['path']) ? $parts['path'] : '';

            return $host . rtrim($path, '/');
        }

        /** The identity a document is counted under. */
        public static function pdfp_doc_key($file, $poster_id = 0)
        {
            $poster_id = (int) $poster_id;
            if ($poster_id > 0) {
                return 'p:' . $poster_id;
            }

            $normalized = self::pdfp_normalize_url($file);
            if ($normalized === '') {
                return '';
            }

            return 'u:' . sha1($normalized);
        }

        /** Does this string look like a key we issued? */
        public static function pdfp_is_doc_key($key)
        {
            return (bool) preg_match('/^(p:[1-9][0-9]{0,18}|u:[0-9a-f]{40})$/', (string) $key);
        }

        /** Post id carried by a `p:` key, or 0 for a url-keyed document. */
        public static function pdfp_doc_post_id($key)
        {
            if (strpos((string) $key, 'p:') === 0) {
                return (int) substr($key, 2);
            }
            return 0;
        }

        /** Can this build read the HISTORY back? */
        public static function pdfp_analytics_available()
        {
            return false;
        }

        /** Are the site's own editors kept out of the numbers? */
        public static function pdfp_excluding_editors()
        {
            return self::pdfp_preset('pdfp_tracking_exclude_editors', '1') === '1';
        }

        /** Settings > Performance > Lazy Loading. */
        public static function pdfp_lazy_loading_enabled()
        {
            $settings = get_option('fpdf_option');
            if (!is_array($settings) || !array_key_exists('pdfp_lazy_loading', $settings)) {
                return true;
            }
            return (string) $settings['pdfp_lazy_loading'] === '1';
        }

        /** Is counting switched on for this site at all? */
        public static function pdfp_tracking_enabled()
        {
            $settings = get_option('fpdf_option');
            if (!is_array($settings) || !array_key_exists('pdfp_tracking_enable', $settings)) {
                return true;
            }
            return (string) $settings['pdfp_tracking_enable'] === '1';
        }

        /** Who is actually making this request? */
        public static function pdfp_current_visitor_id()
        {
            $user_id = get_current_user_id();
            if ($user_id > 0) {
                return $user_id;
            }

            if (!function_exists('wp_validate_auth_cookie')) {
                return 0;
            }

            $user_id = (int) wp_validate_auth_cookie('', 'logged_in');

            return $user_id > 0 ? $user_id : 0;
        }

        /** Should this particular request be counted? */
        public static function pdfp_should_count()
        {
            if (!self::pdfp_tracking_enabled()) {
                return false;
            }

            $exclude_editors = self::pdfp_preset('pdfp_tracking_exclude_editors', '1') === '1';
            if ($exclude_editors) {
                $pdfp_user_id = self::pdfp_current_visitor_id();
                if ($pdfp_user_id > 0 && user_can($pdfp_user_id, 'edit_posts')) {
                    return false;
                }
            }

            if (self::pdfp_preset('pdfp_tracking_respect_dnt', '0') === '1') {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                $dnt = isset($_SERVER['HTTP_DNT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_DNT'])) : '';
                if ($dnt === '1') {
                    return false;
                }
            }

            if (self::pdfp_is_bot()) {
                return false;
            }

            return true;
        }

        /** Crude but effective bot check. */
        public static function pdfp_is_bot()
        {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $ua = isset($_SERVER['HTTP_USER_AGENT']) ? strtolower(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT']))) : '';
            if ($ua === '') {
                return true;
            }

            $needles = array(
                'bot', 'crawl', 'spider', 'slurp', 'headless', 'phantomjs', 'puppeteer',
                'playwright', 'lighthouse', 'pingdom', 'gtmetrix', 'monitoring', 'preview',
                'facebookexternalhit', 'wordpress/', 'curl/', 'wget/', 'python-requests',
            );

            foreach ($needles as $needle) {
                if (strpos($ua, $needle) !== false) {
                    return true;
                }
            }

            return false;
        }

        /** A per-visitor identifier that cannot be turned back into a person. */
        public static function pdfp_visitor_hash()
        {
            $day = gmdate('Y-m-d');
            $salt = get_option('pdfp_track_salt');
            $salt_day = get_option('pdfp_track_salt_day');

            if (!$salt || $salt_day !== $day) {
                $salt = wp_generate_password(32, false, false);
                update_option('pdfp_track_salt', $salt, false);
                update_option('pdfp_track_salt_day', $day, false);
            }

            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $ua = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';

            return sha1($salt . '|' . $ip . '|' . $ua);
        }


        /** Watermark themes the free build may render. */
        public static function pdfp_watermark_free_themes()
        {
            return apply_filters('pdfp_watermark_free_themes', array('confidential', 'draft', 'wash'));
        }

        /** Watermark & Branding The panel stores TOKENS ('subtle', 'dense', 'diagonal'), never numbers. */
        public static function pdfp_watermark_themes()
        {
            $themes = array(
                'confidential' => array(
                    'label' => __('Confidential', 'pdf-poster'),
                    'types' => array('text'),
                    'markType' => 'text',  'coverage' => 'normal', 'angle' => 'diagonal',
                    'strength' => 'subtle', 'size' => 'medium', 'color' => '#808080',
                    'weight' => 700, 'tracking' => 2, 'position' => 'center',
                ),
                'draft' => array(
                    'label' => __('Draft Stamp', 'pdf-poster'),
                    'types' => array('text'),
                    'markType' => 'text',  'coverage' => 'off', 'angle' => 'diagonal',
                    'strength' => 'strong', 'size' => 'large', 'color' => '#AF4A3D',
                    'weight' => 700, 'tracking' => 3, 'position' => 'center',
                    'outline' => true,
                ),
                'wash' => array(
                    'label' => __('Sample Wash', 'pdf-poster'),
                    'types' => array('text'),
                    'markType' => 'text',  'coverage' => 'dense', 'angle' => 'diagonal',
                    'strength' => 'faint', 'size' => 'small', 'color' => '#808080',
                    'weight' => 700, 'tracking' => 1, 'position' => 'center',
                ),
                'brand-corner' => array(
                    'label' => __('Brand Corner', 'pdf-poster'),
                    'types' => array('image'),
                    'markType' => 'image', 'coverage' => 'off', 'angle' => 'flat',
                    'strength' => 'solid', 'size' => 'small', 'imageStyle' => 'original',
                    'position' => 'bottom right',
                ),
                'logo-wash' => array(
                    'label' => __('Logo Wash', 'pdf-poster'),
                    'types' => array('image'),
                    'markType' => 'image', 'coverage' => 'normal', 'angle' => 'diagonal',
                    'strength' => 'faint', 'size' => 'medium', 'imageStyle' => 'grayscale',
                    'position' => 'center',
                ),
                'logo-caption' => array(
                    'label' => __('Logo + Caption', 'pdf-poster'),
                    'types' => array('both'),
                    'markType' => 'both',  'coverage' => 'off', 'angle' => 'diagonal',
                    'strength' => 'subtle', 'size' => 'large', 'imageStyle' => 'original',
                    'color' => '#808080', 'weight' => 600, 'tracking' => 2, 'position' => 'center',
                ),
                'custom' => array(
                    'label' => __('Custom', 'pdf-poster'),
                    'types' => array('text', 'image', 'both'),
                    'coverage' => 'normal', 'angle' => 'diagonal', 'strength' => 'subtle',
                    'size' => 'medium', 'color' => '#808080', 'imageStyle' => 'grayscale',
                    'weight' => 700, 'tracking' => 2, 'position' => 'center',
                ),
            );

            return apply_filters('pdfp_watermark_themes', $themes);
        }

        /** A group headline for the Watermark section — "label, rule right". */
        public static function pdfp_watermark_subhead($title, $desc, $dependency = null)
        {
            $field = array(
                'type' => 'subheading',
                'content' =>
                    '<div class="pdfp-wm-subhead">'
                    . '<div class="pdfp-wm-subhead__rule">'
                    . '<span class="pdfp-wm-subhead__title">' . esc_html($title) . '</span>'
                    . '</div>'
                    . '<p class="pdfp-wm-subhead__desc">' . esc_html($desc) . '</p>'
                    . '</div>',
            );

            if ($dependency) {
                $field['dependency'] = $dependency;
            }

            return $field;
        }

        /** The Watermark section's opening card, shown only while the feature is off. */
        public static function pdfp_watermark_intro($dependency = null)
        {
            $themes = array(
                'confidential'  => __('Confidential', 'pdf-poster'),
                'draft'         => __('Draft Stamp', 'pdf-poster'),
                'wash'          => __('Sample Wash', 'pdf-poster'),
                'brand-corner'  => __('Brand Corner', 'pdf-poster'),
                'logo-wash'     => __('Logo Wash', 'pdf-poster'),
                'logo-caption'  => __('Logo + Caption', 'pdf-poster'),
            );

            $fan = array(
                array(-16, -30, 0.90), array(-10, -18, 0.94), array(-4, -6, 0.97),
                array(3, 6, 1.00), array(9, 18, 0.97), array(15, 30, 0.94),
            );

            $cards = '';
            $i = 0;
            foreach ($themes as $key => $label) {
                list($rot, $dx, $scale) = $fan[$i];
                $cards .= '<img class="pdfp-wm-intro__card" alt="' . esc_attr($label) . '" title="' . esc_attr($label) . '"'
                    . ' src="' . esc_url(PDFPRO_PLUGIN_DIR . 'assets/admin/img/watermark/' . $key . '.svg') . '"'
                    . ' style="--r:' . $rot . 'deg;--x:' . $dx . 'px;--s:' . $scale . ';z-index:' . $i . '">';
                $i++;
            }

            $chips = array(
                __('Text, a logo, or both', 'pdf-poster'),
                __('Tiled or one corner mark', 'pdf-poster'),
                __('Pick the pages', 'pdf-poster'),
                __('Pick who sees it', 'pdf-poster'),
            );
            $chiphtml = '';
            foreach ($chips as $chip) {
                $chiphtml .= '<li>' . esc_html($chip) . '</li>';
            }

            $go = '<button type="button" class="button button-primary pdfp-wm-intro__go" data-pdfp-enable="watermark_enable">'
                . esc_html__('Turn on watermarking', 'pdf-poster') . ' <span aria-hidden="true">&rarr;</span>'
                . '</button>';

            $content =
                '<div class="pdfp-wm-intro">'
                . '<div class="pdfp-wm-intro__fan">' . $cards . '</div>'
                . '<div class="pdfp-wm-intro__say">'
                . '<p class="pdfp-wm-intro__count"><b>' . esc_html(count($themes)) . '</b> '
                . esc_html__('looks, ready to go', 'pdf-poster') . '</p>'
                . '<h4>' . esc_html__('Stamp every page — the file is never touched.', 'pdf-poster') . '</h4>'
                . '<p class="pdfp-wm-intro__sub">'
                . esc_html__('The mark is drawn over the document as it is displayed, so the PDF on your server stays exactly as you uploaded it. Pick one of these and you are done, or take the Custom theme and set the colour, angle, size and tiling yourself.', 'pdf-poster')
                . '</p>'
                . '<ul class="pdfp-wm-intro__chips">' . $chiphtml . '</ul>'
                . $go
                . '</div>'
                . '</div>';

            $field = array(
                'type' => 'subheading',
                'class' => 'pdfp-wm-intro-row',
                'content' => $content,
            );

            if ($dependency) {
                $field['dependency'] = $dependency;
            }

            return $field;
        }

        /** image_select options for the Theme row. */
        public static function pdfp_watermark_thumbs()
        {
            $base = PDFPRO_PLUGIN_DIR . 'assets/admin/img/watermark/';
            $free = self::pdfp_watermark_free_themes();
            $out = array();

            foreach (array_keys(self::pdfp_watermark_themes()) as $key) {
                if (!in_array($key, $free, true)) {
                    continue;
                }
                $out[$key] = $base . $key . '.svg';
            }

            return $out;
        }

        /** Watermark tokens that are safe to resolve server-side. */
        public static function pdfp_watermark_static_tokens($post_id)
        {
            $tokens = array(
                '{site_name}'  => get_bloginfo('name'),
                '{post_title}' => get_the_title($post_id),
                '{file_name}'  => '',
                '{date}'       => date_i18n(get_option('date_format')),
                '{year}'       => date_i18n('Y'),
            );

            return apply_filters('pdfp_watermark_placeholders', $tokens, $post_id);
        }

        /** Any token whose value belongs to the *visitor* rather than the document. */
        public static function pdfp_watermark_dynamic_tokens()
        {
            return array('{user_name}', '{user_email}', '{user_ip}', '{page}', '{pages}');
        }

        /** Should this visitor see a mark at all? */
        public static function pdfp_watermark_audience_allows($audience)
        {
            $logged_in = is_user_logged_in();

            if ('guests' === $audience) {
                return !$logged_in;
            }

            if ('except-admin' === $audience) {
                $roles = apply_filters('pdfp_watermark_exempt_roles', array('administrator'), get_the_ID());

                if ($logged_in) {
                    $user = wp_get_current_user();

                    foreach ((array) $roles as $role) {
                        if (in_array($role, (array) $user->roles, true)) {
                            return false;
                        }
                    }
                }
            }

            return true;
        }

        /** Turn stored meta into the config the front end consumes. */
        public static function pdfp_watermark_resolve($config, $post_id = 0)
        {
            $config = wp_parse_args((array) $config, array(
                'enabled'    => false,
                'markType'   => 'text',
                'theme'      => 'confidential',
                'text'       => 'CONFIDENTIAL',
                'image'      => '',
                'imageStyle' => '',
                'color'      => '',
                'coverage'   => '',
                'position'   => '',
                'strength'   => '',
                'size'       => '',
                'angle'      => '',
                'apply'      => array('screen'),
                'pages'      => 'all',
                'audience'   => 'everyone',
                'antileak'   => false,
                'stamp'      => false,
                'lock'       => false,
                'dynamic'    => false,
            ));

            if (empty($config['enabled'])) {
                return array('enabled' => false);
            }

            $allowed = array(
                'markType'   => array('text', 'image', 'both'),
                'imageStyle' => array('original', 'grayscale', 'white', 'black'),
                'coverage'   => array('off', 'sparse', 'normal', 'dense'),
                'strength'   => array('faint', 'subtle', 'medium', 'strong', 'solid'),
                'size'       => array('small', 'medium', 'large', 'fit'),
                'angle'      => array('diagonal', 'steep', 'flat', 'upright'),
                'pages'      => array('all', 'first', 'except-first'),
                'audience'   => array('everyone', 'except-admin', 'guests'),
                'position'   => array(
                    'top left', 'top center', 'top right',
                    'center left', 'center', 'center right',
                    'bottom left', 'bottom center', 'bottom right',
                ),
            );
            $fallback = array(
                'markType' => 'text', 'imageStyle' => 'grayscale', 'coverage' => 'normal',
                'strength' => 'subtle', 'size' => 'medium', 'angle' => 'diagonal',
                'pages' => 'all', 'audience' => 'everyone', 'position' => 'center',
            );

            foreach ($allowed as $key => $valid) {
                if (!in_array($config[$key], $valid, true)) {
                    $config[$key] = $fallback[$key];
                }
            }

            $config['apply'] = array_values(array_intersect(
                array_map('strval', (array) $config['apply']),
                array('screen', 'print', 'download')
            ));

            if (empty($config['apply'])) {
                $config['apply'] = array('screen');
            }

            if (empty($config['antileak'])) {
                $config['stamp'] = false;
                $config['lock']  = false;
            }

            $themes = self::pdfp_watermark_themes();

            if (!isset($themes[$config['theme']])) {
                $config['theme'] = 'confidential';
            }

            {
                $config['markType'] = 'text';
                $config['image']    = '';
                $config['audience'] = 'everyone';

                if (!in_array($config['theme'], self::pdfp_watermark_free_themes(), true)) {
                    $config['theme'] = 'confidential';
                }
            }

            $theme = $themes[$config['theme']];

            if (!in_array($config['markType'], (array) $theme['types'], true)) {
                foreach ($themes as $key => $candidate) {
                    if (in_array($config['markType'], (array) $candidate['types'], true)) {
                        $config['theme'] = $key;
                        break;
                    }
                }
            }

            if (!self::pdfp_watermark_audience_allows($config['audience'])) {
                return array('enabled' => false);
            }

            $config['text'] = strtr((string) $config['text'], self::pdfp_watermark_static_tokens($post_id));

            $needs_visitor = (bool) $config['stamp'];

            foreach (self::pdfp_watermark_dynamic_tokens() as $token) {
                if (false !== strpos($config['text'], $token)) {
                    $needs_visitor = true;
                    break;
                }
            }

            $config['dynamic'] = $needs_visitor;

            if (!apply_filters('pdfp_watermark_should_apply', true, $config, $post_id)) {
                return array('enabled' => false);
            }

            return apply_filters('pdfp_watermark_config', $config, $post_id);
        }

    }
}
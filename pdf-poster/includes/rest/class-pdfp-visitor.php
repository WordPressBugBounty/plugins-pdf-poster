<?php

namespace PDFPro\Rest;

if (!defined('ABSPATH'))
    exit;

if (!class_exists('PDFPro\Rest\PDFP_Visitor')) {
    /** Visitor values for the {user_name}, {user_email} and {user_ip} watermark placeholders. */
    class PDFP_Visitor
    {
        const ACTION = 'pdfp_watermark_visitor';
        const NONCE = 'pdfp_watermark_visitor';

        public function register()
        {
            add_action('wp_ajax_' . self::ACTION, array($this, 'respond'));
            add_action('wp_ajax_nopriv_' . self::ACTION, array($this, 'respond'));
        }

        public function respond()
        {
            nocache_headers();

            // Only pages this site printed (they carry the nonce) get an answer. A stale nonce on a long-cached
            // page gets blanks: the watermark then simply leaves those placeholders out.
            if (!check_ajax_referer(self::NONCE, 'nonce', false)) {
                wp_send_json(array('userName' => '', 'userEmail' => '', 'userIp' => ''));
            }

            $user = wp_get_current_user();

            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';

            wp_send_json(array(
                'userName'  => $user->exists() ? $user->display_name : '',
                'userEmail' => $user->exists() ? $user->user_email : '',
                'userIp'    => $ip,
            ));
        }
    }
}

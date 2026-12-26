<?php

namespace PDFPro\Rest;

use PDFPro\Helper\PDFP_Functions as Utils;

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! class_exists( 'PDFPro\Rest\PDFP_GetMeta' ) ) {
    class PDFP_GetMeta
{
    public $route = '';

    function __construct()
    {
        $this->route = '/single(?:/(?P<id>\d+))?';
        add_action('rest_api_init', [$this, 'single_doc']);
    }

    public function single_doc()
    {
        register_rest_route(
            'pdfposter/v1',
            $this->route,
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'single_doc_callback'],
                // Only the block editor's selector block reads this, so only people who can write posts may.
                'permission_callback' => function() {
                    return current_user_can('edit_posts');
                },
            ]
        );
    }

    public function single_doc_callback(\WP_REST_Request $request) {
        $response = [];
        $params = $request->get_params();
        $id = $params['id'] ?? null;

        if (!$id) {
            return new \WP_REST_Response([]);
        }

        $id = absint($id);
        $post = get_post($id);

        if (!$post || 'pdfposter' !== $post->post_type || 'publish' !== $post->post_status) {
            return new \WP_REST_Response([]);
        }

        if (post_password_required($post) && !current_user_can('edit_post', $id)) {
            return new \WP_REST_Response([]);
        }

        // Legacy, unprefixed meta key kept for existing posters (see PDFP_PDFPoster).
        $isGutenberg = get_post_meta($id, 'isGutenberg', true);

        if ($isGutenberg) {
            $content = $post->post_content ?? false;
            if ($content) {
                $blocks = parse_blocks($content);
                $data = wp_parse_args($blocks[0]['attrs'], Utils::generate_pdf_poster_block(null)['attrs']);
            }
        } else {
            $block = Utils::generate_pdf_poster_block($id);
            $data = $block['attrs'];
        }

        return new \WP_REST_Response($data);
    }
}

}
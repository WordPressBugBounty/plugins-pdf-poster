<?php

namespace PDFPro\Model;

if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'PDFPro\Model\PDFP_AjaxCall' ) ) {
    class PDFP_AjaxCall
{

    protected static $_instance = null;
    private $params = [];
    private $requestType;
    private $requestMethod;
    private $requestModel;
    private $namespace = 'PDFPro\Model\\';
    private $model;

    public function register()
    {
        add_action('wp_ajax_pdf_poster_ajax', [$this, 'prepareAjax']);
    }

    public static function instance()
    {
        if (!self::$_instance) {
            self::$_instance = new self();
        }
        return self::$_instance;
    }

    public function isset($array, $key, $default = false)
    {
        if (isset($array[$key])) {
            return $array[$key];
        }
        return $default;
    }

    public function prepareAjax() {
        check_ajax_referer('pdfp_ajax', 'nonce');

        if ( isset( $_GET['nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $this->params      = array_map( 'sanitize_text_field', wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $this->requestType = 'GET';
        } else {
            $this->params      = array_map( 'sanitize_text_field', wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $this->requestType = 'POST';
        }

        echo wp_json_encode( $this->proceedRequest() );
        wp_die();
    }

    /** The only models this router may build: request name => class. Nothing else is ever instantiated. */
    const MODELS = [
        'Analytics' => 'PDFPro\Model\PDFP_Analytics',
        'Block'     => 'PDFPro\Model\PDFP_Block',
    ];

    const METHODS = ['get', 'getBlock', 'totals', 'today', 'documents'];

    public function proceedRequest()
    {
        $data   = $this->params;
        $nonce  = $this->isset( $data, 'nonce' );

        // Who is asking comes first: nothing below runs for anyone else.
        if (!current_user_can('edit_others_pages') || !wp_verify_nonce($nonce, 'pdfp_ajax')) {
            return $this->invalid();
        }

        $this->requestModel  = sanitize_text_field( $this->isset( $data, 'model', '' ) );
        $this->requestMethod = sanitize_text_field( $this->isset( $data, 'method', '' ) );

        if (!isset(self::MODELS[$this->requestModel]) || !in_array($this->requestMethod, self::METHODS, true)) {
            return $this->invalid();
        }

        $this->model = self::MODELS[$this->requestModel];
        if (!class_exists($this->model) || !method_exists($this->model, $this->requestMethod)) {
            return $this->invalid();
        }
        $model = new $this->model();

        unset($this->params['method'], $this->params['action'], $this->params['nonce'], $this->params['model']);
        return $model->{$this->requestMethod}($this->params);
    }

    public function invalid()
    {
        return new \WP_REST_Response('invalid request', 400);
    }
}

}
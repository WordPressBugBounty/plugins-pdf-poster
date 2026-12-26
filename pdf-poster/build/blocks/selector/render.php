<?php
if ( ! defined( 'ABSPATH' ) ) exit; 

$pdfp_selected_id = isset($attributes['selected']) ? absint($attributes['selected']) : absint($attributes['data']['tringle_text'] ?? 0);

if ($pdfp_selected_id) {
    echo do_shortcode('[pdf id="' . $pdfp_selected_id . '"]');
}
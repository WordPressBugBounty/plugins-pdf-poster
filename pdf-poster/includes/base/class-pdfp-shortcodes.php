<?php

namespace PDFPro\Base;

use PDFPro\Helper\PDFP_Functions as Utils;
use PDFPro\Base\PDFP_EnqueueAssets as Assets;

if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! class_exists( 'PDFPro\Base\PDFP_Shortcodes' ) ) {
    class PDFP_Shortcodes {

  /*
   * Legacy, unprefixed shortcode names kept on purpose: [pdf], [raw_pdf] and [pdf_embed] are already
   * pasted into posts, pages, widgets and page builders on existing sites. Renaming them would break
   * every one of those embeds, so they stay as they are.
   */
  public function register() {
    add_shortcode('pdf', [$this, 'pdf'], 10, 2);
    add_shortcode('raw_pdf', [$this, 'raw_pdf']);
    add_shortcode('pdf_embed', [$this, 'pdf_embed']);
  }

  public function pdf($atts, $content) {
    $atts = shortcode_atts(array(
      'id' => null,
    ), $atts, 'pdf');
    $id = $atts['id'];

    if (empty($id)) {
      return current_user_can('manage_options') ? '<p style="color:red">' . esc_html__('PDF Poster: Please provide a valid ID in the shortcode.', 'pdf-poster') . '</p>' : '';
    }

    $id = absint($id);
    $post_type = get_post_type($id);
    $post = get_post($id);

    if ($post_type !== 'pdfposter' || !$post) {
      return current_user_can('manage_options') ? '<p style="color:red">' . esc_html__('PDF Poster: Invalid PDF Poster ID.', 'pdf-poster') . '</p>' : '';
    }

    
    if ($post->post_status === 'trash') {
      return current_user_can('manage_options') ? '<p style="color:red">' . esc_html__('PDF Poster: This PDF Poster is in the trash.', 'pdf-poster') . '</p>' : '';
    }

    $access = Utils::pdfp_poster_access($post);
    if (!$access) {
      return '';
    }
    $notice = 'owner' === $access ? Utils::pdfp_poster_hidden_notice($post) : '';
    
    Assets::enqueue_viewer_assets();

    return $notice . render_block($this->resolve_block($id, $post));
  }

  
  public function resolve_block($id, $post) {
    $blocks = parse_blocks($post->post_content ?? '');

    foreach ($blocks as $block) {
      if (isset($block['blockName']) && $block['blockName'] === 'pdfp/pdfposter') {
        $block['attrs']['posterId'] = (int) $id;
        return $block;
      }
    }

    return Utils::generate_pdf_poster_block($id);
  }

  /** Raw PDF ShortCode */
  public function raw_pdf($atts) {
    $atts = shortcode_atts(array(
      'id' => null,
    ), $atts, 'raw_pdf');
    $id = $atts['id'];

    if (empty($id)) {
      return current_user_can('manage_options') ? '<p style="color:red">' . esc_html__('PDF Poster: Please provide a valid ID in the shortcode.', 'pdf-poster') . '</p>' : '';
    }

    $id = absint($id);
    $post_type = get_post_type($id);
    $post = get_post($id);

    if ($post_type !== 'pdfposter' || !$post) {
      return current_user_can('manage_options') ? '<p style="color:red">' . esc_html__('PDF Poster: Invalid PDF Poster ID.', 'pdf-poster') . '</p>' : '';
    }

    if ($post->post_status === 'trash') {
      return current_user_can('manage_options') ? '<p style="color:red">' . esc_html__('PDF Poster: This PDF Poster is in the trash.', 'pdf-poster') . '</p>' : '';
    }

    $access = Utils::pdfp_poster_access($post);
    if (!$access) {
      return '';
    }
    $notice = 'owner' === $access ? Utils::pdfp_poster_hidden_notice($post) : '';

    Assets::enqueue_viewer_assets();

    $block = $this->resolve_block($id, $post);
    $block['attrs']['onlyPDF'] = true;

    return $notice . render_block($block);
  }

  public function pdf_embed($atts) {
    $attrs = shortcode_atts($this->pdf_embed_attrs(), $atts);

    if (empty($attrs['url'])) {
      return Utils::pdfp_empty_state('shortcode', array(
        'width' => is_string($attrs['width'] ?? null) ? $attrs['width'] : '100%',
      ));
    }

    $block = $this->pdf_embed_to_block($attrs);

    Assets::enqueue_viewer_assets();

    return render_block($block);
  }


  public function pdf_embed_attrs() {
    $options = get_option('fpdf_option', []);
    
    $height_opt = Utils::isset($options, 'height', ['height' => '842', 'unit' => 'px']);
    $width_opt = Utils::isset($options, 'width', ['width' => '100', 'unit' => '%']);
    
    $default_height = is_array($height_opt) ? ($height_opt['height'] . $height_opt['unit']) : '842px';
    $default_width = is_array($width_opt) ? ($width_opt['width'] . $width_opt['unit']) : '100%';

    return [
      'url' => null,
      'width' => $default_width,
      'height' => $default_height,
      'print' => 'false',
      'title' => null,
      'download_btn' => (Utils::isset($options, 'show_download_btn', '0') === '1') ? 'true' : 'false',
      'download_btn_text' => Utils::isset($options, 'download_btn_text', __('Download File', 'pdf-poster')),
      'show_name' => (Utils::isset($options, 'show_filename', '0') === '1') ? 'true' : 'false',
      'fullscreen_btn_text' => __('View Fullscreen', 'pdf-poster')
    ];
  }

  public function pdf_embed_to_block($attrs) {
    $attrs = wp_parse_args((array) $attrs, $this->pdf_embed_attrs());

    $url                 = (string) $attrs['url'];
    $title               = (string) $attrs['title'];
    $defaults            = $this->pdf_embed_attrs();
    $height              = Utils::pdfp_css_size((string) $attrs['height'], Utils::pdfp_css_size($defaults['height'], '842px'));
    $width               = Utils::pdfp_css_size((string) $attrs['width'], Utils::pdfp_css_size($defaults['width'], '100%'));
    $print               = (string) $attrs['print'];
    $show_name           = (string) $attrs['show_name'];
    $download_btn        = (string) $attrs['download_btn'];
    $download_btn_text   = (string) $attrs['download_btn_text'];
    $fullscreen_btn_text = (string) $attrs['fullscreen_btn_text'];

    if (empty($title) && !empty($url)) {
      $title = basename(wp_parse_url($url, PHP_URL_PATH));
      $title = str_replace(['-', '_'], ' ', $title);
      $title = ucwords(pathinfo($title, PATHINFO_FILENAME));
    }

    $fullscreen = Utils::pdfp_preset('view_fullscreen_btn', '1');

    return [
      "blockName" => "pdfp/pdfposter",
      "attrs" => [
        'uniqueId' => wp_unique_id('pdf-poster'),
        'file' => esc_url($url),
        'title' => esc_html($title),
        'titleFontSize' => '16px',
        'height' => esc_html($height),
        'width' => esc_html($width),
        'print' => $print === 'true',
        'showName' => $show_name === 'true',
        'downloadButton' => $download_btn === 'true',
        'downloadButtonText' => esc_html($download_btn_text),
        'fullscreenButtonText' => esc_html($fullscreen_btn_text),
        'fullscreenButton' => in_array($fullscreen, ['1', 1, true], true)
      ]
    ];
  }
}
}

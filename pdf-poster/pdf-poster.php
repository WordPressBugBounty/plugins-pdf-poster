<?php
/*
 * Plugin Name:         PDF Poster – Display PDF Files with Custom Viewer 
 * Plugin URI:          https://bplugins.com/products/pdf-poster/
 * Description:         You can easily embed and display PDF files in your WordPress website using this plugin.
 * Version:             2.7.3
 * Author:              bPlugins
 * Author URI:          https://profiles.wordpress.org/abuhayat
 * License:             GPLv2 or later
 * License URI:         https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:         pdf-poster
 * Domain Path:         /languages
 * Requires at least:     6.3
 * Requires PHP:          7.0
 */

if (!defined('ABSPATH')) { exit; }

if (function_exists('pdfp_fs')) {
  pdfp_fs()->set_basename(true, __FILE__);
}
else {
  define('PDFPRO_PLUGIN_DIR', plugin_dir_url(__FILE__));
  define('PDFPRO_PATH', plugin_dir_path(__FILE__));
  define('PDFPRO_VER',  '2.7.3');
  define('PDFPRO_IMPORT_VER', '1.0.0');

  if (file_exists(PDFPRO_PATH . 'includes/class-pdfp-autoloader.php')) {
    require_once PDFPRO_PATH . 'includes/class-pdfp-autoloader.php';
  }

  if (file_exists(dirname(__FILE__) . '/vendor/autoload.php')) {
    require_once(dirname(__FILE__) . '/vendor/autoload.php');
  }

  if ( ! class_exists( 'CSF' ) ) {
    if ( file_exists( PDFPRO_PATH . 'vendor/codestar-framework/codestar-framework.php' ) ) {
      require_once PDFPRO_PATH . 'vendor/codestar-framework/codestar-framework.php';
    }
  }

  // The Custom CSS editor field (core CodeMirror). Needs Codestar's CSF_Fields, loaded just above.
  if ( class_exists( 'CSF_Fields' ) ) {
    require_once PDFPRO_PATH . 'includes/admin/fields/class-csf-field-pdfp-code-editor.php';
  }
  

  if (!function_exists('pdfp_fs_pricing_url')) {
    /** The plugin's own Pricing tab, used for every Freemius upgrade and checkout link. */
    function pdfp_fs_pricing_url() {
      return admin_url('edit.php?post_type=pdfposter&page=pdf-poster#/pricing');
    }
  }

  if (!function_exists('pdfp_fs_upgrade_same_tab')) {
    /**
     * Freemius opens every custom-URL submenu item in a new tab. The Upgrade item now leads to this plugin's
     * own Pricing tab, so open it in the same tab, as the old Upgrade page did. Runs on DOM ready, after
     * Freemius's footer script has set the target.
     */
    function pdfp_fs_upgrade_same_tab() {
      wp_add_inline_script('common', 'jQuery(function($){$(".fs-submenu-item.pdf-poster.pricing").parent().removeAttr("target rel");});');
    }
  }

  if (!function_exists('pdfp_fs')) {
    function pdfp_fs()  {
      global $pdfp_fs;
      
      if (!isset($pdfp_fs)) { 
        $pdfp_fs = fs_dynamic_init(array(
          'id' => '14261',
          'slug' => 'pdf-poster',
          'premium_slug' => 'pdf-poster-pro',
          'type' => 'plugin',
          'public_key' => 'pk_6e833032174d131283193892a44a2',
          'is_premium' => false, 
          'menu' => array(
            'slug' => 'edit.php?post_type=pdfposter',
            'first-path' => 'edit.php?post_type=pdfposter&page=pdf-poster#/welcome',
            'support' => false,
            'contact' => false,
          ),
        ));
      }

      return $pdfp_fs;
    }

    pdfp_fs();

    // Freemius's own pricing page loads Google Analytics. Point its "Upgrade" submenu, the Plugins-screen
    // "Upgrade" link and its checkout links at the plugin's Pricing tab instead; with a custom URL Freemius
    // adds the submenu as a plain link and never registers its own pricing page.
    pdfp_fs()->add_filter('pricing_url', 'pdfp_fs_pricing_url');
    pdfp_fs()->add_filter('checkout_url', 'pdfp_fs_pricing_url');
    add_action('admin_enqueue_scripts', 'pdfp_fs_upgrade_same_tab');

    // The icon on Freemius's screens. Without this, Freemius copies one into its own folder inside the plugin.
    pdfp_fs()->add_filter('plugin_icon', function () {
      return PDFPRO_PATH . 'assets/admin/img/pdf-poster-icon.png';
    });
    do_action('pdfp_fs_loaded');
  }

  if (file_exists(PDFPRO_PATH . 'includes/database/upgrade.php')) {
    require_once PDFPRO_PATH . 'includes/database/upgrade.php';
  }

  if (class_exists('PDFPro\PDFP_Init')) {
    \PDFPro\PDFP_Init::register_services();
  }

  if (!function_exists('pdfp_get_p_option')) {
    /**
     * Kept for themes and snippets written against older versions; the plugin no longer uses it.
     *
     * @deprecated 2.7.3
     */
    function pdfp_get_p_option($array, $key = array(), $default = null) {
      _deprecated_function(__FUNCTION__, '2.7.3');
      if (is_array($array) && (is_int($key) || is_string($key)) && array_key_exists($key, $array)) {
        return $array[$key];
      }
      return $default;
    }
  }

  // The nightly clean-up of earlier analytics days (Settings > Analytics) stops with the plugin.
  register_deactivation_hook(__FILE__, function () {
    wp_clear_scheduled_hook('pdfp_stats_prune');
  });

  add_action('media_buttons', 'pdfp_my_media_button', 3);
  function pdfp_my_media_button() {
    echo wp_kses_post('<a href="#" id="insert-pdf" class="button pdfp_insert_pdf_btn">
        <img src="' . PDFPRO_PLUGIN_DIR . '/assets/images/icn.png' . '" alt="" width="20" height="20" style="position:relative; top:-1px">
        ' . esc_html__('Add PDF', 'pdf-poster') . '</a>');
  }

  add_action('admin_init', 'pdfp_admin_init');
  function pdfp_admin_init() {
  }

}




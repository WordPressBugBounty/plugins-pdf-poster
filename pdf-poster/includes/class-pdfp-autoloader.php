<?php
/** PDF Poster Autoloader */

namespace PDFPro;

if (!defined('ABSPATH')) exit;

class Autoloader {

    /** Register the autoloader */
    public static function register() {
        spl_autoload_register([__CLASS__, 'autoload']);
    }

    /** Autoload classes */
    public static function autoload($class) {
        if (0 !== strpos($class, 'PDFPro\\')) {
            return;
        }

        $relative_class = substr($class, 7);

        if ( 'Base\PDFP_RegisterBlock' === $relative_class ) {
            $relative_class = 'Base\PDFP_Blocks';
        }

        $parts = explode('\\', $relative_class);
        $class_name = array_pop($parts);
        $subfolder = !empty($parts) ? strtolower(implode('/', $parts)) : '';

        $file_name = 'class-' . str_replace('_', '-', strtolower($class_name)) . '.php';

        $base_dir = plugin_dir_path(__FILE__);
        
        if ($subfolder) {
            $full_path = $base_dir . $subfolder . '/' . $file_name;
        } else {
            $full_path = $base_dir . $file_name;
        }

        if (!file_exists($full_path)) {
            if ($subfolder) {
                $full_path = $base_dir . $subfolder . '/' . $class_name . '.php';
            } else {
                $full_path = $base_dir . $class_name . '.php';
            }
        }

        if (file_exists($full_path)) {
            require_once $full_path;
        }
    }
}

Autoloader::register();

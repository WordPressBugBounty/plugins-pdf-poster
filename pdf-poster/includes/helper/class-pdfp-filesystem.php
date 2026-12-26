<?php

namespace PDFPro\Helper;

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PDFPro\Helper\PDFP_Filesystem', false) && class_exists('WP_Filesystem_Direct', false)) {
    /**
     * WordPress's direct filesystem class with its own default permissions.
     *
     * Core's class reads FS_CHMOD_FILE / FS_CHMOD_DIR when a call passes no mode, and only WP_Filesystem()
     * defines them. Rather than define core's constants from a plugin, this class works out the same values
     * itself (a site's own wp-config.php values still win).
     */
    class PDFP_Filesystem extends \WP_Filesystem_Direct
    {
        /** Permissions for new files: FS_CHMOD_FILE if the site set it, else what WP_Filesystem() would use. */
        public static function file_mode()
        {
            return defined('FS_CHMOD_FILE') ? FS_CHMOD_FILE : (fileperms(ABSPATH . 'index.php') & 0777 | 0644);
        }

        /** Permissions for new folders: FS_CHMOD_DIR if the site set it, else what WP_Filesystem() would use. */
        public static function dir_mode()
        {
            return defined('FS_CHMOD_DIR') ? FS_CHMOD_DIR : (fileperms(ABSPATH) & 0777 | 0755);
        }

        public function chmod($file, $mode = false, $recursive = false)
        {
            if (!$mode) {
                if ($this->is_file($file)) {
                    $mode = self::file_mode();
                } elseif ($this->is_dir($file)) {
                    $mode = self::dir_mode();
                } else {
                    return false;
                }
            }

            return parent::chmod($file, $mode, $recursive);
        }

        public function mkdir($path, $chmod = false, $chown = false, $chgrp = false)
        {
            return parent::mkdir($path, $chmod ? $chmod : self::dir_mode(), $chown, $chgrp);
        }
    }
}

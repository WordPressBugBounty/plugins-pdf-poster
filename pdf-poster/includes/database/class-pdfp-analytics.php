<?php

namespace PDFPro\Database;

if (!defined('ABSPATH'))
    exit;

if (!class_exists('PDFPro\Database\PDFP_Analytics')) {
    /** Document Insights storage. */
    class PDFP_Analytics
    {
        protected $table;
        protected $version = 3;
        protected $name = 'pdfposter_stats';

        public function __construct(PDFP_Table $table)
        {
            $this->table = $table;
        }

        public function getName()
        {
            global $wpdb;
            return $wpdb->prefix . $this->name;
        }

        /** Create the daily rollup table. */
        public function install()
        {
            return $this->table->create($this->name, "
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            doc_id VARCHAR(64) NOT NULL,
            post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            day DATE NOT NULL,
            views INT UNSIGNED NOT NULL DEFAULT 0,
            unique_views INT UNSIGNED NOT NULL DEFAULT 0,
            downloads INT UNSIGNED NOT NULL DEFAULT 0,
            prints INT UNSIGNED NOT NULL DEFAULT 0,
            fullscreens INT UNSIGNED NOT NULL DEFAULT 0,
            shares INT UNSIGNED NOT NULL DEFAULT 0,
            completions INT UNSIGNED NOT NULL DEFAULT 0,
            depth_sum INT UNSIGNED NOT NULL DEFAULT 0,
            dwell_ms BIGINT UNSIGNED NOT NULL DEFAULT 0,
            last_seen DATETIME NULL DEFAULT NULL,
            origin_post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            UNIQUE KEY doc_day (doc_id, day),
            KEY post_day (post_id, day)
            ", $this->version);
        }

        /** Uninstall tables */
        public function uninstall()
        {
            $this->table->drop($this->getName());
        }
    }
}

<?php
/** Uninstall PDF Poster */

/** Exit if not called from WordPress uninstall context. */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/** Run the uninstall cleanup processes. */
function pdfp_uninstall_plugin() {
	global $wpdb;

	$tables = [
		$wpdb->prefix . 'pdfposter_presets',
		$wpdb->prefix . 'pdfposter_stats',
	];

	foreach ( $tables as $table ) {
		$table = sanitize_key( $table );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $table ) . '`' );
	}

	$options = [
		'fpdf_option',
		'pdfposter_presets_database_version',
		'pdfposter_stats_database_version',
		'pdfp_track_salt',
		'pdfp_track_salt_day',
	];

	foreach ( $options as $option ) {
		delete_option( $option );
	}

	$meta_keys = [
		'isGutenberg',
		'_pdfp_pdf_source',
		'_pdfp_settings',
		'_pdfp_views',
		'_pdfp_downloads',
	];

	foreach ( $meta_keys as $meta_key ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$wpdb->delete( $wpdb->postmeta, [ 'meta_key' => $meta_key ] );
	}
}

pdfp_uninstall_plugin();


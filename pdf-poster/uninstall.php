<?php
/**
 * Uninstall PDF Poster: remove everything the plugin stored, on every site of a network.
 *
 * Kept on purpose: the PDF Poster documents themselves (the pdfposter posts) and cover images in the
 * Media Library. Both are the site owner's content, not plugin settings.
 */

/** Exit if not called from WordPress uninstall context. */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * PDF Poster Pro reads the same settings, poster settings and stats as this plugin. When it is installed
 * (the free plugin is often left behind, inactive, after an upgrade), deleting the free plugin must not
 * wipe the data Pro is using.
 */
function pdfp_uninstall_pro_installed() {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	$ours = dirname( (string) WP_UNINSTALL_PLUGIN );
	foreach ( get_plugins() as $file => $data ) {
		if ( dirname( $file ) !== $ours && 'pdf-poster' === ( $data['TextDomain'] ?? '' ) ) {
			return true;
		}
	}
	return false;
}

/** Remove the plugin's data from the current site. */
function pdfp_uninstall_site() {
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
		'fpdf_option', // Legacy, unprefixed name: the plugin's settings.
		'pdfp_gutenberg_enable',
		'pdfposter_presets_database_version',
		'pdfposter_stats_database_version',
		'pdfp_track_salt',
		'pdfp_track_salt_day',
		'pdfp_remote_hosts_seeded',
		'pdfp_selector_block_migrated',
	];

	foreach ( $options as $option ) {
		delete_option( $option );
	}

	// Legacy, unprefixed keys: only ever set on PDF Poster documents, so only removed from those.
	foreach ( [ '_fpdf', 'isGutenberg' ] as $meta_key ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE pm FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type = %s",
				$meta_key,
				'pdfposter'
			)
		);
	}

	// Prefixed keys: PDF Poster documents, and the cover images and PDFs in the Media Library.
	$meta_keys = [
		'_pdfp_pdf_source',
		'_pdfp_settings',
		'_pdfp_views',
		'_pdfp_downloads',
		'_pdfp_cover_id',
		'_pdfp_cover_auto',
		'_pdfp_cover_hash',
		'_pdfp_cover_page',
		'_pdfp_cover_error',
		'_pdfp_cover_of',
	];

	foreach ( $meta_keys as $meta_key ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$wpdb->delete( $wpdb->postmeta, [ 'meta_key' => $meta_key ] );
	}

	// Every pdfp_* transient (embed origins, template-image and remote-PDF failures, locks, rate limits, cover lookups).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_pdfp_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_pdfp_' ) . '%'
		)
	);

	wp_clear_scheduled_hook( 'pdfp_stats_prune' );

	// Cached remote PDFs and template images.
	$uploads = wp_upload_dir( null, false );
	if ( empty( $uploads['error'] ) && ! empty( $uploads['basedir'] ) ) {
		foreach ( [ 'pdfp-remote', 'pdfp-templates' ] as $folder ) {
			$dir = trailingslashit( $uploads['basedir'] ) . $folder;
			if ( is_dir( $dir ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
				require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
				$fs = new WP_Filesystem_Direct( null );
				$fs->rmdir( $dir, true );
			}
		}
	}
}

/** Run the uninstall cleanup processes. */
function pdfp_uninstall_plugin() {
	if ( pdfp_uninstall_pro_installed() ) {
		return;
	}

	if ( is_multisite() ) {
		foreach ( get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $site_id ) {
			switch_to_blog( (int) $site_id );
			pdfp_uninstall_site();
			restore_current_blog();
		}
	} else {
		pdfp_uninstall_site();
	}

	// User meta is shared by every site of a network: removed once.
	foreach ( [ 'pdfp_hide_import_welcome', 'pdfp_templates_skip_on_new', 'pdfp_promo_banner_dismissed_v5' ] as $user_meta ) {
		delete_metadata( 'user', 0, $user_meta, '', true );
	}
}

pdfp_uninstall_plugin();

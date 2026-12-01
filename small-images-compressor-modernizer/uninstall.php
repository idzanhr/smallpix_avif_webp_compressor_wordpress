<?php
/**
 * Uninstall: remove settings and per-image records. Image files, WebP/AVIF files and
 * backups are left in place on purpose (use "Restore everything" before uninstalling
 * if you want your untouched originals back).
 *
 * @package SICM
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * Copyright (C) 2026 Marko Idžan (https://idzan.hr), with contributions from Claude (Anthropic)
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'sicm_settings' );
delete_post_meta_by_key( '_sicm_data' );
delete_post_meta_by_key( '_sicm_orig' );
delete_post_meta_by_key( '_sicm_new' );
wp_clear_scheduled_hook( 'sicm_process_attachment' );

$sicm_uploads = wp_get_upload_dir();
$sicm_file    = trailingslashit( $sicm_uploads['basedir'] ) . '.htaccess';
if ( file_exists( $sicm_file ) ) {
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	insert_with_markers( $sicm_file, 'Small Images Compressor and Modernizer', array() );
}

<?php
/**
 * Attachment-level optimization: backups, compression, WebP/AVIF, restore and cleanup.
 *
 * @package SICM
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * Copyright (C) 2026 Marko Idžan (https://idzan.hr), with contributions from Claude (Anthropic)
 */

defined( 'ABSPATH' ) || exit;

class SICM_Optimizer {

	const META      = '_sicm_data';
	const META_ORIG = '_sicm_orig';
	const META_NEW  = '_sicm_new';

	const MIMES = array( 'image/jpeg', 'image/png', 'image/webp' );

	public static function init() {
		add_filter( 'wp_generate_attachment_metadata', array( __CLASS__, 'on_upload' ), 99, 2 );
		add_action( 'sicm_process_attachment', array( __CLASS__, 'cron_process' ) );
		add_action( 'delete_attachment', array( __CLASS__, 'on_delete' ) );
		add_filter( 'big_image_size_threshold', array( __CLASS__, 'big_image_threshold' ), 20 );
	}

	/* ------------------------------------------------------------------ hooks */

	public static function big_image_threshold( $threshold ) {
		$max = (int) SICM_Settings::get( 'max_dimension' );
		if ( $max < 0 ) {
			return false;
		}
		return $max > 0 ? $max : $threshold;
	}

	public static function on_upload( $metadata, $attachment_id ) {
		if ( ! SICM_Settings::get( 'auto_optimize' ) || ! self::is_supported( $attachment_id ) ) {
			return $metadata;
		}
		if ( SICM_Settings::get( 'background' ) ) {
			if ( ! wp_next_scheduled( 'sicm_process_attachment', array( (int) $attachment_id ) ) ) {
				wp_schedule_single_event( time() + 5, 'sicm_process_attachment', array( (int) $attachment_id ) );
			}
			return $metadata;
		}
		/*
		 * Metadata is not saved yet at this point, so pass it along. The filter can run twice:
		 * 'create' after upload and 'update' when sub-sizes are added later (WordPress 7.1+
		 * client-side media processing, or wp_update_image_subsizes()). Forcing a run from
		 * backup makes the second pass pick up every size without double compression.
		 */
		self::optimize( $attachment_id, array( 'meta' => $metadata, 'force' => true ) );
		return $metadata;
	}

	public static function cron_process( $attachment_id ) {
		// Only scheduled by uploads, so always process the final set of sizes from the originals.
		self::optimize( (int) $attachment_id, array( 'force' => true ) );
	}

	public static function on_delete( $attachment_id ) {
		if ( ! get_post_meta( $attachment_id, self::META, true ) ) {
			return;
		}
		foreach ( self::collect_files( $attachment_id, null, true ) as $path ) {
			self::delete_modern_versions( $path );
			$backup = self::backup_path( $path );
			if ( $backup && file_exists( $backup ) ) {
				wp_delete_file( $backup );
			}
		}
	}

	/* ------------------------------------------------------------- public API */

	public static function is_supported( $attachment_id ) {
		return in_array( get_post_mime_type( $attachment_id ), self::MIMES, true );
	}

	/**
	 * @return array|null Stored record.
	 */
	public static function get_record( $attachment_id ) {
		$data = get_post_meta( $attachment_id, self::META, true );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Optimize one attachment.
	 *
	 * @param int   $attachment_id Attachment.
	 * @param array $args {
	 *     @type array $meta        Attachment metadata (when not saved yet).
	 *     @type bool  $force       Re-process even if already done.
	 *     @type bool  $from_backup Restore originals from backup first when re-processing (avoids double compression).
	 * }
	 * @return array|WP_Error Record.
	 */
	public static function optimize( $attachment_id, $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'meta'        => null,
				'force'       => false,
				'from_backup' => true,
			)
		);

		$attachment_id = (int) $attachment_id;
		if ( ! self::is_supported( $attachment_id ) ) {
			return new WP_Error( 'sicm_mime', __( 'Only JPEG, PNG and WebP images are processed.', 'small-images-compressor-modernizer' ) );
		}

		$existing = self::get_record( $attachment_id );
		if ( $existing && ! $args['force'] && 'optimized' === $existing['status'] && ! self::is_stale( $attachment_id, $existing ) ) {
			return $existing;
		}

		if ( '' === SICM_Engine::driver() ) {
			return self::save_error( $attachment_id, __( 'Neither Imagick nor GD is available on this server.', 'small-images-compressor-modernizer' ) );
		}

		if ( $existing && $args['from_backup'] ) {
			self::restore_files( $attachment_id, $args['meta'] );
		}

		$files = self::collect_files( $attachment_id, $args['meta'] );
		if ( ! $files ) {
			return self::save_error( $attachment_id, __( 'Image file not found.', 'small-images-compressor-modernizer' ) );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		$s      = SICM_Settings::get();
		$record = array(
			'v'      => 1,
			'status' => 'optimized',
			'file'   => self::relative( reset( $files ) ),
			'orig'   => 0,
			'opt'    => 0,
			'webp'   => 0,
			'avif'   => 0,
			'nwebp'  => 0,
			'navif'  => 0,
			'files'  => 0,
			'backup' => false,
			'engine' => SICM_Engine::driver(),
			'errors' => array(),
			'time'   => time(),
		);

		foreach ( $files as $path ) {
			clearstatcache( true, $path );
			$before = (int) filesize( $path );
			$mime   = self::mime_of( $path );
			if ( ! $mime ) {
				continue;
			}
			++$record['files'];
			$record['orig'] += $before;

			// Remove leftovers from an earlier run.
			self::delete_modern_versions( $path );

			// 1) Modern formats are created from the untouched file for best quality.
			$made = array();
			foreach ( array( 'avif', 'webp' ) as $format ) {
				if ( empty( $s[ $format ] ) || 'image/' . $format === $mime || ! SICM_Engine::supports( $format ) ) {
					continue;
				}
				$size = SICM_Engine::convert( $path, $format );
				if ( is_wp_error( $size ) ) {
					$record['errors'][ $format ] = $size->get_error_message();
				} else {
					$made[ $format ] = $size;
				}
			}

			// 2) Compress the file itself.
			$after = $before;
			if ( ! empty( $s['compress'] ) ) {
				$can_backup = ! $s['backup'] || self::backup_file( $path );
				if ( $can_backup ) {
					$res = SICM_Engine::compress( $path, $mime );
					if ( is_wp_error( $res ) ) {
						$record['errors']['compress'] = $res->get_error_message();
					} else {
						$after = $res;
					}
				} else {
					$record['errors']['backup'] = __( 'Backup failed, file left untouched.', 'small-images-compressor-modernizer' );
				}
			}
			$record['opt'] += $after;

			// 3) Keep modern versions only if they beat the (compressed) original.
			foreach ( $made as $format => $size ) {
				if ( $size >= $after ) {
					wp_delete_file( $path . '.' . $format );
					continue;
				}
				$record[ $format ] += $size;
				++$record[ 'n' . $format ];
			}
		}

		$record['backup'] = $s['backup'] && self::has_backup( $files );

		if ( ! $record['files'] ) {
			return self::save_error( $attachment_id, __( 'Image file not found.', 'small-images-compressor-modernizer' ) );
		}

		update_post_meta( $attachment_id, self::META, $record );
		update_post_meta( $attachment_id, self::META_ORIG, $record['orig'] );
		update_post_meta( $attachment_id, self::META_NEW, self::best_total( $record ) );

		/**
		 * Fires after an attachment has been optimized.
		 */
		do_action( 'sicm_optimized', $attachment_id, $record );

		return $record;
	}

	/**
	 * Undo everything for one attachment.
	 *
	 * @return true|WP_Error
	 */
	public static function restore( $attachment_id ) {
		$record = self::get_record( $attachment_id );
		if ( ! $record ) {
			return new WP_Error( 'sicm_not_optimized', __( 'This image has not been optimized.', 'small-images-compressor-modernizer' ) );
		}
		self::restore_files( $attachment_id );
		foreach ( self::collect_files( $attachment_id ) as $path ) {
			self::delete_modern_versions( $path );
		}
		delete_post_meta( $attachment_id, self::META );
		delete_post_meta( $attachment_id, self::META_ORIG );
		delete_post_meta( $attachment_id, self::META_NEW );
		do_action( 'sicm_restored', $attachment_id );
		return true;
	}

	/**
	 * Size a visitor actually downloads in the best case (AVIF > WebP > original) – used for stats.
	 */
	public static function best_total( $record ) {
		if ( $record['navif'] && $record['navif'] >= $record['files'] ) {
			return (int) $record['avif'];
		}
		if ( $record['nwebp'] && $record['nwebp'] >= $record['files'] ) {
			return (int) $record['webp'];
		}
		return (int) $record['opt'];
	}

	public static function is_stale( $attachment_id, $record ) {
		$file = get_attached_file( $attachment_id, true );
		return $file && isset( $record['file'] ) && self::relative( $file ) !== $record['file'];
	}

	/**
	 * Summary for the whole library.
	 */
	public static function stats() {
		global $wpdb;
		$mimes = "'" . implode( "','", array_map( 'esc_sql', self::MIMES ) ) . "'";

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type IN ($mimes)" );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(o.post_id) AS n, COALESCE(SUM(o.meta_value),0) AS orig, COALESCE(SUM(n.meta_value),0) AS opt
				 FROM {$wpdb->postmeta} o INNER JOIN {$wpdb->postmeta} n ON n.post_id = o.post_id AND n.meta_key = %s
				 WHERE o.meta_key = %s",
				self::META_NEW,
				self::META_ORIG
			)
		);
		$done  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s", self::META ) );
		// phpcs:enable

		$orig = $row ? (float) $row->orig : 0;
		$opt  = $row ? (float) $row->opt : 0;
		return array(
			'total'     => $total,
			'processed' => $done,
			'optimized' => $row ? (int) $row->n : 0,
			'pending'   => max( 0, $total - $done ),
			'orig'      => $orig,
			'opt'       => $opt,
			'saved'     => max( 0, $orig - $opt ),
			'percent'   => $orig > 0 ? round( ( $orig - $opt ) / $orig * 100, 1 ) : 0,
		);
	}

	/**
	 * IDs of attachments that still need work.
	 *
	 * @param int  $limit         Max.
	 * @param bool $include_error Retry failed ones too.
	 */
	public static function pending_ids( $limit = 10, $include_error = false, $exclude = array() ) {
		$meta_query = array(
			'relation' => 'OR',
			array(
				'key'     => self::META,
				'compare' => 'NOT EXISTS',
			),
		);
		if ( $include_error ) {
			$meta_query[] = array(
				'key'     => self::META_ORIG,
				'compare' => 'NOT EXISTS',
			);
		}
		$q = new WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'post_mime_type'         => self::MIMES,
				'posts_per_page'         => $limit,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'post__not_in'           => array_map( 'intval', $exclude ),
				'meta_query'             => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		);
		return array_map( 'intval', $q->posts );
	}

	public static function optimized_ids( $limit = 10, $exclude = array() ) {
		$q = new WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'posts_per_page'         => $limit,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'post__not_in'           => array_map( 'intval', $exclude ),
				'meta_key'               => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);
		return array_map( 'intval', $q->posts );
	}

	/* ----------------------------------------------------------------- files */

	/**
	 * Absolute paths of the main file and every generated size.
	 *
	 * @param int        $attachment_id Attachment.
	 * @param array|null $meta          Metadata override.
	 * @param bool       $all           Include the unscaled original regardless of settings.
	 * @return string[]
	 */
	public static function collect_files( $attachment_id, $meta = null, $all = false ) {
		$main = get_attached_file( $attachment_id, true );
		if ( ! $main ) {
			return array();
		}
		if ( ! is_array( $meta ) ) {
			$meta = wp_get_attachment_metadata( $attachment_id );
		}
		$dir   = dirname( $main );
		$files = array( $main );

		if ( is_array( $meta ) && ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size ) {
				if ( ! empty( $size['file'] ) ) {
					$files[] = $dir . '/' . wp_basename( $size['file'] );
				}
			}
		}
		if ( is_array( $meta ) && ! empty( $meta['original_image'] ) && ( $all || SICM_Settings::get( 'original_image' ) ) ) {
			$files[] = $dir . '/' . wp_basename( $meta['original_image'] );
		}

		$files = array_values( array_unique( $files ) );
		return array_values( array_filter( $files, 'file_exists' ) );
	}

	private static function mime_of( $path ) {
		$type = wp_check_filetype( $path );
		return in_array( $type['type'], self::MIMES, true ) ? $type['type'] : '';
	}

	public static function delete_modern_versions( $path ) {
		foreach ( array( 'webp', 'avif' ) as $ext ) {
			if ( file_exists( $path . '.' . $ext ) ) {
				wp_delete_file( $path . '.' . $ext );
			}
		}
	}

	private static function relative( $path ) {
		$up = wp_get_upload_dir();
		$base = trailingslashit( wp_normalize_path( $up['basedir'] ) );
		$path = wp_normalize_path( $path );
		return 0 === strpos( $path, $base ) ? substr( $path, strlen( $base ) ) : $path;
	}

	public static function backup_dir() {
		$up = wp_get_upload_dir();
		return trailingslashit( $up['basedir'] ) . 'sicm-backups';
	}

	/**
	 * Backup location for a file inside uploads, or '' when the file lives elsewhere.
	 */
	public static function backup_path( $path ) {
		$up   = wp_get_upload_dir();
		$base = trailingslashit( wp_normalize_path( $up['basedir'] ) );
		$path = wp_normalize_path( $path );
		if ( 0 !== strpos( $path, $base ) ) {
			return '';
		}
		return self::backup_dir() . '/' . substr( $path, strlen( $base ) );
	}

	private static function backup_file( $path ) {
		$backup = self::backup_path( $path );
		if ( ! $backup ) {
			return false;
		}
		if ( file_exists( $backup ) ) {
			return true; // Never overwrite the true original.
		}
		self::protect_backup_dir();
		if ( ! wp_mkdir_p( dirname( $backup ) ) ) {
			return false;
		}
		return @copy( $path, $backup ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	private static function has_backup( $files ) {
		foreach ( $files as $f ) {
			$b = self::backup_path( $f );
			if ( $b && file_exists( $b ) ) {
				return true;
			}
		}
		return false;
	}

	private static function restore_files( $attachment_id, $meta = null ) {
		foreach ( self::collect_files( $attachment_id, $meta, true ) as $path ) {
			$backup = self::backup_path( $path );
			if ( $backup && file_exists( $backup ) ) {
				if ( @copy( $backup, $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					wp_delete_file( $backup );
				}
			}
		}
	}

	private static function protect_backup_dir() {
		$dir = self::backup_dir();
		if ( file_exists( $dir . '/index.php' ) ) {
			return;
		}
		wp_mkdir_p( $dir );
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		@file_put_contents( $dir . '/index.php', "<?php // Silence is golden.\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		@file_put_contents( $dir . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		// phpcs:enable
	}

	private static function save_error( $attachment_id, $message ) {
		$record = array(
			'v'      => 1,
			'status' => 'error',
			'errors' => array( 'general' => $message ),
			'time'   => time(),
		);
		update_post_meta( $attachment_id, self::META, $record );
		delete_post_meta( $attachment_id, self::META_ORIG );
		delete_post_meta( $attachment_id, self::META_NEW );
		return new WP_Error( 'sicm_error', $message );
	}
}

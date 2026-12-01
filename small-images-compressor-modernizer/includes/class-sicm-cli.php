<?php
/**
 * WP-CLI commands.
 *
 * @package SICM
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * Copyright (C) 2026 Marko Idžan (https://idzan.hr), with contributions from Claude (Anthropic)
 */

defined( 'ABSPATH' ) || exit;

/**
 * Compress images and create WebP/AVIF versions locally.
 */
class SICM_CLI {

	/**
	 * Optimize images.
	 *
	 * ## OPTIONS
	 *
	 * [<id>...]
	 * : Attachment IDs.
	 *
	 * [--all]
	 * : Process every image that has not been optimized yet.
	 *
	 * [--force]
	 * : Re-optimize even if already done (starts again from the backup).
	 *
	 * [--retry]
	 * : With --all, also retry images that failed earlier.
	 *
	 * ## EXAMPLES
	 *
	 *     wp sicm optimize --all
	 *     wp sicm optimize 12 34 --force
	 */
	public function optimize( $args, $assoc ) {
		$force = ! empty( $assoc['force'] );
		if ( ! empty( $assoc['all'] ) ) {
			$skip  = array();
			$count = 0;
			while ( $ids = SICM_Optimizer::pending_ids( 20, ! empty( $assoc['retry'] ), $skip ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
				foreach ( $ids as $id ) {
					$this->run_one( $id, true );
					$skip[] = $id;
					++$count;
				}
				if ( function_exists( 'wp_cache_flush_runtime' ) ) {
					wp_cache_flush_runtime();
				}
			}
			WP_CLI::success( sprintf( '%d image(s) processed.', $count ) );
			return;
		}
		if ( ! $args ) {
			WP_CLI::error( 'Pass attachment IDs or --all.' );
		}
		foreach ( $args as $id ) {
			$this->run_one( (int) $id, $force );
		}
	}

	private function run_one( $id, $force ) {
		$res = SICM_Optimizer::optimize( $id, array( 'force' => $force ) );
		if ( is_wp_error( $res ) ) {
			WP_CLI::warning( sprintf( '#%d %s', $id, $res->get_error_message() ) );
			return;
		}
		$pct = $res['orig'] > 0 ? round( ( $res['orig'] - SICM_Optimizer::best_total( $res ) ) / $res['orig'] * 100, 1 ) : 0;
		WP_CLI::log( sprintf( '#%d %s → %s (best -%s%%) webp:%d avif:%d', $id, size_format( $res['orig'], 1 ), size_format( $res['opt'], 1 ), $pct, $res['nwebp'], $res['navif'] ) );
	}

	/**
	 * Restore originals from backup and remove WebP/AVIF files.
	 *
	 * ## OPTIONS
	 *
	 * [<id>...]
	 * : Attachment IDs.
	 *
	 * [--all]
	 * : Restore every optimized image.
	 */
	public function restore( $args, $assoc ) {
		$ids = $args;
		if ( ! empty( $assoc['all'] ) ) {
			$ids = array();
			$skip = array();
			while ( $batch = SICM_Optimizer::optimized_ids( 50, $skip ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
				foreach ( $batch as $id ) {
					$this->restore_one( $id );
					$skip[] = $id;
				}
			}
			WP_CLI::success( 'Done.' );
			return;
		}
		foreach ( $ids as $id ) {
			$this->restore_one( (int) $id );
		}
	}

	private function restore_one( $id ) {
		$res = SICM_Optimizer::restore( $id );
		if ( is_wp_error( $res ) ) {
			WP_CLI::warning( sprintf( '#%d %s', $id, $res->get_error_message() ) );
		} else {
			WP_CLI::log( sprintf( '#%d restored', $id ) );
		}
	}

	/**
	 * Library statistics.
	 */
	public function stats() {
		$s = SICM_Optimizer::stats();
		WP_CLI::log( sprintf( 'Images: %d  processed: %d  remaining: %d', $s['total'], $s['processed'], $s['pending'] ) );
		WP_CLI::log( sprintf( 'Saved: %s of %s (%s%%)', size_format( $s['saved'], 2 ), size_format( $s['orig'], 2 ), $s['percent'] ) );
	}

	/**
	 * Show what this server's PHP can encode.
	 */
	public function env() {
		foreach ( SICM_Engine::capabilities() as $k => $v ) {
			WP_CLI::log( str_pad( $k, 14 ) . ( $v ? 'yes' : 'no' ) );
		}
		WP_CLI::log( 'engine        ' . SICM_Engine::driver() );
	}
}

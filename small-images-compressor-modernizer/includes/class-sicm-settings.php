<?php
/**
 * Settings storage and lifecycle.
 *
 * @package SICM
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * Copyright (C) 2026 Marko Idžan (https://idzan.hr), with contributions from Claude (Anthropic)
 */

defined( 'ABSPATH' ) || exit;

class SICM_Settings {

	const OPTION = 'sicm_settings';

	/** @var array|null */
	private static $cache = null;

	public static function defaults() {
		return array(
			'auto_optimize'   => 1,   // Optimize new uploads.
			'background'      => 1,   // Optimize new uploads via WP-Cron instead of during the upload request.
			'compress'        => 1,   // Re-compress the JPEG / PNG / WebP files themselves.
			'jpeg_quality'    => 82,
			'png_lossy'       => 0,   // Reduce PNGs to a 256 colour palette.
			'webp'            => 1,
			'webp_quality'    => 80,
			'avif'            => 1,
			'avif_quality'    => 60,
			'strip_metadata'  => 1,
			'backup'          => 1,
			'original_image'  => 0,   // Also process the unscaled original WordPress keeps for big uploads.
			'max_dimension'   => 0,   // 0 = WordPress default (2560px), -1 = never scale, >0 = custom.
			'delivery'        => 'picture', // picture | rewrite | none.
			'engine'          => 'auto',    // auto | imagick | gd.
		);
	}

	public static function get( $key = null ) {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		}
		if ( null === $key ) {
			return self::$cache;
		}
		return isset( self::$cache[ $key ] ) ? self::$cache[ $key ] : null;
	}

	public static function flush() {
		self::$cache = null;
	}

	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$d     = self::defaults();
		$out   = array();

		foreach ( array( 'auto_optimize', 'background', 'compress', 'png_lossy', 'webp', 'avif', 'strip_metadata', 'backup', 'original_image' ) as $bool ) {
			$out[ $bool ] = empty( $input[ $bool ] ) ? 0 : 1;
		}
		foreach ( array( 'jpeg_quality', 'webp_quality', 'avif_quality' ) as $q ) {
			$val       = isset( $input[ $q ] ) ? absint( $input[ $q ] ) : $d[ $q ];
			$out[ $q ] = max( 1, min( 100, $val ) );
		}
		$max                  = isset( $input['max_dimension'] ) ? (int) $input['max_dimension'] : 0;
		$out['max_dimension'] = ( $max < 0 ) ? -1 : ( $max > 0 ? max( 320, $max ) : 0 );
		$out['delivery']      = ( isset( $input['delivery'] ) && in_array( $input['delivery'], array( 'picture', 'rewrite', 'none' ), true ) ) ? $input['delivery'] : $d['delivery'];
		$out['engine']        = ( isset( $input['engine'] ) && in_array( $input['engine'], array( 'auto', 'imagick', 'gd' ), true ) ) ? $input['engine'] : $d['engine'];

		self::$cache = null;
		return $out;
	}

	public static function activate() {
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, self::defaults() );
		}
		self::flush();
		if ( 'rewrite' === self::get( 'delivery' ) ) {
			SICM_Frontend::write_htaccess( true );
		}
	}

	public static function deactivate() {
		SICM_Frontend::write_htaccess( false );
		wp_clear_scheduled_hook( 'sicm_process_attachment' );
	}
}

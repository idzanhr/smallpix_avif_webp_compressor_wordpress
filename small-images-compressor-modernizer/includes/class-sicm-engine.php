<?php
/**
 * Local image encoder: Imagick first, GD as fallback. No remote services.
 *
 * @package SICM
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * Copyright (C) 2026 Marko Idžan (https://idzan.hr), with contributions from Claude (Anthropic)
 */

defined( 'ABSPATH' ) || exit;

class SICM_Engine {

	/** @var array */
	private static $caps = null;

	/**
	 * What the server can do.
	 *
	 * @return array{imagick:bool,gd:bool,imagick_webp:bool,imagick_avif:bool,gd_webp:bool,gd_avif:bool}
	 */
	public static function capabilities() {
		if ( null !== self::$caps ) {
			return self::$caps;
		}
		$caps = array(
			'imagick'      => false,
			'gd'           => false,
			'imagick_webp' => false,
			'imagick_avif' => false,
			'gd_webp'      => false,
			'gd_avif'      => false,
		);

		if ( extension_loaded( 'imagick' ) && class_exists( 'Imagick' ) ) {
			try {
				$formats              = Imagick::queryFormats();
				$caps['imagick']      = in_array( 'JPEG', $formats, true ) && in_array( 'PNG', $formats, true );
				$caps['imagick_webp'] = in_array( 'WEBP', $formats, true );
				$caps['imagick_avif'] = in_array( 'AVIF', $formats, true );
			} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			}
		}

		if ( function_exists( 'gd_info' ) ) {
			$info            = gd_info();
			$caps['gd']      = ! empty( $info['JPEG Support'] ) && ! empty( $info['PNG Support'] );
			$caps['gd_webp'] = function_exists( 'imagewebp' ) && ! empty( $info['WebP Support'] );
			$caps['gd_avif'] = function_exists( 'imageavif' ) && ! empty( $info['AVIF Support'] );
		}

		self::$caps = $caps;
		return $caps;
	}

	/**
	 * Driver used for compressing JPEG/PNG/WebP sources.
	 */
	public static function driver() {
		$caps = self::capabilities();
		$pref = SICM_Settings::get( 'engine' );
		if ( 'gd' === $pref && $caps['gd'] ) {
			return 'gd';
		}
		if ( 'imagick' === $pref && $caps['imagick'] ) {
			return 'imagick';
		}
		if ( $caps['imagick'] ) {
			return 'imagick';
		}
		return $caps['gd'] ? 'gd' : '';
	}

	/**
	 * Driver used to encode a modern format, or '' if unsupported.
	 *
	 * @param string $format webp|avif.
	 */
	public static function driver_for( $format ) {
		$caps    = self::capabilities();
		$primary = self::driver();
		$order   = ( 'gd' === $primary ) ? array( 'gd', 'imagick' ) : array( 'imagick', 'gd' );
		foreach ( $order as $d ) {
			if ( ! empty( $caps[ $d . '_' . $format ] ) ) {
				return $d;
			}
		}
		return '';
	}

	public static function supports( $format ) {
		return '' !== self::driver_for( $format );
	}

	/**
	 * Re-compress a file in place. The file is only replaced if the result is smaller.
	 *
	 * @param string $path File path.
	 * @param string $mime image/jpeg|image/png|image/webp.
	 * @return int|WP_Error New size in bytes.
	 */
	public static function compress( $path, $mime ) {
		$driver = self::driver();
		if ( '' === $driver ) {
			return new WP_Error( 'sicm_no_engine', __( 'Neither Imagick nor GD is available on this server.', 'small-images-compressor-modernizer' ) );
		}
		$format = self::format_from_mime( $mime );
		if ( ! $format ) {
			return new WP_Error( 'sicm_mime', __( 'Unsupported image type.', 'small-images-compressor-modernizer' ) );
		}
		if ( 'webp' === $format && ! self::supports( 'webp' ) ) {
			return (int) filesize( $path );
		}
		if ( 'webp' === $format ) {
			$driver = self::driver_for( 'webp' );
		}

		$tmp    = $path . '.sicm-tmp';
		$result = self::encode( $driver, $path, $tmp, $format, true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		clearstatcache();
		$old = (int) filesize( $path );
		$new = file_exists( $tmp ) ? (int) filesize( $tmp ) : 0;
		if ( $new > 0 && $new < $old ) {
			$perms = fileperms( $path ) & 0777;
			if ( ! @rename( $tmp, $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				wp_delete_file( $tmp );
				return new WP_Error( 'sicm_write', __( 'Could not replace the file (check permissions).', 'small-images-compressor-modernizer' ) );
			}
			@chmod( $path, $perms ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return $new;
		}
		if ( file_exists( $tmp ) ) {
			wp_delete_file( $tmp );
		}
		return $old;
	}

	/**
	 * Create "$path.webp" or "$path.avif".
	 *
	 * @param string $path   Source.
	 * @param string $format webp|avif.
	 * @return int|WP_Error Bytes written.
	 */
	public static function convert( $path, $format ) {
		$driver = self::driver_for( $format );
		if ( '' === $driver ) {
			/* translators: %s: format name */
			return new WP_Error( 'sicm_unsupported', sprintf( __( '%s is not supported by Imagick or GD on this server.', 'small-images-compressor-modernizer' ), strtoupper( $format ) ) );
		}
		$dest   = $path . '.' . $format;
		$tmp    = $dest . '.sicm-tmp';
		$result = self::encode( $driver, $path, $tmp, $format, false );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		clearstatcache();
		if ( ! file_exists( $tmp ) || 0 === filesize( $tmp ) ) {
			if ( file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
			}
			return new WP_Error( 'sicm_encode', __( 'Encoder produced an empty file.', 'small-images-compressor-modernizer' ) );
		}
		if ( ! @rename( $tmp, $dest ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			wp_delete_file( $tmp );
			return new WP_Error( 'sicm_write', __( 'Could not write the converted file.', 'small-images-compressor-modernizer' ) );
		}
		return (int) filesize( $dest );
	}

	public static function format_from_mime( $mime ) {
		$map = array(
			'image/jpeg' => 'jpeg',
			'image/jpg'  => 'jpeg',
			'image/pjpeg'=> 'jpeg',
			'image/png'  => 'png',
			'image/webp' => 'webp',
		);
		return isset( $map[ $mime ] ) ? $map[ $mime ] : '';
	}

	private static function quality( $format ) {
		switch ( $format ) {
			case 'jpeg':
				return (int) SICM_Settings::get( 'jpeg_quality' );
			case 'webp':
				return (int) SICM_Settings::get( 'webp_quality' );
			case 'avif':
				return (int) SICM_Settings::get( 'avif_quality' );
		}
		return 90;
	}

	/**
	 * @param string $driver   imagick|gd.
	 * @param string $src      Source path.
	 * @param string $dest     Destination path.
	 * @param string $format   jpeg|png|webp|avif (output).
	 * @param bool   $same     True when re-compressing in place (source format === output format).
	 * @return true|WP_Error
	 */
	private static function encode( $driver, $src, $dest, $format, $same ) {
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'image' );
		}
		try {
			return 'imagick' === $driver
				? self::encode_imagick( $src, $dest, $format, $same )
				: self::encode_gd( $src, $dest, $format, $same );
		} catch ( Throwable $e ) {
			if ( file_exists( $dest ) ) {
				wp_delete_file( $dest );
			}
			return new WP_Error( 'sicm_encode', $e->getMessage() );
		}
	}

	private static function encode_imagick( $src, $dest, $format, $same ) {
		$im = new Imagick();
		$im->readImage( $src );

		if ( $im->getNumberImages() > 1 ) {
			$im->clear();
			return new WP_Error( 'sicm_animated', __( 'Animated images are skipped.', 'small-images-compressor-modernizer' ) );
		}

		self::imagick_orient( $im );

		if ( SICM_Settings::get( 'strip_metadata' ) ) {
			$icc = null;
			try {
				$profiles = $im->getImageProfiles( 'icc', true );
				$icc      = isset( $profiles['icc'] ) ? $profiles['icc'] : null;
			} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			}
			$im->stripImage();
			if ( $icc ) {
				$im->profileImage( 'icc', $icc ); // Keep colours correct.
			}
		}

		$quality = self::quality( $format );

		switch ( $format ) {
			case 'jpeg':
				$im->setImageFormat( 'jpeg' );
				$im->setImageCompression( Imagick::COMPRESSION_JPEG );
				$im->setImageCompressionQuality( $quality );
				$im->setInterlaceScheme( Imagick::INTERLACE_PLANE ); // Progressive.
				if ( $quality < 90 ) {
					$im->setSamplingFactors( array( '2x2', '1x1', '1x1' ) );
				}
				break;

			case 'png':
				$im->setImageFormat( 'png' );
				if ( SICM_Settings::get( 'png_lossy' ) && $im->getImageColors() > 256 ) {
					$im->quantizeImage( 256, Imagick::COLORSPACE_SRGB, 0, true, false );
				}
				$im->setOption( 'png:compression-level', '9' );
				$im->setOption( 'png:compression-filter', '5' );
				break;

			case 'webp':
				$im->setImageFormat( 'webp' );
				$im->setImageCompressionQuality( $quality );
				$im->setOption( 'webp:method', '6' );
				if ( $im->getImageAlphaChannel() ) {
					$im->setOption( 'webp:alpha-quality', '95' );
				}
				break;

			case 'avif':
				$im->setImageFormat( 'avif' );
				$im->setImageCompressionQuality( $quality );
				$im->setOption( 'heic:speed', '6' );
				break;
		}

		$ok = $im->writeImage( $format . ':' . $dest );
		$im->clear();
		return $ok ? true : new WP_Error( 'sicm_encode', __( 'Imagick failed to write the image.', 'small-images-compressor-modernizer' ) );
	}

	private static function imagick_orient( Imagick $im ) {
		$orientation = $im->getImageOrientation();
		if ( $orientation <= 1 ) {
			return;
		}
		if ( method_exists( $im, 'autoOrient' ) ) {
			$im->autoOrient();
		} else {
			switch ( $orientation ) {
				case Imagick::ORIENTATION_TOPRIGHT:
					$im->flopImage();
					break;
				case Imagick::ORIENTATION_BOTTOMRIGHT:
					$im->rotateImage( 'none', 180 );
					break;
				case Imagick::ORIENTATION_BOTTOMLEFT:
					$im->flipImage();
					break;
				case Imagick::ORIENTATION_LEFTTOP:
					$im->rotateImage( 'none', 90 );
					$im->flopImage();
					break;
				case Imagick::ORIENTATION_RIGHTTOP:
					$im->rotateImage( 'none', 90 );
					break;
				case Imagick::ORIENTATION_RIGHTBOTTOM:
					$im->rotateImage( 'none', -90 );
					$im->flopImage();
					break;
				case Imagick::ORIENTATION_LEFTBOTTOM:
					$im->rotateImage( 'none', -90 );
					break;
			}
		}
		$im->setImageOrientation( Imagick::ORIENTATION_TOPLEFT );
	}

	private static function encode_gd( $src, $dest, $format, $same ) {
		$info = @getimagesize( $src ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $info ) {
			return new WP_Error( 'sicm_read', __( 'Could not read image.', 'small-images-compressor-modernizer' ) );
		}

		switch ( $info[2] ) {
			case IMAGETYPE_JPEG:
				$img = imagecreatefromjpeg( $src );
				break;
			case IMAGETYPE_PNG:
				$img = imagecreatefrompng( $src );
				break;
			case IMAGETYPE_WEBP:
				if ( ! function_exists( 'imagecreatefromwebp' ) ) {
					return new WP_Error( 'sicm_read', __( 'GD cannot read WebP on this server.', 'small-images-compressor-modernizer' ) );
				}
				if ( self::is_animated_webp( $src ) ) {
					return new WP_Error( 'sicm_animated', __( 'Animated images are skipped.', 'small-images-compressor-modernizer' ) );
				}
				$img = imagecreatefromwebp( $src );
				break;
			default:
				return new WP_Error( 'sicm_mime', __( 'Unsupported image type.', 'small-images-compressor-modernizer' ) );
		}
		if ( ! $img ) {
			return new WP_Error( 'sicm_read', __( 'Could not decode image.', 'small-images-compressor-modernizer' ) );
		}

		if ( IMAGETYPE_JPEG === $info[2] ) {
			$img = self::gd_orient( $img, $src );
		}

		// Palette PNGs must stay palette when re-saved as PNG, but WebP/AVIF need truecolor.
		if ( 'png' !== $format && ! imageistruecolor( $img ) ) {
			imagepalettetotruecolor( $img );
		}
		imagealphablending( $img, false );
		imagesavealpha( $img, true );

		$quality = self::quality( $format );
		$ok      = false;

		switch ( $format ) {
			case 'jpeg':
				imageinterlace( $img, true );
				$ok = imagejpeg( $img, $dest, $quality );
				break;
			case 'png':
				if ( SICM_Settings::get( 'png_lossy' ) && imageistruecolor( $img ) ) {
					imagetruecolortopalette( $img, true, 256 );
				}
				$ok = imagepng( $img, $dest, 9, PNG_ALL_FILTERS );
				break;
			case 'webp':
				$ok = imagewebp( $img, $dest, $quality );
				break;
			case 'avif':
				$ok = imageavif( $img, $dest, $quality, 6 );
				break;
		}
		imagedestroy( $img );

		return $ok ? true : new WP_Error( 'sicm_encode', __( 'GD failed to write the image.', 'small-images-compressor-modernizer' ) );
	}

	private static function gd_orient( $img, $src ) {
		if ( ! function_exists( 'exif_read_data' ) ) {
			return $img;
		}
		$exif = @exif_read_data( $src ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$o    = isset( $exif['Orientation'] ) ? (int) $exif['Orientation'] : 1;
		if ( $o <= 1 || $o > 8 ) {
			return $img;
		}
		if ( in_array( $o, array( 2, 4, 5, 7 ), true ) ) {
			imageflip( $img, IMG_FLIP_HORIZONTAL );
		}
		$angle = array(
			3 => 180,
			4 => 180,
			5 => 270,
			6 => 270,
			7 => 90,
			8 => 90,
		);
		if ( isset( $angle[ $o ] ) ) {
			$rotated = imagerotate( $img, $angle[ $o ], 0 );
			if ( $rotated ) {
				imagedestroy( $img );
				$img = $rotated;
			}
		}
		return $img;
	}

	private static function is_animated_webp( $path ) {
		$head = file_get_contents( $path, false, null, 0, 64 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return $head && false !== strpos( $head, 'ANIM' );
	}
}

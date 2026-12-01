<?php
/**
 * Serving WebP/AVIF to visitors: <picture> tags or server rewrite rules.
 *
 * @package SICM
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * Copyright (C) 2026 Marko Idžan (https://idzan.hr), with contributions from Claude (Anthropic)
 */

defined( 'ABSPATH' ) || exit;

class SICM_Frontend {

	const MARKER = 'Small Images Compressor and Modernizer';

	/** @var array */
	private static $exists = array();

	/** @var array|null */
	private static $base = null;

	public static function init() {
		if ( 'picture' === SICM_Settings::get( 'delivery' ) && ! is_admin() ) {
			add_action( 'template_redirect', array( __CLASS__, 'start_buffer' ), 1 );
		}
	}

	/* -------------------------------------------------------- <picture> mode */

	public static function start_buffer() {
		if ( is_feed() || is_embed() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || is_customize_preview() ) {
			return;
		}
		/**
		 * Disable <picture> rewriting for the current request.
		 *
		 * @param bool $enabled Default true.
		 */
		if ( ! apply_filters( 'sicm_enable_picture', true ) ) {
			return;
		}
		ob_start( array( __CLASS__, 'filter_html' ) );
	}

	/**
	 * Wrap every eligible <img> into <picture> with AVIF/WebP <source>s.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public static function filter_html( $html ) {
		if ( ! is_string( $html ) || false === stripos( $html, '<img' ) ) {
			return $html;
		}
		foreach ( headers_list() as $header ) {
			if ( 0 === stripos( $header, 'content-type:' ) && false === stripos( $header, 'html' ) ) {
				return $html;
			}
		}
		$out = preg_replace_callback(
			'#<(script|style|textarea|noscript|picture|svg)\b.*?</\1\s*>|<img\b[^>]*>#is',
			array( __CLASS__, 'replace_match' ),
			$html
		);
		return null === $out ? $html : $out;
	}

	public static function replace_match( $m ) {
		if ( ! empty( $m[1] ) ) {
			return $m[0]; // Leave scripts, existing <picture> elements, etc. alone.
		}
		return self::img_to_picture( $m[0] );
	}

	public static function img_to_picture( $img ) {
		if ( false !== stripos( $img, 'sicm-skip' ) || false !== stripos( $img, 'data-sicm-skip' ) ) {
			return $img;
		}
		$src = self::attr( $img, 'src' );
		if ( '' === $src || 0 === strpos( $src, 'data:' ) ) {
			return $img;
		}
		$srcset = self::attr( $img, 'srcset' );
		$sizes  = self::attr( $img, 'sizes' );

		$candidates = array();
		if ( '' !== $srcset ) {
			foreach ( explode( ',', $srcset ) as $part ) {
				$part = trim( $part );
				if ( '' === $part ) {
					continue;
				}
				$bits         = preg_split( '/\s+/', $part, 2 );
				$candidates[] = array( $bits[0], isset( $bits[1] ) ? ' ' . $bits[1] : '' );
			}
		} else {
			$candidates[] = array( $src, '' );
		}

		$sources = '';
		foreach ( array( 'avif', 'webp' ) as $format ) {
			$list = array();
			foreach ( $candidates as $c ) {
				$modern = self::modern_url( $c[0], $format );
				if ( $modern ) {
					$list[] = $modern . $c[1];
				}
			}
			if ( ! $list ) {
				continue;
			}
			$sources .= '<source type="image/' . $format . '" srcset="' . implode( ', ', $list ) . '"' . ( '' !== $sizes ? ' sizes="' . $sizes . '"' : '' ) . '>';
		}

		if ( '' === $sources ) {
			return $img;
		}
		return '<picture class="sicm-picture">' . $sources . $img . '</picture>';
	}

	/**
	 * @return string Raw (still HTML-escaped) attribute value.
	 */
	private static function attr( $tag, $name ) {
		if ( preg_match( '/\s' . $name . '\s*=\s*(["\'])(.*?)\1/is', $tag, $m ) ) {
			return trim( $m[2] );
		}
		if ( preg_match( '/\s' . $name . '\s*=\s*([^\s>"\']+)/i', $tag, $m ) ) {
			return trim( $m[1] );
		}
		return '';
	}

	/**
	 * "photo.jpg?x" -> "photo.jpg.avif?x" when that file exists.
	 */
	private static function modern_url( $url, $format ) {
		$parts = preg_split( '/(?=[?#])/', $url, 2 );
		$clean = $parts[0];
		$tail  = isset( $parts[1] ) ? $parts[1] : '';
		$path  = self::url_to_path( $clean );
		if ( '' === $path ) {
			return '';
		}
		$file = $path . '.' . $format;
		if ( ! isset( self::$exists[ $file ] ) ) {
			self::$exists[ $file ] = file_exists( $file );
		}
		return self::$exists[ $file ] ? $clean . '.' . $format . $tail : '';
	}

	public static function url_to_path( $url ) {
		$url = html_entity_decode( $url, ENT_QUOTES );
		if ( ! preg_match( '/\.(jpe?g|png|webp)$/i', $url ) ) {
			return '';
		}
		if ( null === self::$base ) {
			$up         = wp_get_upload_dir();
			$no_scheme  = preg_replace( '#^https?:#i', '', untrailingslashit( $up['baseurl'] ) );
			self::$base = array(
				'url'  => $no_scheme,
				'path' => (string) wp_parse_url( $up['baseurl'], PHP_URL_PATH ),
				'dir'  => untrailingslashit( $up['basedir'] ),
			);
		}
		$u = preg_replace( '#^https?:#i', '', $url );
		if ( 0 === stripos( $u, self::$base['url'] . '/' ) ) {
			$rel = substr( $u, strlen( self::$base['url'] ) );
		} elseif ( '' !== self::$base['path'] && '/' === $u[0] && '/' !== substr( $u, 1, 1 ) && 0 === strpos( $u, untrailingslashit( self::$base['path'] ) . '/' ) ) {
			$rel = substr( $u, strlen( untrailingslashit( self::$base['path'] ) ) );
		} else {
			return '';
		}
		$rel = rawurldecode( $rel );
		if ( false !== strpos( $rel, '..' ) || false !== strpos( $rel, "\0" ) ) {
			return '';
		}
		return self::$base['dir'] . $rel;
	}

	/* ------------------------------------------------------ rewrite rule mode */

	public static function htaccess_rules() {
		return array(
			'<IfModule mod_rewrite.c>',
			'RewriteEngine On',
			'RewriteCond %{HTTP_ACCEPT} image/avif',
			'RewriteCond %{REQUEST_FILENAME}.avif -f',
			'RewriteRule ^(.+\.(?:jpe?g|png|webp))$ $1.avif [NC,T=image/avif,L]',
			'RewriteCond %{HTTP_ACCEPT} image/webp',
			'RewriteCond %{REQUEST_FILENAME}.webp -f',
			'RewriteRule ^(.+\.(?:jpe?g|png))$ $1.webp [NC,T=image/webp,L]',
			'</IfModule>',
			'<IfModule mod_headers.c>',
			'<FilesMatch "(?i)\.(jpe?g|png|webp|avif)$">',
			'Header append Vary Accept',
			'</FilesMatch>',
			'</IfModule>',
			'<IfModule mod_mime.c>',
			'AddType image/webp .webp',
			'AddType image/avif .avif',
			'</IfModule>',
		);
	}

	public static function nginx_rules() {
		$up   = wp_get_upload_dir();
		$path = untrailingslashit( (string) wp_parse_url( $up['baseurl'], PHP_URL_PATH ) );
		return "# http { } block\n"
			. "map \$http_accept \$sicm_avif { default \".none\"; \"~*image/avif\" \".avif\"; }\n"
			. "map \$http_accept \$sicm_webp { default \".none\"; \"~*image/webp\" \".webp\"; }\n\n"
			. "# server { } block\n"
			. "location ~* ^" . preg_quote( $path, '' ) . "/.+\\.(jpe?g|png|webp)$ {\n"
			. "    add_header Vary Accept;\n"
			. "    try_files \$uri\$sicm_avif \$uri\$sicm_webp \$uri =404;\n"
			. "}\n";
	}

	/**
	 * Add or remove the rules in wp-content/uploads/.htaccess.
	 *
	 * @param bool $enable Write (true) or remove (false).
	 * @return bool
	 */
	public static function write_htaccess( $enable ) {
		$up   = wp_get_upload_dir();
		$file = trailingslashit( $up['basedir'] ) . '.htaccess';
		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}
		if ( ! $enable && ! file_exists( $file ) ) {
			return true;
		}
		if ( ! wp_mkdir_p( $up['basedir'] ) ) {
			return false;
		}
		return (bool) insert_with_markers( $file, self::MARKER, $enable ? self::htaccess_rules() : array() );
	}
}

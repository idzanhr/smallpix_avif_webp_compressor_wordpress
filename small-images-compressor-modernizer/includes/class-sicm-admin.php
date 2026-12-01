<?php
/**
 * Admin UI: settings, bulk optimization, Media Library column and AJAX.
 *
 * @package SICM
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * Copyright (C) 2026 Marko Idžan (https://idzan.hr), with contributions from Claude (Anthropic)
 */

defined( 'ABSPATH' ) || exit;

class SICM_Admin {

	const PAGE = 'sicm';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'update_option_' . SICM_Settings::OPTION, array( __CLASS__, 'settings_changed' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( SICM_FILE ), array( __CLASS__, 'action_links' ) );

		add_filter( 'manage_media_columns', array( __CLASS__, 'add_column' ) );
		add_action( 'manage_media_custom_column', array( __CLASS__, 'render_column' ), 10, 2 );
		add_filter( 'attachment_fields_to_edit', array( __CLASS__, 'attachment_field' ), 10, 2 );

		add_action( 'wp_ajax_sicm_single', array( __CLASS__, 'ajax_single' ) );
		add_action( 'wp_ajax_sicm_bulk', array( __CLASS__, 'ajax_bulk' ) );

		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
	}

	/* -------------------------------------------------------------- plumbing */

	public static function menu() {
		add_media_page(
			__( 'Small Images Compressor and Modernizer', 'small-images-compressor-modernizer' ),
			__( 'Image Modernizer', 'small-images-compressor-modernizer' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'small-images-compressor-modernizer' ) . '</a>' );
		return $links;
	}

	private static function url( $tab = 'settings' ) {
		return add_query_arg(
			array(
				'page' => self::PAGE,
				'tab'  => $tab,
			),
			admin_url( 'upload.php' )
		);
	}

	public static function assets( $hook ) {
		$screens = array( 'upload.php', 'post.php', 'post-new.php', 'media_page_' . self::PAGE );
		if ( ! in_array( $hook, $screens, true ) ) {
			return;
		}
		wp_enqueue_style( 'sicm-admin', SICM_URL . 'assets/admin.css', array(), SICM_VERSION );
		wp_enqueue_script( 'sicm-admin', SICM_URL . 'assets/admin.js', array(), SICM_VERSION, true );
		wp_localize_script(
			'sicm-admin',
			'SICM',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'sicm' ),
				'i18n'  => array(
					'working'  => __( 'Working…', 'small-images-compressor-modernizer' ),
					'done'     => __( 'All done!', 'small-images-compressor-modernizer' ),
					'paused'   => __( 'Paused.', 'small-images-compressor-modernizer' ),
					'error'    => __( 'Request failed:', 'small-images-compressor-modernizer' ),
					'confirm'  => __( 'Restore ALL optimized images from their backups and delete their WebP/AVIF files?', 'small-images-compressor-modernizer' ),
				),
			)
		);
	}

	public static function settings_changed( $old, $new ) {
		$old_delivery = isset( $old['delivery'] ) ? $old['delivery'] : '';
		if ( $old_delivery !== $new['delivery'] ) {
			SICM_Settings::flush();
			SICM_Frontend::write_htaccess( 'rewrite' === $new['delivery'] );
		}
	}

	public static function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( '' === SICM_Engine::driver() ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Small Images Compressor and Modernizer: neither Imagick nor GD is installed in PHP, so images cannot be processed. Ask your host to enable one of them.', 'small-images-compressor-modernizer' ) . '</p></div>';
		}
	}

	/* -------------------------------------------------------------- settings */

	public static function register_settings() {
		register_setting(
			'sicm',
			SICM_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'SICM_Settings', 'sanitize' ),
				'default'           => SICM_Settings::defaults(),
			)
		);
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tabs = array(
			'settings' => __( 'Settings', 'small-images-compressor-modernizer' ),
			'bulk'     => __( 'Bulk optimize', 'small-images-compressor-modernizer' ),
			'server'   => __( 'Server & delivery', 'small-images-compressor-modernizer' ),
		);
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'settings';
		}
		echo '<div class="wrap sicm-wrap"><h1>' . esc_html__( 'Small Images Compressor and Modernizer', 'small-images-compressor-modernizer' ) . '</h1>';
		echo '<p class="sicm-tagline">' . esc_html__( 'Local compression + WebP + AVIF. No API key, no quotas, no subscription.', 'small-images-compressor-modernizer' ) . '</p>';
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			printf( '<a href="%s" class="nav-tab%s">%s</a>', esc_url( self::url( $key ) ), $key === $tab ? ' nav-tab-active' : '', esc_html( $label ) );
		}
		echo '</nav>';
		call_user_func( array( __CLASS__, 'tab_' . $tab ) );
		echo '</div>';
	}

	private static function tab_settings() {
		$s    = SICM_Settings::get();
		$name = SICM_Settings::OPTION;
		$caps = SICM_Engine::capabilities();
		?>
		<form method="post" action="options.php">
			<?php settings_fields( 'sicm' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'New uploads', 'small-images-compressor-modernizer' ); ?></th>
					<td>
						<?php self::checkbox( 'auto_optimize', __( 'Optimize images automatically when they are uploaded', 'small-images-compressor-modernizer' ) ); ?><br>
						<?php self::checkbox( 'background', __( 'Process in the background (keeps uploads fast; uses WP-Cron)', 'small-images-compressor-modernizer' ) ); ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Compression', 'small-images-compressor-modernizer' ); ?></th>
					<td>
						<?php self::checkbox( 'compress', __( 'Re-compress the original JPEG / PNG / WebP files (kept only when smaller)', 'small-images-compressor-modernizer' ) ); ?><br>
						<label><?php esc_html_e( 'JPEG quality', 'small-images-compressor-modernizer' ); ?>
							<input type="number" min="1" max="100" name="<?php echo esc_attr( $name ); ?>[jpeg_quality]" value="<?php echo esc_attr( $s['jpeg_quality'] ); ?>" class="small-text"></label>
						<p class="description"><?php esc_html_e( '82 is visually lossless for most photos. 70–75 = stronger compression, 90+ = near lossless.', 'small-images-compressor-modernizer' ); ?></p>
						<?php self::checkbox( 'png_lossy', __( 'Lossy PNG: reduce to a 256-colour palette (much smaller, may band gradients)', 'small-images-compressor-modernizer' ) ); ?><br>
						<?php self::checkbox( 'strip_metadata', __( 'Remove EXIF / camera metadata (colour profile is kept)', 'small-images-compressor-modernizer' ) ); ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Next-gen formats', 'small-images-compressor-modernizer' ); ?></th>
					<td>
						<?php self::checkbox( 'avif', __( 'Create AVIF versions', 'small-images-compressor-modernizer' ) ); ?>
						<label class="sicm-inline"><?php esc_html_e( 'quality', 'small-images-compressor-modernizer' ); ?>
							<input type="number" min="1" max="100" name="<?php echo esc_attr( $name ); ?>[avif_quality]" value="<?php echo esc_attr( $s['avif_quality'] ); ?>" class="small-text"></label>
						<?php if ( ! SICM_Engine::supports( 'avif' ) ) : ?>
							<span class="sicm-warn"><?php esc_html_e( 'Not supported by this server’s Imagick/GD – AVIF files will be skipped.', 'small-images-compressor-modernizer' ); ?></span>
						<?php endif; ?>
						<br>
						<?php self::checkbox( 'webp', __( 'Create WebP versions', 'small-images-compressor-modernizer' ) ); ?>
						<label class="sicm-inline"><?php esc_html_e( 'quality', 'small-images-compressor-modernizer' ); ?>
							<input type="number" min="1" max="100" name="<?php echo esc_attr( $name ); ?>[webp_quality]" value="<?php echo esc_attr( $s['webp_quality'] ); ?>" class="small-text"></label>
						<?php if ( ! SICM_Engine::supports( 'webp' ) ) : ?>
							<span class="sicm-warn"><?php esc_html_e( 'Not supported by this server.', 'small-images-compressor-modernizer' ); ?></span>
						<?php endif; ?>
						<p class="description"><?php esc_html_e( 'Files are saved next to the original as photo.jpg.avif / photo.jpg.webp and only kept when smaller than the original.', 'small-images-compressor-modernizer' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Serve to visitors', 'small-images-compressor-modernizer' ); ?></th>
					<td>
						<?php
						$opts = array(
							'picture' => __( '<picture> tags – works on every host (Apache, Nginx, LiteSpeed, any CDN)', 'small-images-compressor-modernizer' ),
							'rewrite' => __( 'Server rewrite – same URLs, swapped by the server (Apache/LiteSpeed automatic; Nginx needs the snippet on the “Server & delivery” tab)', 'small-images-compressor-modernizer' ),
							'none'    => __( 'Don’t serve – only generate the files', 'small-images-compressor-modernizer' ),
						);
						foreach ( $opts as $val => $label ) {
							printf(
								'<label class="sicm-block"><input type="radio" name="%s[delivery]" value="%s"%s> %s</label>',
								esc_attr( $name ),
								esc_attr( $val ),
								checked( $s['delivery'], $val, false ),
								esc_html( $label )
							);
						}
						?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Resize large uploads', 'small-images-compressor-modernizer' ); ?></th>
					<td>
						<input type="number" min="-1" name="<?php echo esc_attr( $name ); ?>[max_dimension]" value="<?php echo esc_attr( $s['max_dimension'] ); ?>" class="small-text"> px
						<p class="description"><?php esc_html_e( 'Longest side for new uploads. 0 = WordPress default (2560), -1 = never scale down.', 'small-images-compressor-modernizer' ); ?></p>
						<?php self::checkbox( 'original_image', __( 'Also optimize the full-size original WordPress keeps for scaled images', 'small-images-compressor-modernizer' ) ); ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Safety', 'small-images-compressor-modernizer' ); ?></th>
					<td>
						<?php self::checkbox( 'backup', __( 'Keep a backup of originals (uploads/sicm-backups) so every image can be restored', 'small-images-compressor-modernizer' ) ); ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Engine', 'small-images-compressor-modernizer' ); ?></th>
					<td>
						<select name="<?php echo esc_attr( $name ); ?>[engine]">
							<option value="auto" <?php selected( $s['engine'], 'auto' ); ?>><?php esc_html_e( 'Automatic (Imagick, then GD)', 'small-images-compressor-modernizer' ); ?></option>
							<option value="imagick" <?php selected( $s['engine'], 'imagick' ); ?> <?php disabled( ! $caps['imagick'] ); ?>>Imagick</option>
							<option value="gd" <?php selected( $s['engine'], 'gd' ); ?> <?php disabled( ! $caps['gd'] ); ?>>GD</option>
						</select>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<?php
	}

	private static function checkbox( $key, $label ) {
		printf(
			'<label><input type="checkbox" name="%s[%s]" value="1"%s> %s</label>',
			esc_attr( SICM_Settings::OPTION ),
			esc_attr( $key ),
			checked( (int) SICM_Settings::get( $key ), 1, false ),
			esc_html( $label )
		);
	}

	private static function tab_bulk() {
		$st = SICM_Optimizer::stats();
		?>
		<div class="sicm-cards">
			<?php echo self::stats_html( $st ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>
		<div class="sicm-bulk">
			<div class="sicm-progress"><div class="sicm-bar" style="width:<?php echo esc_attr( $st['total'] ? round( $st['processed'] / $st['total'] * 100 ) : 0 ); ?>%"></div></div>
			<p class="sicm-status" aria-live="polite"></p>
			<p>
				<button type="button" class="button button-primary" data-sicm-bulk="optimize"><?php esc_html_e( 'Optimize all remaining images', 'small-images-compressor-modernizer' ); ?></button>
				<button type="button" class="button" data-sicm-bulk="retry"><?php esc_html_e( 'Retry failed images', 'small-images-compressor-modernizer' ); ?></button>
				<button type="button" class="button" data-sicm-pause hidden><?php esc_html_e( 'Pause', 'small-images-compressor-modernizer' ); ?></button>
				<button type="button" class="button sicm-danger" data-sicm-bulk="restore"><?php esc_html_e( 'Restore everything', 'small-images-compressor-modernizer' ); ?></button>
			</p>
			<p class="description"><?php esc_html_e( 'Keep this tab open while it runs. You can pause and continue at any time; already optimized images are skipped. For very large libraries, WP-CLI is faster: wp sicm optimize --all', 'small-images-compressor-modernizer' ); ?></p>
			<ol class="sicm-log"></ol>
		</div>
		<?php
	}

	public static function stats_html( $st ) {
		$cards = array(
			__( 'Images in library', 'small-images-compressor-modernizer' ) => number_format_i18n( $st['total'] ),
			__( 'Processed', 'small-images-compressor-modernizer' )         => number_format_i18n( $st['processed'] ),
			__( 'Remaining', 'small-images-compressor-modernizer' )         => number_format_i18n( $st['pending'] ),
			__( 'Saved', 'small-images-compressor-modernizer' )             => size_format( $st['saved'], 1 ) . ' (' . number_format_i18n( $st['percent'], 1 ) . '%)',
		);
		$html = '';
		foreach ( $cards as $label => $value ) {
			$html .= '<div class="sicm-card"><span>' . esc_html( $label ) . '</span><strong>' . esc_html( $value ) . '</strong></div>';
		}
		return $html;
	}

	private static function tab_server() {
		$caps = SICM_Engine::capabilities();
		$yes  = '<span class="sicm-yes">✔</span>';
		$no   = '<span class="sicm-no">✖</span>';
		$rows = array(
			'Imagick'              => $caps['imagick'],
			'Imagick → WebP'       => $caps['imagick_webp'],
			'Imagick → AVIF'       => $caps['imagick_avif'],
			'GD'                   => $caps['gd'],
			'GD → WebP'            => $caps['gd_webp'],
			'GD → AVIF'            => $caps['gd_avif'],
		);
		echo '<h2>' . esc_html__( 'Server capabilities', 'small-images-compressor-modernizer' ) . '</h2><table class="widefat striped sicm-caps"><tbody>';
		foreach ( $rows as $label => $ok ) {
			echo '<tr><td>' . esc_html( $label ) . '</td><td>' . ( $ok ? $yes : $no ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '<tr><td>' . esc_html__( 'Active engine', 'small-images-compressor-modernizer' ) . '</td><td><code>' . esc_html( SICM_Engine::driver() ? SICM_Engine::driver() : '—' ) . '</code></td></tr>';
		echo '<tr><td>PHP / WordPress</td><td><code>' . esc_html( PHP_VERSION . ' / ' . get_bloginfo( 'version' ) ) . '</code></td></tr>';
		echo '</tbody></table>';
		if ( ! SICM_Engine::supports( 'avif' ) ) {
			echo '<p class="sicm-warn">' . esc_html__( 'AVIF needs PHP 8.1+ GD compiled with AVIF support, or Imagick built with libheif. Most hosts can enable this on request.', 'small-images-compressor-modernizer' ) . '</p>';
		}

		echo '<h2>' . esc_html__( 'Server rewrite rules', 'small-images-compressor-modernizer' ) . '</h2>';
		echo '<p>' . esc_html__( 'Apache / LiteSpeed: written automatically to wp-content/uploads/.htaccess when “Server rewrite” delivery is selected.', 'small-images-compressor-modernizer' ) . '</p>';
		echo '<pre class="sicm-code">' . esc_html( implode( "\n", SICM_Frontend::htaccess_rules() ) ) . '</pre>';
		echo '<p>' . esc_html__( 'Nginx: add this to your server configuration and reload Nginx.', 'small-images-compressor-modernizer' ) . '</p>';
		echo '<pre class="sicm-code">' . esc_html( SICM_Frontend::nginx_rules() ) . '</pre>';
		echo '<p class="description">' . esc_html__( 'If you use a CDN with rewrite mode, make sure it respects the “Vary: Accept” header, or use <picture> delivery instead.', 'small-images-compressor-modernizer' ) . '</p>';
	}

	/* ---------------------------------------------------------- media column */

	public static function add_column( $cols ) {
		$cols['sicm'] = __( 'Modernizer', 'small-images-compressor-modernizer' );
		return $cols;
	}

	public static function render_column( $col, $id ) {
		if ( 'sicm' === $col ) {
			echo self::status_html( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	public static function attachment_field( $fields, $post ) {
		if ( SICM_Optimizer::is_supported( $post->ID ) && current_user_can( 'upload_files' ) ) {
			$fields['sicm'] = array(
				'label' => __( 'Modernizer', 'small-images-compressor-modernizer' ),
				'input' => 'html',
				'html'  => self::status_html( $post->ID ),
			);
		}
		return $fields;
	}

	/**
	 * Status + action buttons for one attachment (escaped HTML).
	 */
	public static function status_html( $id ) {
		if ( ! SICM_Optimizer::is_supported( $id ) ) {
			return '<span class="sicm-muted">—</span>';
		}
		$r    = SICM_Optimizer::get_record( $id );
		$html = '<div class="sicm-status-box" data-id="' . (int) $id . '">';

		if ( ! $r ) {
			$pending = wp_next_scheduled( 'sicm_process_attachment', array( (int) $id ) );
			$html   .= '<span class="sicm-muted">' . ( $pending ? esc_html__( 'Queued…', 'small-images-compressor-modernizer' ) : esc_html__( 'Not optimized', 'small-images-compressor-modernizer' ) ) . '</span>';
			$html   .= '<br>' . self::button( 'optimize', __( 'Optimize now', 'small-images-compressor-modernizer' ), true );
		} elseif ( 'error' === $r['status'] ) {
			$html .= '<span class="sicm-no">' . esc_html( implode( ' ', (array) $r['errors'] ) ) . '</span>';
			$html .= '<br>' . self::button( 'optimize', __( 'Retry', 'small-images-compressor-modernizer' ), true );
		} else {
			$saved = $r['orig'] > 0 ? round( ( $r['orig'] - $r['opt'] ) / $r['orig'] * 100, 1 ) : 0;
			$html .= '<strong>' . esc_html(
				sprintf(
					/* translators: %s: percent */
					__( '−%s%% compressed', 'small-images-compressor-modernizer' ),
					number_format_i18n( max( 0, $saved ), 1 )
				)
			) . '</strong>';
			$html .= '<br><small>' . esc_html( size_format( $r['orig'], 1 ) . ' → ' . size_format( $r['opt'], 1 ) ) . '</small>';
			foreach ( array( 'avif', 'webp' ) as $f ) {
				if ( $r[ 'n' . $f ] ) {
					$pct   = $r['orig'] > 0 ? round( ( 1 - $r[ $f ] / $r['orig'] ) * 100 ) : 0;
					$html .= '<br><small>' . esc_html( sprintf( '%s ✔ %d/%d · −%d%%', strtoupper( $f ), $r[ 'n' . $f ], $r['files'], $pct ) ) . '</small>';
				}
			}
			if ( ! empty( $r['errors'] ) ) {
				$html .= '<br><small class="sicm-warn" title="' . esc_attr( implode( ' | ', (array) $r['errors'] ) ) . '">' . esc_html__( 'Some steps were skipped', 'small-images-compressor-modernizer' ) . '</small>';
			}
			if ( SICM_Optimizer::is_stale( $id, $r ) ) {
				$html .= '<br><small class="sicm-warn">' . esc_html__( 'Image was edited', 'small-images-compressor-modernizer' ) . '</small>';
			}
			$html .= '<br>' . self::button( 'reoptimize', __( 'Re-optimize', 'small-images-compressor-modernizer' ) );
			$html .= ' ' . self::button( 'restore', __( 'Restore', 'small-images-compressor-modernizer' ) );
		}
		return $html . '</div>';
	}

	private static function button( $action, $label, $primary = false ) {
		return sprintf(
			'<button type="button" class="button button-small%s" data-sicm-action="%s">%s</button>',
			$primary ? ' button-primary' : '',
			esc_attr( $action ),
			esc_html( $label )
		);
	}

	/* ------------------------------------------------------------------ AJAX */

	public static function ajax_single() {
		check_ajax_referer( 'sicm', 'nonce' );
		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$action = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'small-images-compressor-modernizer' ) ), 403 );
		}
		if ( 'restore' === $action ) {
			$res = SICM_Optimizer::restore( $id );
		} else {
			wp_unschedule_event( (int) wp_next_scheduled( 'sicm_process_attachment', array( $id ) ), 'sicm_process_attachment', array( $id ) );
			$res = SICM_Optimizer::optimize( $id, array( 'force' => 'reoptimize' === $action ) );
		}
		$html = self::status_html( $id );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error(
				array(
					'message' => $res->get_error_message(),
					'html'    => $html,
				)
			);
		}
		wp_send_json_success( array( 'html' => $html ) );
	}

	public static function ajax_bulk() {
		check_ajax_referer( 'sicm', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'small-images-compressor-modernizer' ) ), 403 );
		}
		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'optimize';
		$skip = isset( $_POST['skip'] ) ? array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['skip'] ) ) ) ) : array();
		$skip = array_filter( $skip );

		$start  = microtime( true );
		$budget = (float) apply_filters( 'sicm_bulk_time_budget', 15 );
		$log    = array();
		$failed = array();

		do {
			$ids = ( 'restore' === $mode )
				? SICM_Optimizer::optimized_ids( 5, $skip )
				: SICM_Optimizer::pending_ids( 3, 'retry' === $mode, $skip );
			if ( ! $ids ) {
				break;
			}
			foreach ( $ids as $id ) {
				$title = get_the_title( $id );
				if ( 'restore' === $mode ) {
					$res = SICM_Optimizer::restore( $id );
				} else {
					$res = SICM_Optimizer::optimize( $id, array( 'force' => true ) );
				}
				if ( is_wp_error( $res ) ) {
					$failed[] = $id;
					$skip[]   = $id;
					$log[]    = array( 'ok' => false, 'text' => sprintf( '#%d %s – %s', $id, $title, $res->get_error_message() ) );
				} elseif ( 'restore' === $mode ) {
					$log[] = array( 'ok' => true, 'text' => sprintf( '#%d %s – %s', $id, $title, __( 'restored', 'small-images-compressor-modernizer' ) ) );
				} else {
					$pct   = $res['orig'] > 0 ? round( ( $res['orig'] - SICM_Optimizer::best_total( $res ) ) / $res['orig'] * 100, 1 ) : 0;
					$log[] = array( 'ok' => true, 'text' => sprintf( '#%d %s – −%s%%', $id, $title, number_format_i18n( $pct, 1 ) ) );
				}
				if ( microtime( true ) - $start > $budget ) {
					break 2;
				}
			}
		} while ( microtime( true ) - $start < $budget );

		$st = SICM_Optimizer::stats();
		if ( 'restore' === $mode ) {
			$remaining = count( SICM_Optimizer::optimized_ids( 1, $skip ) );
		} else {
			$remaining = count( SICM_Optimizer::pending_ids( 1, 'retry' === $mode, $skip ) );
		}

		wp_send_json_success(
			array(
				'log'       => $log,
				'skip'      => implode( ',', array_unique( $skip ) ),
				'remaining' => $remaining,
				'percent'   => $st['total'] ? round( $st['processed'] / $st['total'] * 100 ) : 0,
				'stats'     => self::stats_html( $st ),
			)
		);
	}
}

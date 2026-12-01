<?php
/**
 * Plugin Name:       Small Images Compressor and Modernizer
 * Description:       Free, local image compression plus WebP and AVIF generation and delivery. No API key, no account, no subscription, no external servers: everything runs on your own server with Imagick or GD.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Tested up to:      7.3
 * Requires PHP:      7.4
 * Author:            Marko Idžan
 * Author URI:        https://idzan.hr
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       small-images-compressor-modernizer
 *
 * Copyright (C) 2026 Marko Idžan (https://idzan.hr), with contributions from Claude (Anthropic)
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'SICM_VERSION' ) ) {
	return; // Another copy is already loaded.
}

define( 'SICM_VERSION', '1.0.0' );
define( 'SICM_FILE', __FILE__ );
define( 'SICM_DIR', plugin_dir_path( __FILE__ ) );
define( 'SICM_URL', plugin_dir_url( __FILE__ ) );

require_once SICM_DIR . 'includes/class-sicm-settings.php';
require_once SICM_DIR . 'includes/class-sicm-engine.php';
require_once SICM_DIR . 'includes/class-sicm-optimizer.php';
require_once SICM_DIR . 'includes/class-sicm-frontend.php';

SICM_Optimizer::init();
SICM_Frontend::init();

if ( is_admin() ) {
	require_once SICM_DIR . 'includes/class-sicm-admin.php';
	SICM_Admin::init();
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once SICM_DIR . 'includes/class-sicm-cli.php';
	WP_CLI::add_command( 'sicm', 'SICM_CLI' );
}

register_activation_hook( __FILE__, array( 'SICM_Settings', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SICM_Settings', 'deactivate' ) );

<?php
/**
 * Plugin Name:       NestPilotHq SmartFiles – File Manager
 * Plugin URI:        https://github.com/nestpilothq/smartfiles
 * Description:       NestPilotHq SmartFiles is a powerful, beautiful WordPress file manager. Browse, upload, rename, move, copy, delete, compress, search, and manage all your WordPress files directly from the admin dashboard. Supports role-based access, dark mode, AI assistant, and works on all hosting providers.
 * Version:           2.0.1
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Tested up to:      6.7
 * Author:            NestPilotHq
 * Author URI:        https://nestpilothq.com
 * License:           GPL-2.0+
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       smartfiles-manager
 * Domain Path:       /languages
 * Network:           false
 * Update URI:        https://github.com/nestpilothq/smartfiles
 *
 * @package           SmartFiles
 * @author            NestPilotHq <hello@nestpilothq.com>
 * @copyright         2025 NestPilotHq
 * @license           GPL-2.0+
 *
 * SmartFiles is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or
 * any later version.
 *
 * SmartFiles is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with SmartFiles. If not, see https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SMARTFILES_VERSION', '1.0.0' );
define( 'SMARTFILES_DIR', plugin_dir_path( __FILE__ ) );
define( 'SMARTFILES_URL', plugin_dir_url( __FILE__ ) );
define( 'SMARTFILES_BASENAME', plugin_basename( __FILE__ ) );

// Dist build: vendor/ lives next to the entry file.
// Dev environment: vendor/ lives one level up (project root).
$autoloader = file_exists( SMARTFILES_DIR . 'vendor/autoload.php' )
	? SMARTFILES_DIR . 'vendor/autoload.php'
	: SMARTFILES_DIR . '../vendor/autoload.php';
if ( file_exists( $autoloader ) ) {
	require_once $autoloader;
} else {
	wp_die(
		esc_html__( 'SmartFiles requires Composer autoloader. Please run "composer install" in the plugin root directory.', 'smartfiles-manager' ),
		'SmartFiles – Autoloader Missing',
		array( 'back_link' => true )
	);
}

register_activation_hook( __FILE__, array( 'SmartFiles\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SmartFiles\\Plugin', 'deactivate' ) );
register_uninstall_hook( __FILE__, array( 'SmartFiles\\Plugin', 'uninstall' ) );

add_action(
	'plugins_loaded',
	function () {
		\SmartFiles\Plugin::get_instance();
	}
);

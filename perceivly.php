<?php
/**
 * Plugin Name:       Perceivly Accessibility Monitor
 * Plugin URI:        https://perceivly.com/docs/wordpress
 * Description:       See your Perceivly accessibility score and top issues in WordPress, start checks, and apply AI fix suggestions with one click and undo them. No overlay widget.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Perceivly
 * Author URI:        https://perceivly.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       perceivly
 *
 * @package Perceivly
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERCEIVLY_VERSION', '1.0.0' );
define( 'PERCEIVLY_FILE', __FILE__ );
define( 'PERCEIVLY_DIR', plugin_dir_path( __FILE__ ) );

// The Perceivly service. Override in wp-config.php only for testing against a local copy of Perceivly.
if ( ! defined( 'PERCEIVLY_SERVICE_URL' ) ) {
	define( 'PERCEIVLY_SERVICE_URL', 'https://perceivly.com' );
}

require_once PERCEIVLY_DIR . 'includes/class-perceivly-patch.php';
require_once PERCEIVLY_DIR . 'includes/class-perceivly-html.php';
require_once PERCEIVLY_DIR . 'includes/class-perceivly-store.php';
require_once PERCEIVLY_DIR . 'includes/class-perceivly-api.php';
require_once PERCEIVLY_DIR . 'includes/class-perceivly-fixes.php';
require_once PERCEIVLY_DIR . 'includes/class-perceivly-render.php';

Perceivly_Render::init();

if ( is_admin() ) {
	require_once PERCEIVLY_DIR . 'includes/class-perceivly-admin.php';
	Perceivly_Admin::init();
}

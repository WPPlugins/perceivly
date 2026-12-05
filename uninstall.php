<?php
/**
 * Removes the plugin's data when it is deleted from the Plugins screen.
 *
 * Fixes applied while the page is served stop with the plugin. Alt text that was saved on media
 * library images stays: it is ordinary content, and removing it would make the site less accessible.
 *
 * @package Perceivly
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

foreach ( array( 'perceivly_site_key', 'perceivly_applied', 'perceivly_log', 'perceivly_pending_events' ) as $perceivly_option ) {
	delete_option( $perceivly_option );
}
delete_transient( 'perceivly_status' );

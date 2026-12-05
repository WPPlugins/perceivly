<?php
/**
 * The plugin's saved data: site key, applied fixes, local log, reports waiting to be sent.
 *
 * @package Perceivly
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Options and transients. Everything here is removed by uninstall.php.
 */
final class Perceivly_Store {

	const KEY        = 'perceivly_site_key';
	const APPLIED    = 'perceivly_applied';
	const LOG        = 'perceivly_log';
	const PENDING    = 'perceivly_pending_events';
	const STATUS     = 'perceivly_status';
	const LOG_LIMIT  = 200;
	const KEY_FORMAT = '/^pvwp_[A-Za-z0-9_-]{43}$/';

	/**
	 * The saved site key, or ''.
	 *
	 * @return string
	 */
	public static function key() {
		$key = get_option( self::KEY, '' );
		return is_string( $key ) && preg_match( self::KEY_FORMAT, $key ) ? $key : '';
	}

	/**
	 * Save the site key (not autoloaded: only admin screens need it).
	 *
	 * @param string $key Site key.
	 */
	public static function set_key( $key ) {
		update_option( self::KEY, $key, false );
		delete_transient( self::STATUS );
	}

	/**
	 * Forget the key and the cached status. Applied fixes stay until undone.
	 */
	public static function disconnect() {
		delete_option( self::KEY );
		delete_transient( self::STATUS );
	}

	/**
	 * Fixes applied on this site, keyed by Perceivly fix id. Autoloaded: read on every page view.
	 *
	 * @return array
	 */
	public static function applied() {
		$applied = get_option( self::APPLIED, array() );
		return is_array( $applied ) ? $applied : array();
	}

	/**
	 * Save one applied fix.
	 *
	 * @param string $fix_id Perceivly fix id.
	 * @param array  $entry  What was applied and how to undo it.
	 */
	public static function add_applied( $fix_id, array $entry ) {
		$applied            = self::applied();
		$applied[ $fix_id ] = $entry;
		update_option( self::APPLIED, $applied, true );
	}

	/**
	 * Forget one applied fix.
	 *
	 * @param string $fix_id Perceivly fix id.
	 */
	public static function remove_applied( $fix_id ) {
		$applied = self::applied();
		unset( $applied[ $fix_id ] );
		update_option( self::APPLIED, $applied, true );
	}

	/**
	 * Local log of Apply and Undo clicks, newest first.
	 *
	 * @return array
	 */
	public static function log() {
		$log = get_option( self::LOG, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Add a line to the local log.
	 *
	 * @param array $line { at, action, fix_id, title, page, user, method }.
	 */
	public static function add_log( array $line ) {
		$log = self::log();
		array_unshift( $log, $line );
		update_option( self::LOG, array_slice( $log, 0, self::LOG_LIMIT ), false );
	}

	/**
	 * Apply/Undo reports that couldn't reach Perceivly yet.
	 *
	 * @return array
	 */
	public static function pending() {
		$pending = get_option( self::PENDING, array() );
		return is_array( $pending ) ? $pending : array();
	}

	/**
	 * Replace the list of reports waiting to be sent.
	 *
	 * @param array $pending Reports.
	 */
	public static function set_pending( array $pending ) {
		update_option( self::PENDING, array_slice( array_values( $pending ), -100 ), false );
	}
}

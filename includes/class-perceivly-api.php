<?php
/**
 * Client for the Perceivly WordPress API (/api/wp/v1). Called only after an administrator connected
 * the site with a site key, and only from admin screens.
 *
 * @package Perceivly
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTTP calls to Perceivly.
 */
final class Perceivly_Api {

	/**
	 * Send a request.
	 *
	 * @param string     $method  GET or POST.
	 * @param string     $path    Path under /api/wp/v1, e.g. "/status".
	 * @param array|null $body    JSON body for POST.
	 * @param string     $key     Site key (defaults to the saved one).
	 * @param int        $timeout Seconds.
	 * @return array { ok: bool, status: int, data: array|null, error: string }
	 */
	public static function request( $method, $path, $body = null, $key = '', $timeout = 15 ) {
		$key = '' !== $key ? $key : Perceivly_Store::key();
		if ( '' === $key ) {
			return array(
				'ok'     => false,
				'status' => 0,
				'data'   => null,
				'error'  => 'not_connected',
			);
		}
		$args = array(
			'method'      => $method,
			'timeout'     => $timeout,
			'redirection' => 0,
			'user-agent'  => 'Perceivly-WordPress/' . PERCEIVLY_VERSION,
			'headers'     => array(
				'Authorization' => 'Bearer ' . $key,
				'Accept'        => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		$response = wp_remote_request( self::url( $path ), $args );
		if ( is_wp_error( $response ) ) {
			return array(
				'ok'     => false,
				'status' => 0,
				'data'   => null,
				'error'  => 'unreachable',
			);
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		$data   = is_array( $data ) ? $data : null;
		$error  = '';
		if ( $status < 200 || $status >= 300 ) {
			$error = isset( $data['error']['code'] ) && is_string( $data['error']['code'] ) ? sanitize_key( $data['error']['code'] ) : 'http_' . $status;
		}
		return array(
			'ok'     => '' === $error,
			'status' => $status,
			'data'   => $data,
			'error'  => $error,
		);
	}

	/**
	 * Full API address.
	 *
	 * @param string $path Path under /api/wp/v1.
	 * @return string
	 */
	public static function url( $path ) {
		return untrailingslashit( PERCEIVLY_SERVICE_URL ) . '/api/wp/v1' . $path;
	}

	/**
	 * A link from the API, kept only if it points to the Perceivly service; else the service home.
	 *
	 * @param mixed $url Link from the API.
	 * @return string
	 */
	public static function service_link( $url ) {
		$base = untrailingslashit( PERCEIVLY_SERVICE_URL ) . '/';
		return is_string( $url ) && 0 === strpos( $url, $base ) ? $url : $base;
	}

	/**
	 * Site status, cached for 10 minutes (refresh = true skips the cache).
	 *
	 * @param bool $refresh Fetch again.
	 * @param int  $timeout Seconds.
	 * @return array { ok, status, data, error } where data is the "data" object.
	 */
	public static function status( $refresh = false, $timeout = 15 ) {
		if ( ! $refresh ) {
			$cached = get_transient( Perceivly_Store::STATUS );
			if ( is_array( $cached ) ) {
				return array(
					'ok'     => true,
					'status' => 200,
					'data'   => $cached,
					'error'  => '',
				);
			}
		}
		$result = self::request( 'GET', '/status', null, '', $timeout );
		if ( $result['ok'] && isset( $result['data']['data'] ) && is_array( $result['data']['data'] ) ) {
			$result['data'] = $result['data']['data'];
			set_transient( Perceivly_Store::STATUS, $result['data'], 10 * MINUTE_IN_SECONDS );
		} elseif ( $result['ok'] ) {
			$result = array(
				'ok'     => false,
				'status' => $result['status'],
				'data'   => null,
				'error'  => 'invalid_response',
			);
		}
		return $result;
	}

	/**
	 * Stored AI fixes for the site.
	 *
	 * @return array { ok, status, data: { data: array }, error }
	 */
	public static function fixes() {
		$result = self::request( 'GET', '/fixes' );
		if ( $result['ok'] && ( ! isset( $result['data']['data'] ) || ! is_array( $result['data']['data'] ) ) ) {
			$result['ok']    = false;
			$result['error'] = 'invalid_response';
		}
		return $result;
	}
}

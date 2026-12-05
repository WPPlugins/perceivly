<?php
/**
 * Applies the fixes an administrator approved to front-end pages as they are served.
 * Makes no network calls: it reads only the list saved by Perceivly_Fixes.
 *
 * @package Perceivly
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end output filtering.
 */
final class Perceivly_Render {

	/**
	 * Entries for the current request.
	 *
	 * @var array
	 */
	private static $entries = array();

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'start' ), 1000 );
	}

	/**
	 * Decide whether this page needs changes and, if so, filter its HTML.
	 */
	public static function start() {
		if ( is_admin() || is_feed() || is_embed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}
		self::$entries = self::entries_for( self::current_path(), Perceivly_Store::applied() );
		if ( ! self::$entries ) {
			return;
		}
		if ( function_exists( 'wp_start_template_enhancement_output_buffer' ) ) {
			// WordPress 6.9+: core buffers the whole template output when a filter is attached.
			add_filter( 'wp_template_enhancement_output_buffer', array( __CLASS__, 'filter_html' ) );
		} else {
			// Older WordPress: load the chosen template through a wrapper that opens and closes its own buffer.
			add_filter( 'template_include', array( __CLASS__, 'wrap_template' ), PHP_INT_MAX );
		}
	}

	/**
	 * The template WordPress chose, kept for the wrapper.
	 *
	 * @var string
	 */
	private static $template = '';

	/**
	 * Swap in the wrapper template (WordPress before 6.9 only).
	 *
	 * @param string $template Template WordPress chose.
	 * @return string
	 */
	public static function wrap_template( $template ) {
		if ( ! is_string( $template ) || '' === $template || ! is_file( $template ) ) {
			return $template;
		}
		self::$template = $template;
		return __DIR__ . '/template-wrapper.php';
	}

	/**
	 * The template the wrapper loads.
	 *
	 * @return string
	 */
	public static function original_template() {
		return self::$template;
	}

	/**
	 * Apply the entries to the page HTML.
	 *
	 * @param string $html Page output.
	 * @return string
	 */
	public static function filter_html( $html ) {
		if ( ! is_string( $html ) || '' === $html || ! self::is_html_response() ) {
			return $html;
		}
		return Perceivly_Html::apply( $html, self::$entries );
	}

	/**
	 * Applied entries that belong on a page path: those for that page, plus those applied everywhere.
	 *
	 * @param string $path    Current path without trailing slash ("/" for home).
	 * @param array  $applied All applied entries.
	 * @return array
	 */
	public static function entries_for( $path, array $applied ) {
		$entries = array();
		foreach ( $applied as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['patch'] ) || empty( $entry['signature'] ) ) {
				continue;
			}
			// Re-check what was saved: the option could have been edited by something else.
			$patch = Perceivly_Patch::applicable( $entry['patch'] );
			if ( null === $patch ) {
				continue;
			}
			if ( ! empty( $entry['everywhere'] ) || ( isset( $entry['path'] ) && $entry['path'] === $path ) ) {
				$entry['patch'] = $patch;
				$entries[]      = $entry;
			}
		}
		return $entries;
	}

	/**
	 * The requested path, without query string or trailing slash.
	 *
	 * @return string
	 */
	private static function current_path() {
		// Only compared with saved paths, never printed. esc_url_raw keeps percent-encoded characters.
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		return Perceivly_Fixes::path_of( $uri );
	}

	/**
	 * Whether the response is HTML (no Content-Type header sent yet counts as HTML: WordPress's default).
	 *
	 * @return bool
	 */
	private static function is_html_response() {
		foreach ( headers_list() as $header ) {
			if ( 0 === stripos( $header, 'content-type:' ) ) {
				return false !== stripos( $header, 'text/html' );
			}
		}
		return true;
	}
}

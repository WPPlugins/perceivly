<?php
/**
 * Validation of fix patches received from Perceivly.
 *
 * Mirrors isSafePatch() in Perceivly's src/lib/ai/fix-schema.ts. The server already checks every
 * patch; the plugin checks again because it is the one that changes the site.
 *
 * @package Perceivly
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Patch shape and safety checks. No WordPress functions here, so it can be tested on its own.
 */
final class Perceivly_Patch {

	const ATTRIBUTE_NAME = '/^[a-zA-Z_:][-a-zA-Z0-9_:.]*$/';

	const DANGEROUS_VALUE = '/^\s*(javascript\s*:|vbscript\s*:|data\s*:\s*text\/html)/i';

	/**
	 * Attributes whose value is loaded or followed as a URL.
	 *
	 * @var string[]
	 */
	const URL_ATTRIBUTES = array( 'href', 'src', 'srcset', 'action', 'formaction', 'xlink:href', 'data', 'poster', 'cite', 'background', 'ping' );

	/**
	 * A clean copy of the patch if its shape is valid, else null.
	 *
	 * @param mixed $patch Decoded JSON from the Perceivly API.
	 * @return array|null
	 */
	public static function normalize( $patch ) {
		if ( ! is_array( $patch ) || ! isset( $patch['type'] ) || ! is_string( $patch['type'] ) ) {
			return null;
		}
		$selector = isset( $patch['selector'] ) && is_string( $patch['selector'] ) ? $patch['selector'] : '';
		switch ( $patch['type'] ) {
			case 'set-attribute':
				if ( ! isset( $patch['attribute'], $patch['value'] ) || ! is_string( $patch['attribute'] ) || ! is_string( $patch['value'] ) ) {
					return null;
				}
				if ( strlen( $patch['attribute'] ) > 100 || strlen( $patch['value'] ) > 2000 ) {
					return null;
				}
				return array(
					'type'      => 'set-attribute',
					'selector'  => $selector,
					'attribute' => $patch['attribute'],
					'value'     => $patch['value'],
				);
			case 'remove-attribute':
				if ( ! isset( $patch['attribute'] ) || ! is_string( $patch['attribute'] ) || strlen( $patch['attribute'] ) > 100 ) {
					return null;
				}
				return array(
					'type'      => 'remove-attribute',
					'selector'  => $selector,
					'attribute' => $patch['attribute'],
				);
			case 'replace-element':
				if ( ! isset( $patch['html'] ) || ! is_string( $patch['html'] ) || strlen( $patch['html'] ) > 8000 ) {
					return null;
				}
				return array(
					'type'     => 'replace-element',
					'selector' => $selector,
					'html'     => $patch['html'],
				);
			case 'none':
				return array( 'type' => 'none' );
		}
		return null;
	}

	/**
	 * True when applying the patch can't add script: no on* handlers, srcdoc, script-like tags or javascript: URLs.
	 *
	 * @param array $patch A normalized patch.
	 * @return bool
	 */
	public static function is_safe( array $patch ) {
		switch ( $patch['type'] ) {
			case 'none':
				return true;
			case 'set-attribute':
			case 'remove-attribute':
				$name = strtolower( $patch['attribute'] );
				if ( ! preg_match( self::ATTRIBUTE_NAME, $patch['attribute'] ) || 0 === strpos( $name, 'on' ) || 'srcdoc' === $name ) {
					return false;
				}
				if ( 'remove-attribute' === $patch['type'] || ! in_array( $name, self::URL_ATTRIBUTES, true ) ) {
					return true;
				}
				return ! preg_match( self::DANGEROUS_VALUE, preg_replace( '/[\x00-\x1f]/', '', $patch['value'] ) );
			case 'replace-element':
				$html = $patch['html'];
				if ( preg_match( '/<\s*(script|iframe|object|embed|style|link|meta|base)\b/i', $html ) ) {
					return false;
				}
				if ( preg_match( '/\son[a-z]+\s*=/i', $html ) || preg_match( '/\ssrcdoc\s*=/i', $html ) ) {
					return false;
				}
				return ! preg_match( '/(href|src|action|formaction|xlink:href)\s*=\s*["\']?\s*(javascript\s*:|vbscript\s*:|data\s*:\s*text\/html)/i', $html );
		}
		return false;
	}

	/**
	 * A patch the plugin can apply: valid, safe and not "none".
	 *
	 * @param mixed $patch Decoded JSON.
	 * @return array|null
	 */
	public static function applicable( $patch ) {
		$clean = self::normalize( $patch );
		if ( null === $clean || 'none' === $clean['type'] || ! self::is_safe( $clean ) ) {
			return null;
		}
		return $clean;
	}
}

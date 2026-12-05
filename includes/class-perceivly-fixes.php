<?php
/**
 * Applying and undoing AI fixes. Runs only when an administrator clicks Apply or Undo.
 *
 * Alt text for an image from the media library is saved on the attachment (when it has none yet);
 * every other change, and alt text on images written straight into content, is applied to the page's
 * HTML when it is served (Perceivly_Render), from the list saved here. Undo reverses both.
 *
 * @package Perceivly
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Apply / Undo.
 */
final class Perceivly_Fixes {

	/**
	 * Apply a fix fetched fresh from Perceivly.
	 *
	 * @param string $fix_id Perceivly fix id.
	 * @param bool   $everywhere Apply on every page where the element appears, not only the scanned page.
	 * @return string Result code for the admin notice.
	 */
	public static function apply( $fix_id, $everywhere ) {
		$applied = Perceivly_Store::applied();
		if ( isset( $applied[ $fix_id ] ) ) {
			return 'already_applied';
		}
		$result = Perceivly_Api::fixes();
		if ( ! $result['ok'] ) {
			return 'api_' . $result['error'];
		}
		$fix = null;
		foreach ( $result['data']['data'] as $item ) {
			if ( is_array( $item ) && isset( $item['id'] ) && $item['id'] === $fix_id ) {
				$fix = $item;
				break;
			}
		}
		if ( null === $fix ) {
			return 'fix_not_found';
		}
		$patch     = Perceivly_Patch::applicable( isset( $fix['patch'] ) ? $fix['patch'] : null );
		$signature = Perceivly_Html::signature( isset( $fix['elementHtml'] ) ? $fix['elementHtml'] : '' );
		if ( null === $patch || null === $signature || ! Perceivly_Html::identifiable( $signature ) ) {
			return 'not_applicable';
		}
		if ( 'replace-element' === $patch['type'] ) {
			// Belt and braces on top of the safety check: only HTML that WordPress allows in posts.
			$patch['html'] = wp_kses_post( $patch['html'] );
		}

		$page_url = isset( $fix['pageUrl'] ) && is_string( $fix['pageUrl'] ) ? esc_url_raw( $fix['pageUrl'] ) : '';
		$entry    = array(
			'fix_id'        => $fix_id,
			'title'         => isset( $fix['title'] ) && is_string( $fix['title'] ) ? sanitize_text_field( $fix['title'] ) : '',
			'page_url'      => $page_url,
			'path'          => self::path_of( $page_url ),
			'everywhere'    => (bool) $everywhere,
			'patch'         => $patch,
			'signature'     => $signature,
			'attachment_id' => 0,
			'alt_set'       => null,
			'method'        => 'render',
			'applied_at'    => time(),
			'user_id'       => get_current_user_id(),
		);

		$attachment_id = self::media_alt_target( $patch, $signature );
		if ( $attachment_id ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $patch['value'] ) );
			$entry['attachment_id'] = $attachment_id;
			$entry['alt_set']       = sanitize_text_field( $patch['value'] );
			$entry['method']        = 'media-alt';
		}

		Perceivly_Store::add_applied( $fix_id, $entry );
		self::log( 'applied', $entry );
		return self::report( $fix_id, 'applied', $entry['method'] ) ? 'applied' : 'applied_unreported';
	}

	/**
	 * Undo a fix applied from this site.
	 *
	 * @param string $fix_id Perceivly fix id.
	 * @return string Result code for the admin notice.
	 */
	public static function undo( $fix_id ) {
		$applied = Perceivly_Store::applied();
		if ( ! isset( $applied[ $fix_id ] ) ) {
			return 'not_applied';
		}
		$entry = $applied[ $fix_id ];
		if ( ! empty( $entry['attachment_id'] ) && is_string( $entry['alt_set'] ) ) {
			$current = get_post_meta( (int) $entry['attachment_id'], '_wp_attachment_image_alt', true );
			// Leave alt text alone if someone changed it after we set it.
			if ( $current === $entry['alt_set'] ) {
				delete_post_meta( (int) $entry['attachment_id'], '_wp_attachment_image_alt' );
			}
		}
		Perceivly_Store::remove_applied( $fix_id );
		self::log( 'undone', $entry );
		$method = isset( $entry['method'] ) && 'media-alt' === $entry['method'] ? 'media-alt' : 'render';
		return self::report( $fix_id, 'undone', $method ) ? 'undone' : 'undone_unreported';
	}

	/**
	 * Send reports that failed earlier (a few per call).
	 */
	public static function flush_pending() {
		$pending = Perceivly_Store::pending();
		if ( ! $pending || '' === Perceivly_Store::key() ) {
			return;
		}
		$left = array();
		foreach ( $pending as $i => $event ) {
			if ( $i >= 10 ) {
				$left[] = $event;
				continue;
			}
			$result = Perceivly_Api::request( 'POST', '/fixes/' . rawurlencode( $event['fix_id'] ) . '/events', $event['body'], '', 8 );
			// Keep it for later only if Perceivly couldn't be reached or failed on its side.
			if ( ! $result['ok'] && ( 0 === $result['status'] || $result['status'] >= 500 || 429 === $result['status'] ) ) {
				$left[] = $event;
			}
		}
		Perceivly_Store::set_pending( $left );
	}

	/**
	 * Attachment to save the alt text on, or 0: only alt fixes on media-library images that have no alt text yet.
	 *
	 * @param array $patch     Normalized patch.
	 * @param array $signature Element signature.
	 * @return int
	 */
	private static function media_alt_target( array $patch, array $signature ) {
		if ( 'set-attribute' !== $patch['type'] || 'alt' !== strtolower( $patch['attribute'] ) || 'IMG' !== $signature['tag'] ) {
			return 0;
		}
		$id = Perceivly_Html::attachment_class_id( $signature );
		if ( ! $id && isset( $signature['attrs']['src'] ) && is_string( $signature['attrs']['src'] ) ) {
			$src = $signature['attrs']['src'];
			$id  = attachment_url_to_postid( $src );
			if ( ! $id ) {
				// Resized copies (photo-300x200.jpg) and big-image copies (photo-scaled.jpg).
				$id = attachment_url_to_postid( preg_replace( '/-(?:\d+x\d+|scaled)(\.[a-zA-Z0-9]+)(\?.*)?$/', '$1', $src ) );
			}
		}
		if ( ! $id || 'attachment' !== get_post_type( $id ) || ! wp_attachment_is_image( $id ) ) {
			return 0;
		}
		$current = get_post_meta( $id, '_wp_attachment_image_alt', true );
		return '' === trim( (string) $current ) ? (int) $id : 0;
	}

	/**
	 * Tell Perceivly (for the evidence log); queue it if Perceivly can't be reached.
	 *
	 * @param string $fix_id Fix id.
	 * @param string $action applied|undone.
	 * @param string $method media-alt|render.
	 * @return bool Whether Perceivly recorded it now.
	 */
	private static function report( $fix_id, $action, $method ) {
		$user = wp_get_current_user();
		$body = array(
			'action' => $action,
			'method' => $method,
			'actor'  => $user && $user->exists() ? mb_substr( $user->display_name, 0, 100 ) : '',
		);
		$result = Perceivly_Api::request( 'POST', '/fixes/' . rawurlencode( $fix_id ) . '/events', $body, '', 10 );
		if ( $result['ok'] ) {
			return true;
		}
		if ( 0 === $result['status'] || $result['status'] >= 500 || 429 === $result['status'] ) {
			$pending   = Perceivly_Store::pending();
			$pending[] = array(
				'fix_id' => $fix_id,
				'body'   => $body,
			);
			Perceivly_Store::set_pending( $pending );
		}
		return false;
	}

	/**
	 * Add to the local log.
	 *
	 * @param string $action applied|undone.
	 * @param array  $entry  Applied entry.
	 */
	private static function log( $action, array $entry ) {
		$user = wp_get_current_user();
		Perceivly_Store::add_log(
			array(
				'at'     => time(),
				'action' => $action,
				'fix_id' => $entry['fix_id'],
				'title'  => $entry['title'],
				'page'   => $entry['page_url'],
				'method' => $entry['method'],
				'user'   => $user && $user->exists() ? $user->display_name : '',
			)
		);
	}

	/**
	 * The decoded path of a page address, without a trailing slash ("/" for the home page).
	 *
	 * @param string $url Address or path.
	 * @return string
	 */
	public static function path_of( $url ) {
		$path = wp_parse_url( (string) $url, PHP_URL_PATH );
		$path = is_string( $path ) ? untrailingslashit( rawurldecode( $path ) ) : '';
		return '' === $path ? '/' : $path;
	}
}

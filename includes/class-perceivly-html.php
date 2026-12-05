<?php
/**
 * Applies approved patches to a page's HTML while it is served, with the WordPress HTML API.
 *
 * An element is found by its "signature": the tag name and attributes of the failing element as
 * Perceivly's scanner saw it. Only elements that still look exactly like that are changed, so an
 * element someone edited since the scan is left alone.
 *
 * @package Perceivly
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTML matching and patching. Needs only WP_HTML_Tag_Processor (WordPress 6.2+).
 */
final class Perceivly_Html {

	/**
	 * Attributes ignored when matching: they change at run time (scripts, lazy loading) or hold styling only.
	 *
	 * @var string[]
	 */
	const VOLATILE = array( 'class', 'style', 'loading', 'decoding', 'fetchpriority', 'srcset', 'sizes', 'tabindex', 'aria-expanded', 'aria-hidden', 'aria-pressed', 'aria-selected', 'aria-current' );

	const VOID = array( 'AREA', 'BASE', 'BR', 'COL', 'EMBED', 'HR', 'IMG', 'INPUT', 'LINK', 'META', 'SOURCE', 'TRACK', 'WBR' );

	/**
	 * Elements whose end tag may be left out: we can't find their end safely, so they can't be replaced.
	 */
	const OPTIONAL_END = array( 'P', 'LI', 'DT', 'DD', 'OPTION', 'OPTGROUP', 'TR', 'TD', 'TH', 'THEAD', 'TBODY', 'TFOOT', 'RB', 'RT', 'RTC', 'RP', 'COLGROUP', 'CAPTION', 'HTML', 'HEAD', 'BODY' );

	/**
	 * The signature of the first element in an HTML snippet, or null.
	 *
	 * @param string $element_html Outer HTML of the failing element, from the scan.
	 * @return array|null { tag: string, attrs: array<string, string|true> }
	 */
	public static function signature( $element_html ) {
		if ( ! is_string( $element_html ) || '' === $element_html ) {
			return null;
		}
		$p = new WP_HTML_Tag_Processor( $element_html );
		if ( ! $p->next_tag() ) {
			return null;
		}
		$attrs = array();
		$names = $p->get_attribute_names_with_prefix( '' );
		foreach ( (array) $names as $name ) {
			$attrs[ strtolower( $name ) ] = $p->get_attribute( $name );
		}
		return array(
			'tag'   => strtoupper( $p->get_tag() ),
			'attrs' => $attrs,
		);
	}

	/**
	 * Whether a signature has enough to find its element: at least one attribute that isn't volatile.
	 *
	 * @param array $signature From signature().
	 * @return bool
	 */
	public static function identifiable( array $signature ) {
		foreach ( array_keys( $signature['attrs'] ) as $name ) {
			if ( ! self::is_volatile( $name ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Attachment id from a wp-image-123 class, or 0.
	 *
	 * @param array $signature From signature().
	 * @return int
	 */
	public static function attachment_class_id( array $signature ) {
		$class = isset( $signature['attrs']['class'] ) && is_string( $signature['attrs']['class'] ) ? $signature['attrs']['class'] : '';
		return preg_match( '/(?:^|\s)wp-image-(\d+)(?:\s|$)/', $class, $m ) ? (int) $m[1] : 0;
	}

	/**
	 * Applies entries to an HTML document and returns the new HTML.
	 *
	 * @param string $html    The page.
	 * @param array  $entries Applied entries: { patch: array, signature: array }.
	 * @return string
	 */
	public static function apply( $html, array $entries ) {
		if ( ! is_string( $html ) || false === strpos( $html, '<' ) || ! $entries ) {
			return $html;
		}
		$replace = array();
		$attrs   = array();
		foreach ( $entries as $entry ) {
			if ( empty( $entry['patch']['type'] ) || empty( $entry['signature']['tag'] ) ) {
				continue;
			}
			if ( 'replace-element' === $entry['patch']['type'] ) {
				$replace[] = $entry;
			} else {
				$attrs[] = $entry;
			}
		}
		if ( $replace ) {
			$html = self::replace_elements( $html, $replace );
		}
		if ( $attrs ) {
			$html = self::change_attributes( $html, $attrs );
		}
		return $html;
	}

	/**
	 * Set and remove attributes on matching elements.
	 *
	 * @param string $html    The page.
	 * @param array  $entries Attribute entries.
	 * @return string
	 */
	private static function change_attributes( $html, array $entries ) {
		$p       = new WP_HTML_Tag_Processor( $html );
		$changed = false;
		while ( $p->next_tag() ) {
			foreach ( $entries as $entry ) {
				$patch = $entry['patch'];
				$name  = strtolower( $patch['attribute'] );
				if ( ! self::matches( $p, $entry['signature'], $name ) ) {
					continue;
				}
				if ( 'set-attribute' === $patch['type'] ) {
					$changed = $p->set_attribute( $name, $patch['value'] ) || $changed;
				} elseif ( 'remove-attribute' === $patch['type'] ) {
					$changed = $p->remove_attribute( $name ) || $changed;
				}
			}
		}
		return $changed ? $p->get_updated_html() : $html;
	}

	/**
	 * Replace whole matching elements (void elements, or ones with a matching end tag).
	 *
	 * @param string $html    The page.
	 * @param array  $entries Replace entries.
	 * @return string
	 */
	private static function replace_elements( $html, array $entries ) {
		$ranges = array();
		foreach ( $entries as $entry ) {
			$tag = $entry['signature']['tag'];
			if ( in_array( $tag, self::OPTIONAL_END, true ) ) {
				continue;
			}
			$p = new WP_HTML_Tag_Processor( $html );
			while ( $p->next_tag( array( 'tag_name' => $tag ) ) ) {
				if ( ! self::matches( $p, $entry['signature'], '' ) ) {
					continue;
				}
				$range = self::element_range( $p, $tag );
				if ( $range ) {
					$ranges[] = array( $range[0], $range[1], $entry['patch']['html'] );
				}
			}
		}
		if ( ! $ranges ) {
			return $html;
		}
		// Splice from the end so earlier offsets stay valid; skip overlapping ranges.
		usort(
			$ranges,
			static function ( $a, $b ) {
				return $b[0] - $a[0];
			}
		);
		$floor = PHP_INT_MAX;
		foreach ( $ranges as $range ) {
			if ( $range[1] > $floor ) {
				continue;
			}
			$html  = substr( $html, 0, $range[0] ) . $range[2] . substr( $html, $range[1] );
			$floor = $range[0];
		}
		return $html;
	}

	/**
	 * Byte range [start, end) of the element whose start tag the processor is on, or null.
	 *
	 * @param WP_HTML_Tag_Processor $p   Processor on a start tag.
	 * @param string                $tag Upper-case tag name.
	 * @return array|null
	 */
	private static function element_range( WP_HTML_Tag_Processor $p, $tag ) {
		if ( ! $p->set_bookmark( 'perceivly_start' ) ) {
			return null;
		}
		$start = self::bookmark_range( $p, 'perceivly_start' );
		if ( null === $start ) {
			$p->release_bookmark( 'perceivly_start' );
			return null;
		}
		if ( in_array( $tag, self::VOID, true ) ) {
			$p->release_bookmark( 'perceivly_start' );
			return $start;
		}
		$depth = 1;
		$end   = null;
		while ( $p->next_tag(
			array(
				'tag_name'    => $tag,
				'tag_closers' => 'visit',
			)
		) ) {
			$depth += $p->is_tag_closer() ? -1 : 1;
			if ( 0 === $depth ) {
				if ( $p->set_bookmark( 'perceivly_end' ) ) {
					$end = self::bookmark_range( $p, 'perceivly_end' );
					$p->release_bookmark( 'perceivly_end' );
				}
				break;
			}
		}
		// Continue the outer search right after this element's start tag.
		$p->seek( 'perceivly_start' );
		$p->release_bookmark( 'perceivly_start' );
		return $end ? array( $start[0], $end[1] ) : null;
	}

	/**
	 * Byte range [start, end) of a bookmarked tag. WordPress keeps bookmarks private and their
	 * shape changed (6.2: start/end, 6.5+: start/length), so read them through reflection.
	 *
	 * @param WP_HTML_Tag_Processor $p    Processor.
	 * @param string                $name Bookmark name.
	 * @return array|null
	 */
	private static function bookmark_range( WP_HTML_Tag_Processor $p, $name ) {
		static $property = null;
		try {
			if ( null === $property ) {
				$property = new ReflectionProperty( 'WP_HTML_Tag_Processor', 'bookmarks' );
				$property->setAccessible( true );
			}
			$marks = $property->getValue( $p );
		} catch ( ReflectionException $e ) {
			return null;
		}
		if ( ! isset( $marks[ $name ] ) ) {
			return null;
		}
		$span  = $marks[ $name ];
		$start = (int) $span->start;
		$end   = isset( $span->length ) ? $start + (int) $span->length : (int) $span->end;
		// Older versions point at the closing ">" itself rather than past it.
		$html = self::html_of( $p );
		if ( null !== $html && $end < strlen( $html ) && $end > 0 && '>' !== $html[ $end - 1 ] && '>' === $html[ $end ] ) {
			++$end;
		}
		return array( $start, $end );
	}

	/**
	 * The processor's input document.
	 *
	 * @param WP_HTML_Tag_Processor $p Processor.
	 * @return string|null
	 */
	private static function html_of( WP_HTML_Tag_Processor $p ) {
		static $property = null;
		try {
			if ( null === $property ) {
				$property = new ReflectionProperty( 'WP_HTML_Tag_Processor', 'html' );
				$property->setAccessible( true );
			}
			$html = $property->getValue( $p );
			return is_string( $html ) ? $html : null;
		} catch ( ReflectionException $e ) {
			return null;
		}
	}

	/**
	 * Does the tag the processor is on match the signature? The attribute being patched must still
	 * hold the value the scan saw (someone may have fixed it by hand since).
	 *
	 * @param WP_HTML_Tag_Processor $p         Processor on a start tag.
	 * @param array                 $signature From signature().
	 * @param string                $patched   Lower-case name of the attribute the patch changes, or ''.
	 * @return bool
	 */
	public static function matches( WP_HTML_Tag_Processor $p, array $signature, $patched ) {
		if ( $p->is_tag_closer() || strtoupper( (string) $p->get_tag() ) !== $signature['tag'] ) {
			return false;
		}
		foreach ( $signature['attrs'] as $name => $value ) {
			if ( $name === $patched || self::is_volatile( $name ) ) {
				continue;
			}
			if ( $p->get_attribute( $name ) !== $value ) {
				return false;
			}
		}
		if ( isset( $signature['attrs']['class'] ) && is_string( $signature['attrs']['class'] ) ) {
			$have = preg_split( '/\s+/', (string) $p->get_attribute( 'class' ), -1, PREG_SPLIT_NO_EMPTY );
			foreach ( preg_split( '/\s+/', $signature['attrs']['class'], -1, PREG_SPLIT_NO_EMPTY ) as $class ) {
				if ( ! in_array( $class, $have, true ) && ! in_array( $class, array( 'lazyload', 'lazyloaded', 'lazyloading' ), true ) ) {
					return false;
				}
			}
		}
		if ( '' !== $patched ) {
			$original = array_key_exists( $patched, $signature['attrs'] ) ? $signature['attrs'][ $patched ] : null;
			if ( $p->get_attribute( $patched ) !== $original ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Attributes ignored when matching.
	 *
	 * @param string $name Lower-case attribute name.
	 * @return bool
	 */
	private static function is_volatile( $name ) {
		return in_array( $name, self::VOLATILE, true ) || 0 === strpos( $name, 'data-' );
	}
}

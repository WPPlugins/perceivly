<?php
/**
 * Wrapper template for WordPress before 6.9 (Perceivly_Render::wrap_template): loads the template
 * WordPress chose inside an output buffer that is opened and closed here, then prints the page with
 * the approved fixes applied.
 *
 * @package Perceivly
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

ob_start();
load_template( Perceivly_Render::original_template(), false );
// The page HTML the theme produced (already escaped by the theme), with the approved fixes applied by Perceivly_Html.
echo Perceivly_Render::filter_html( (string) ob_get_clean() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

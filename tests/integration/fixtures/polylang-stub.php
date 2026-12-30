<?php
/**
 * Minimal Polylang function stubs for integration testing.
 *
 * @package Slug_Free_Permalinks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the stubbed language slugs.
 *
 * @param array $args Query arguments (unused).
 * @return array Language slugs.
 */
function pll_languages_list( array $args = array() ): array { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Polylang compatibility stub.
	unset( $args );
	return array( 'ja', 'en' );
}

/**
 * Returns the stubbed home URL for a language slug.
 *
 * @param string $lang Language slug.
 * @return string Language home URL.
 */
function pll_home_url( string $lang = '' ): string { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Polylang compatibility stub.
	return home_url( 'en' === $lang ? '/en/' : '/' );
}

/**
 * Returns the stubbed language for a post ID.
 *
 * @param int    $post_id Post ID.
 * @param string $field   Return field (unused).
 * @return string Language slug.
 */
function pll_get_post_language( int $post_id, string $field = 'slug' ): string { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Polylang compatibility stub.
	unset( $field );
	return 10002 === $post_id ? 'en' : 'ja';
}

/**
 * Returns the stubbed language for a term ID.
 *
 * @param int    $term_id Term ID.
 * @param string $field   Return field (unused).
 * @return string Language slug.
 */
function pll_get_term_language( int $term_id, string $field = 'slug' ): string { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Polylang compatibility stub.
	unset( $field );
	return (int) get_option( 'sfp_test_term_id' ) === $term_id ? 'en' : 'ja';
}

/**
 * Returns the stubbed current language based on request URI prefix.
 *
 * @param string $field Return field (unused).
 * @return string Language slug.
 */
function pll_current_language( string $field = 'slug' ): string { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Polylang compatibility stub.
	unset( $field );
	$request_uri = isset( $_SERVER['REQUEST_URI'] )
		? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) )
		: '';
	return str_starts_with( $request_uri, '/en/' ) ? 'en' : 'ja';
}

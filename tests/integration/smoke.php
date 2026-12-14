<?php
/**
 * Exercises routing and settings behavior in an isolated WordPress installation.
 *
 * @package Slug_Free_Permalinks
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Run this file with WordPress loaded by the integration runner.\n" );
	exit( 1 );
}

/**
 * Fails the smoke test when two values are not identical.
 *
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @param string $message  Failure message.
 */
function ptid_smoke_assert_same( $expected, $actual, string $message ): void {
	// Associative option maps have no ordering contract; lists remain order-sensitive.
	if ( is_array( $expected ) && is_array( $actual ) && ! array_is_list( $expected ) && ! array_is_list( $actual ) ) {
		ksort( $expected );
		ksort( $actual );
	}
	if ( $expected === $actual ) {
		return;
	}

	fwrite(
		STDERR,
		$message . "\nExpected: " . var_export( $expected, true ) . "\nActual: " . var_export( $actual, true ) . "\n"
	);
	exit( 1 );
}

$settings_option = 'ptid_permalink_settings';

if ( ! function_exists( 'pll_languages_list' ) ) {
	/**
	 * Provides a minimal Polylang language list for rewrite smoke tests.
	 *
	 * @param array $args Polylang language query arguments.
	 * @return array Language slugs.
	 */
	function pll_languages_list( $args = array() ): array {
		unset( $args );

		return array( 'ja', 'en' );
	}
}

if ( ! function_exists( 'pll_home_url' ) ) {
	/**
	 * Provides language home URLs for rewrite smoke tests.
	 *
	 * @param string $language Language slug.
	 * @return string Language home URL.
	 */
	function pll_home_url( $language = '' ): string {
		$home_url = untrailingslashit( (string) get_option( 'home' ) );

		return 'en' === $language ? $home_url . '/en/' : $home_url . '/';
	}
}

register_post_type(
	'smoke_book',
	array(
		'public'       => true,
		'show_ui'      => true,
		'supports'     => array( 'title' ),
		'has_archive'  => true,
		'rewrite'      => array( 'slug' => 'books/archive' ),
		'show_in_rest' => true,
	)
);
register_taxonomy(
	'smoke_genre',
	array( 'smoke_book' ),
	array(
		'public'       => true,
		'show_ui'      => true,
		'rewrite'      => array( 'slug' => 'genres/archive' ),
		'show_in_rest' => true,
	)
);
register_taxonomy(
	'smoke_post_route',
	array( 'post' ),
	array(
		'public'       => true,
		'show_ui'      => true,
		'rewrite'      => array( 'slug' => 'post' ),
		'show_in_rest' => true,
	)
);

$settings = array(
	'structure'     => 'slash',
	'post_types'    => array( 'post', 'smoke_book' ),
	'taxonomies'    => array( 'category', 'smoke_genre' ),
	'custom_fields' => array(),
);

update_option( $settings_option, $settings );

$smoke_plugin = new PTID_Permalink_Plugin();

ptid_smoke_assert_same(
	array_merge(
		$settings,
		array(
			'post_structures' => array( 'smoke_book' => '/books/archive/%post_id%' ),
			'term_structures' => array(
				'category'    => '/category/%term_id%',
				'smoke_genre' => '/genres/archive/%term_id%',
			),
		)
	),
	$smoke_plugin->sanitize_settings(
		array(
			'structure'  => 'slash',
			'post_types' => array( 'post' ),
			'taxonomies' => array( 'smoke_post_route' ),
		)
	),
	'Conflicting rewrite slugs must keep the previous settings.'
);

$settings['post_types'][] = 'smoke_late_book';
update_option( $settings_option, $settings );
register_post_type(
	'smoke_late_book',
	array(
		'public'       => true,
		'show_ui'      => true,
		'supports'     => array( 'title' ),
		'rewrite'      => array( 'slug' => 'late-books' ),
		'show_in_rest' => true,
	)
);

ptid_smoke_assert_same(
	true,
	isset( $GLOBALS['wp_rewrite']->extra_rules_top['^late\-books/([0-9]+)/?$'] ),
	'Rewrite rules must use the registered slug when a post type is registered after the plugin.'
);
// The synthetic registration occurs after WordPress has booted. Use the normal deferred flush hook.
do_action( 'wp_loaded' );
$persisted_rewrite_rules = get_option( 'rewrite_rules', array() );
ptid_smoke_assert_same(
	true,
	isset( $persisted_rewrite_rules['^late\-books/([0-9]+)/?$'] ),
	'Late-registered post type rewrite rules must be persisted after the deferred flush.'
);

$created_post_id = wp_insert_post(
	array(
		'post_title'   => 'Integration smoke test post',
		'post_content' => 'Integration smoke test content.',
		'post_status'  => 'publish',
	),
	true
);

if ( is_wp_error( $created_post_id ) ) {
	fwrite( STDERR, 'Could not create the smoke-test post: ' . $created_post_id->get_error_message() . "\n" );
	exit( 1 );
}

$created_post = get_post( $created_post_id );
$post_url     = $smoke_plugin->filter_permalink( home_url( '/?p=' . $created_post_id ), $created_post );

ptid_smoke_assert_same(
	home_url( '/post/' . $created_post_id . '/' ),
	$post_url,
	'Published posts must use the configured ID-based permalink.'
);

$term_result = wp_insert_term( 'Integration smoke test category ' . wp_generate_uuid4(), 'category' );
if ( is_wp_error( $term_result ) ) {
	fwrite( STDERR, 'Could not create the smoke-test category: ' . $term_result->get_error_message() . "\n" );
	exit( 1 );
}

$term_id      = (int) $term_result['term_id'];
$created_term = get_term( $term_id, 'category' );
$term_url     = $smoke_plugin->filter_term_link( home_url( '/category/' . $created_term->slug . '/' ), $created_term, 'category' );

ptid_smoke_assert_same(
	home_url( '/category/' . $term_id . '/' ),
	$term_url,
	'Selected taxonomies must use the configured ID-based permalink.'
);

$prefixed_post_url = $smoke_plugin->filter_permalink( home_url( '/en/integration-smoke-test-post/' ), $created_post );
ptid_smoke_assert_same(
	home_url( '/post/' . $created_post_id . '/' ),
	$prefixed_post_url,
	'Arbitrary prefixes from existing post URLs must not be preserved.'
);

$prefixed_term_url = $smoke_plugin->filter_term_link( home_url( '/en/integration-smoke-test-category/' ), $created_term, 'category' );
ptid_smoke_assert_same(
	home_url( '/category/' . $term_id . '/' ),
	$prefixed_term_url,
	'Arbitrary prefixes from existing term URLs must not be preserved.'
);

$append_query_args = new ReflectionMethod( PTID_Permalink_Plugin::class, 'append_current_query_args' );
$append_query_args->setAccessible( true );
$should_redirect_to_target = new ReflectionMethod( PTID_Permalink_Plugin::class, 'should_redirect_to_target' );
$should_redirect_to_target->setAccessible( true );

ptid_smoke_assert_same(
	home_url( '/post/' . $created_post_id . '/' ),
	$append_query_args->invoke(
		$smoke_plugin,
		home_url( '/post/' . $created_post_id . '/' ),
		home_url( '/?p=' . $created_post_id )
	),
	'WordPress routing query vars must not be copied to canonical URLs.'
);

ptid_smoke_assert_same(
	home_url( '/post/' . $created_post_id . '/?utm_source=legacy' ),
	$append_query_args->invoke(
		$smoke_plugin,
		home_url( '/post/' . $created_post_id . '/' ),
		home_url( '/?p=' . $created_post_id . '&utm_source=legacy' )
	),
	'Non-routing query vars must be preserved during canonical redirects.'
);

$canonical_tracking_url = $append_query_args->invoke(
	$smoke_plugin,
	home_url( '/post/' . $created_post_id . '/' ),
	home_url( '/post/' . $created_post_id . '/?utm_source=legacy' )
);
ptid_smoke_assert_same(
	false,
	$should_redirect_to_target->invoke( $smoke_plugin, $canonical_tracking_url, $canonical_tracking_url ),
	'Canonical URLs with preserved query vars must not redirect to themselves.'
);

$custom_post_id = wp_insert_post(
	array(
		'post_title'  => 'Integration smoke test book',
		'post_status' => 'publish',
		'post_type'   => 'smoke_book',
	),
	true
);
if ( is_wp_error( $custom_post_id ) ) {
	fwrite( STDERR, 'Could not create the smoke-test book: ' . $custom_post_id->get_error_message() . "\n" );
	exit( 1 );
}

$custom_post     = get_post( $custom_post_id );
$custom_post_url = $smoke_plugin->filter_permalink( home_url( '/books/archive/integration-smoke-test-book/' ), $custom_post );
ptid_smoke_assert_same(
	home_url( '/books/archive/' . $custom_post_id . '/' ),
	$custom_post_url,
	'Custom post type rewrite slugs must be used for ID-based permalinks.'
);

$custom_term_result = wp_insert_term( 'Integration smoke test genre ' . wp_generate_uuid4(), 'smoke_genre' );
if ( is_wp_error( $custom_term_result ) ) {
	fwrite( STDERR, 'Could not create the smoke-test genre: ' . $custom_term_result->get_error_message() . "\n" );
	exit( 1 );
}

$custom_term_id  = (int) $custom_term_result['term_id'];
$custom_term     = get_term( $custom_term_id, 'smoke_genre' );
$custom_term_url = $smoke_plugin->filter_term_link( home_url( '/genres/archive/integration-smoke-test-genre/' ), $custom_term, 'smoke_genre' );
ptid_smoke_assert_same(
	home_url( '/genres/archive/' . $custom_term_id . '/' ),
	$custom_term_url,
	'Custom taxonomy rewrite slugs must be used for ID-based permalinks.'
);

$filter_current_language_home = static function ( string $url, string $path ): string {
	if ( '/' !== $path ) {
		return $url;
	}

	return untrailingslashit( $url ) . '/en/';
};
add_filter( 'home_url', $filter_current_language_home, 10, 2 );

$smoke_plugin->register_rewrite_rules();

remove_filter( 'home_url', $filter_current_language_home, 10 );
$rewrite_rules = $GLOBALS['wp_rewrite']->extra_rules_top;

ptid_smoke_assert_same(
	true,
	isset( $rewrite_rules['^post/([0-9]+)/?$'] ),
	'Post ID base rewrite rule must be registered.'
);
ptid_smoke_assert_same(
	true,
	isset( $rewrite_rules['^en/post/([0-9]+)/?$'] ),
	'Polylang language path rewrite rule must be registered.'
);
ptid_smoke_assert_same(
	true,
	isset( $rewrite_rules['^category/([0-9]+)/?$'] ),
	'Taxonomy ID base rewrite rule must be registered.'
);
ptid_smoke_assert_same(
	false,
	isset( $rewrite_rules['^(?:[^/]+/)*post/([0-9]+)/?$'] ),
	'Arbitrary path-prefix rewrite rules must not be registered.'
);
ptid_smoke_assert_same(
	true,
	in_array( 'index.php?post_type=smoke_book&p=$matches[1]&ptid_route=1', array_filter( $rewrite_rules, static fn( $pattern ) => 1 === preg_match( '#' . $pattern . '#', 'books/archive/123' ), ARRAY_FILTER_USE_KEY ), true ),
	'Custom post type rewrite rule must use the configured rewrite slug.'
);
ptid_smoke_assert_same(
	true,
	isset( $rewrite_rules['^en/genres/archive/([0-9]+)/?$'] ),
	'Polylang custom taxonomy rewrite rule must use the configured rewrite slug.'
);

// Locate the active plugin instance for settings and rewrite tests.
$hooked_plugin = null;
foreach ( $GLOBALS['wp_filter']['post_link']->callbacks[10] as $callback ) {
	if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof PTID_Permalink_Plugin ) {
		$hooked_plugin = $callback['function'][0];
		break;
	}
}
ptid_smoke_assert_same( true, $hooked_plugin instanceof PTID_Permalink_Plugin, 'The active permalink filter must be available.' );
$hooked_plugin->refresh_rewrite_rules_after_registration();

$legacy_settings = array(
	'structure'     => 'unexpected-format',
	'post_types'    => 'not-an-array',
	'taxonomies'    => array( 'category', 'category' ),
	'custom_fields' => array(),
);
update_option( $settings_option, $legacy_settings );

$read_only_plugin = new PTID_Permalink_Plugin();
$get_settings     = new ReflectionMethod( PTID_Permalink_Plugin::class, 'get_settings' );
$get_settings->setAccessible( true );
$get_settings->invoke( $read_only_plugin );

ptid_smoke_assert_same(
	$legacy_settings,
	get_option( $settings_option ),
	'Reading settings must not persist normalized values.'
);

$read_only_plugin->normalize_stored_settings();

ptid_smoke_assert_same(
	array(
		'custom_fields'   => array(),
		'post_structures' => array(),
		'term_structures' => array( 'category' => '/category/%term_id%' ),
	),
	get_option( $settings_option ),
	'Admin-side normalization must persist the normalized settings.'
);

$conflicting_settings = array(
	'structure'     => 'slash',
	'post_types'    => array( 'post' ),
	'taxonomies'    => array( 'smoke_post_route' ),
	'custom_fields' => array(),
);
update_option( $settings_option, $conflicting_settings );
$GLOBALS['wp_rewrite']->extra_rules['legacy-plugin-post-rule'] = 'index.php?post_type=post&p=$matches[1]&ptid_route=1';
$GLOBALS['wp_rewrite']->extra_rules['third-party-post-rule']   = 'index.php?post_type=post&p=$matches[1]';

$read_only_plugin->normalize_stored_settings();

ptid_smoke_assert_same(
	array(
		'custom_fields'   => array(),
		'post_structures' => array(),
		'term_structures' => array(),
	),
	get_option( $settings_option ),
	'Admin-side normalization must disable stored content types with conflicting rewrite slugs.'
);
ptid_smoke_assert_same(
	false,
	isset( $GLOBALS['wp_rewrite']->extra_rules_top['^post/([0-9]+)/?$'] ),
	'Admin-side normalization must remove stale plugin rewrite rules when disabling conflicting selections.'
);
ptid_smoke_assert_same(
	false,
	isset( $GLOBALS['wp_rewrite']->extra_rules['legacy-plugin-post-rule'] ),
	'Admin-side normalization must remove stale bottom-priority plugin rewrite rules.'
);
ptid_smoke_assert_same(
	true,
	isset( $GLOBALS['wp_rewrite']->extra_rules['third-party-post-rule'] ),
	'Admin-side normalization must keep third-party rewrite rules with similar query shapes.'
);

$invalid_settings = array(
	'structure'     => 'slash',
	'post_types'    => array( 'post', 'page', 'not_registered' ),
	'taxonomies'    => array( 'category', 'post_format', 'not_registered' ),
	'custom_fields' => array(),
);
update_option( $settings_option, $invalid_settings );

$read_only_plugin = new PTID_Permalink_Plugin();
$read_only_plugin->normalize_stored_settings();

ptid_smoke_assert_same(
	array(
		'custom_fields'   => array(),
		'post_structures' => array( 'not_registered' => '/%post_type%/%post_id%' ),
		'term_structures' => array(
			'category'       => '/category/%term_id%',
			'not_registered' => '/%taxonomy%/%term_id%',
		),
	),
	get_option( $settings_option ),
	'Admin-side normalization must preserve unavailable legacy targets and migrate regular posts.'
);
ptid_smoke_assert_same(
	array( 'category' ),
	$get_settings->invoke( $read_only_plugin )['taxonomies'],
	'Admin-side normalization must refresh the request-local settings cache.'
);

// Unavailable content types retain their settings even when other settings are saved.
$inactive_settings = array(
	'custom_fields'   => array(
		'smoke_book' => array(
			'key'      => '_smoke_identifier',
			'fallback' => 'slug',
		),
	),
	'post_structures' => array( 'smoke_book' => '/%post_type%/%custom_field%' ),
	'term_structures' => array( 'smoke_genre' => '/%taxonomy%/%custom_field%' ),
	'term_fields'     => array(
		'smoke_genre' => array(
			'key'      => '_smoke_term_identifier',
			'fallback' => 'id',
		),
	),
);
update_option( $settings_option, $inactive_settings );
unregister_taxonomy( 'smoke_genre' );
unregister_post_type( 'smoke_book' );
$inactive_plugin = new PTID_Permalink_Plugin();
$inactive_plugin->normalize_stored_settings();
ptid_smoke_assert_same( $inactive_settings, get_option( $settings_option ), 'Unavailable content settings must survive normalization.' );
$inactive_runtime = $get_settings->invoke( $inactive_plugin );
ptid_smoke_assert_same( array(), $inactive_runtime['post_types'], 'Unavailable post types must not be active.' );
ptid_smoke_assert_same( array(), $inactive_runtime['taxonomies'], 'Unavailable taxonomies must not be active.' );
$store_settings = new ReflectionMethod( PTID_Permalink_Plugin::class, 'store_settings' );
ptid_smoke_assert_same( true, $store_settings->invoke( $inactive_plugin, $inactive_runtime ), 'Saving other settings must succeed.' );
ptid_smoke_assert_same( $inactive_settings, get_option( $settings_option ), 'Saving other settings must retain unavailable targets and fields.' );
register_post_type(
	'smoke_book',
	array(
		'public'       => true,
		'show_ui'      => true,
		'supports'     => array( 'title' ),
		'has_archive'  => true,
		'rewrite'      => array( 'slug' => 'books/archive' ),
		'show_in_rest' => true,
	)
);
register_taxonomy(
	'smoke_genre',
	array( 'smoke_book' ),
	array(
		'public'       => true,
		'show_ui'      => true,
		'rewrite'      => array( 'slug' => 'genres/archive' ),
		'show_in_rest' => true,
	)
);
$restored = $get_settings->invoke( new PTID_Permalink_Plugin() );
ptid_smoke_assert_same( array( 'smoke_book' ), $restored['post_types'], 'Re-registered post type must recover its saved structure.' );
ptid_smoke_assert_same( array( 'smoke_genre' ), $restored['taxonomies'], 'Re-registered taxonomy must recover its saved structure.' );
ptid_smoke_assert_same( $inactive_settings['custom_fields'], $restored['custom_fields'], 'Post field settings must recover.' );
ptid_smoke_assert_same( $inactive_settings['term_fields'], $restored['term_fields'], 'Term field settings must recover.' );

// Explicit invalid structures must not fall back to legacy ID routes.
update_option(
	$settings_option,
	array(
		'post_structures' => array( 'smoke_book' => null ),
		'term_structures' => array( 'category' => null ),
	)
);
$invalid_settings = $get_settings->invoke( new PTID_Permalink_Plugin() );
ptid_smoke_assert_same( array(), $invalid_settings['post_types'], 'Null explicit post structures must remain disabled.' );
ptid_smoke_assert_same( array(), $invalid_settings['taxonomies'], 'Null explicit term structures must remain disabled.' );

// Validate individual routes against the native structure submitted in the same form.
update_option(
	$settings_option,
	array(
		'post_structures' => array(),
		'term_structures' => array(),
	)
);
$settings_validator = new PTID_Permalink_Plugin();
$submitted_settings = array(
	'post_structures' => array( 'smoke_book' => 'catalog/%post_id%' ),
	'term_structures' => array(
		'category' => '%taxonomy%-%term_id%',
		'post_tag' => '%taxonomy%-%term_id%',
	),
);
$accepted_settings  = $settings_validator->sanitize_settings( $submitted_settings, '/news/%post_id%' );
ptid_smoke_assert_same( '/catalog/%post_id%', $accepted_settings['post_structures']['smoke_book'] ?? '', 'A non-conflicting submitted native structure must allow the CPT structure and normalize its leading slash.' );
ptid_smoke_assert_same( '/%taxonomy%-%term_id%', $accepted_settings['term_structures']['category'] ?? '', 'Category structure must accept a missing leading slash.' );
ptid_smoke_assert_same( '/%taxonomy%-%term_id%', $accepted_settings['term_structures']['post_tag'] ?? '', 'Tag structure must accept a missing leading slash.' );

$validate_submission = new ReflectionMethod( PTID_Permalink_Plugin::class, 'validate_settings' );
ptid_smoke_assert_same(
	null,
	$validate_submission->invoke(
		$settings_validator,
		$submitted_settings,
		'/news/%post_id%',
		array(
			'category' => 'shared',
			'post_tag' => 'shared',
		)
	),
	'Pending category and tag bases must be checked for collisions before saving.'
);
ptid_smoke_assert_same(
	true,
	is_array(
		$validate_submission->invoke(
			$settings_validator,
			$submitted_settings,
			'/news/%post_id%',
			array(
				'category' => 'topics',
				'post_tag' => 'labels',
			)
		)
	),
	'Distinct pending taxonomy bases must be accepted.'
);
ptid_smoke_assert_same( null, $validate_submission->invoke( $settings_validator, $submitted_settings, '/catalog/%post_id%' ), 'Rejected combined settings must be distinguishable from an unchanged valid submission.' );
ptid_smoke_assert_same( null, $validate_submission->invoke( $settings_validator, array(), '/entry/%custom_field%/' ), 'Native custom field structure must require a field name.' );
ptid_smoke_assert_same( true, is_array( $validate_submission->invoke( $settings_validator, array(), '/news/%post_id%' ) ), 'Unchanged valid submission must not be rejected.' );

// Existing v1 regular post routes migrate once to the equivalent native structure.
$migration_original = get_option( 'permalink_structure' );
foreach ( array(
	'slash'  => '/%post_type%/%post_id%/',
	'hyphen' => '/%post_type%-%post_id%/',
) as $format => $expected_structure ) {
	$migration_settings                    = array(
		'structure'  => $format,
		'post_types' => array( 'post', 'smoke_book' ),
		'taxonomies' => array( 'category' ),
	);
	$migration_settings['redirect_legacy'] = true;
	update_option( $settings_option, $migration_settings );
	$GLOBALS['wp_rewrite']->set_permalink_structure( '/%postname%/' );
	$hooked_plugin->refresh_rewrite_rules_after_registration();
	$old_url = get_permalink( $created_post_id );

	$migration_plugin = new PTID_Permalink_Plugin();
	$migration_plugin->normalize_stored_settings();
	ptid_smoke_assert_same( false, get_option( 'ptid_rewrite_signature' ), 'Migration must defer rewrite persistence until a fresh request.' );
	$hooked_plugin->refresh_rewrite_rules_after_registration();
	$hooked_plugin->flush_pending_rewrite_rules();
	flush_rewrite_rules( false );
	$migrated_settings = get_option( $settings_option );
	ptid_smoke_assert_same( $expected_structure, get_option( 'permalink_structure' ), 'Migration must save the equivalent native structure.' );
	ptid_smoke_assert_same( '/', $GLOBALS['wp_rewrite']->front, 'The post type tag must not add a global permalink prefix.' );
	ptid_smoke_assert_same( false, isset( $migrated_settings['post_types'] ), 'Migration must remove legacy post selections.' );
	ptid_smoke_assert_same( false, isset( $migrated_settings['taxonomies'] ), 'Migration must remove legacy taxonomy selections.' );
	ptid_smoke_assert_same( false, isset( $migrated_settings['structure'] ), 'Migration must remove the legacy shared format.' );
	$separator = 'hyphen' === $format ? '-' : '/';
	ptid_smoke_assert_same( '/books/archive' . $separator . '%post_id%', $migrated_settings['post_structures']['smoke_book'], 'Migration must persist the equivalent CPT structure.' );
	ptid_smoke_assert_same( '/category' . $separator . '%term_id%', $migrated_settings['term_structures']['category'], 'Migration must persist the equivalent taxonomy structure.' );
	ptid_smoke_assert_same( false, isset( $migrated_settings['redirect_legacy'] ), 'Migration must remove obsolete redirect settings.' );
	ptid_smoke_assert_same( $old_url, get_permalink( $created_post_id ), 'Migration must preserve the existing post URL.' );
	// Native routing is checked in a fresh WordPress request by the upgrade integration test.
	// This in-process migration deliberately leaves other registered permastructs from the old request.

	$GLOBALS['wp_rewrite']->set_permalink_structure( '/%postname%/' );
	$hooked_plugin->normalize_stored_settings();
	ptid_smoke_assert_same( '/%postname%/', get_option( 'permalink_structure' ), 'Migration must not overwrite a subsequent native structure change.' );
	ptid_smoke_assert_same( $migrated_settings, get_option( $settings_option ), 'Repeated migration must not modify the stored structure maps.' );
}
delete_option( $settings_option );
$hooked_plugin->normalize_stored_settings();
ptid_smoke_assert_same( '/%postname%/', get_option( 'permalink_structure' ), 'No stored settings must leave the native structure unchanged.' );
$GLOBALS['wp_rewrite']->set_permalink_structure( $migration_original );

// Structure tokens use URL-facing rewrite slugs, not registered names.
$compile_structure = new ReflectionMethod( PTID_Permalink_Plugin::class, 'compile_content_structure' );
ptid_smoke_assert_same(
	array(
		'prefix'    => 'books/archive/',
		'suffix'    => '.html',
		'tag'       => '%post_id%',
		'tags'      => array( '%post_id%' ),
		'structure' => 'books/archive/%post_id%.html',
	),
	$compile_structure->invoke( $hooked_plugin, '/%post_type%/%post_id%.html', 'smoke_book', false ),
	'Post type tag must use the registered rewrite slug.'
);
ptid_smoke_assert_same(
	array(
		'prefix'    => 'genres/archive-',
		'suffix'    => '',
		'tag'       => '%term_id%',
		'tags'      => array( '%term_id%' ),
		'structure' => 'genres/archive-%term_id%',
	),
	$compile_structure->invoke( $hooked_plugin, '/%taxonomy%-%term_id%/', 'smoke_genre', true ),
	'Taxonomy tag must use the registered rewrite slug.'
);
$original_tag_base = get_option( 'tag_base' );
update_option( 'tag_base', 'topics' );
ptid_smoke_assert_same(
	array(
		'prefix'    => 'topics/',
		'suffix'    => '',
		'tag'       => '%term_slug%',
		'tags'      => array( '%term_slug%' ),
		'structure' => 'topics/%term_slug%',
	),
	$compile_structure->invoke( $hooked_plugin, '/%taxonomy%/%term_slug%/', 'post_tag', true ),
	'Taxonomy tag must honor the native tag base setting.'
);
update_option( 'tag_base', $original_tag_base );
ptid_smoke_assert_same( null, $compile_structure->invoke( $hooked_plugin, '/%post_id%/', 'smoke_book', false ), 'Custom post structures must have a literal namespace.' );
ptid_smoke_assert_same( null, $compile_structure->invoke( $hooked_plugin, '/books/%term_id%/', 'smoke_book', false ), 'Tags must match the content type.' );

ptid_smoke_assert_same( null, $compile_structure->invoke( $hooked_plugin, '//books/%post_id%', 'smoke_book', false ), 'Structures must not contain doubled slashes.' );

// Explicit content structures and legacy selections share the same routing compiler.
$structure_settings = array(
	'structure'       => 'slash',
	'post_types'      => array( 'smoke_book' ),
	'taxonomies'      => array( 'smoke_genre' ),
	'post_structures' => array( 'smoke_book' => '/catalog/%post_id%.html' ),
	'term_structures' => array( 'smoke_genre' => '/subjects/%term_id%' ),
);
update_option( $settings_option, $structure_settings );
$hooked_plugin->refresh_rewrite_rules_after_registration();
flush_rewrite_rules( false );
ptid_smoke_assert_same( home_url( user_trailingslashit( 'catalog/' . $custom_post_id . '.html' ) ), get_permalink( $custom_post_id ), 'Explicit post structure must generate the URL.' );
ptid_smoke_assert_same( $custom_post_id, url_to_postid( get_permalink( $custom_post_id ) ), 'Explicit post ID URL must resolve.' );
ptid_smoke_assert_same( 0, url_to_postid( home_url( '/catalog/' . $created_post_id . '.html' ) ), 'A post ID route must not resolve a post from another type.' );
ptid_smoke_assert_same( home_url( user_trailingslashit( 'subjects/' . $custom_term_id ) ), get_term_link( $custom_term ), 'Explicit taxonomy structure must generate the URL.' );

// Term archive endpoints must resolve through the configured structure, including numeric IDs.
$endpoint_server = $_SERVER;
$term_path       = untrailingslashit( (string) wp_parse_url( get_term_link( $custom_term ), PHP_URL_PATH ) );
$term_endpoints  = array(
	'/' . $GLOBALS['wp_rewrite']->pagination_base . '/2/' => array( 'paged', '2' ),
	'/' . $GLOBALS['wp_rewrite']->feed_base . '/rss2/'    => array( 'feed', 'rss2' ),
);
foreach ( $term_endpoints as $endpoint => $expected ) {
	$_SERVER['REQUEST_URI'] = $term_path . $endpoint;
	$_SERVER['PATH_INFO']   = '';
	$_SERVER['PHP_SELF']    = '/index.php';
	$term_request           = new WP();
	$term_request->parse_request();
	ptid_smoke_assert_same( $custom_term->slug, $term_request->query_vars['term'] ?? '', 'Term archive endpoint must retain its term.' );
	ptid_smoke_assert_same( $expected[1], (string) ( $term_request->query_vars[ $expected[0] ] ?? '' ), 'Term archive endpoint must retain pagination or feed.' );
}
// Query-string endpoints are valid WordPress archive requests too.
foreach ( array(
	'paged' => '2',
	'feed'  => 'rss2',
) as $endpoint => $value ) {
	$term_request                = new WP();
	$term_request->request       = trim( $term_path, '/' );
	$term_request->matched_query = 'ptid_taxonomy=smoke_genre&ptid_term_id=' . $custom_term_id . '&ptid_route=1';
	$term_request->query_vars    = array( $endpoint => $value );
	$hooked_plugin->resolve_term_request( $term_request );
	ptid_smoke_assert_same( $custom_term->slug, $term_request->query_vars['term'] ?? '', 'Query endpoint must retain its term.' );
	ptid_smoke_assert_same( $value, $term_request->query_vars[ $endpoint ] ?? '', 'Query endpoint must retain its value.' );
}
$_SERVER = $endpoint_server;

$missing_term_request                = new WP();
$missing_term_request->request       = 'subjects/0';
$missing_term_request->matched_query = 'ptid_taxonomy=smoke_genre&ptid_term_id=0&ptid_route=1';
$hooked_plugin->resolve_term_request( $missing_term_request );
ptid_smoke_assert_same( true, $missing_term_request->query_vars['ptid_custom_not_found'] ?? false, 'Missing term ID must mark the custom route as not found.' );

$post_endpoint_request                = new WP();
$post_endpoint_request->request       = trim( (string) wp_parse_url( get_permalink( $custom_post_id ), PHP_URL_PATH ), '/' );
$post_endpoint_request->matched_query = 'post_type=smoke_book&p=' . $custom_post_id . '&ptid_route=1';
$post_endpoint_request->query_vars    = array( 'feed' => 'rss2' );
$hooked_plugin->resolve_custom_request( $post_endpoint_request );
ptid_smoke_assert_same( $custom_post_id, $post_endpoint_request->query_vars['p'] ?? 0, 'Post query endpoint must retain the resolved post.' );
ptid_smoke_assert_same( 'rss2', $post_endpoint_request->query_vars['feed'] ?? '', 'Post query endpoint must retain its feed value.' );

ptid_smoke_assert_same( $custom_post_id, url_to_postid( untrailingslashit( get_permalink( $custom_post_id ) ) . '/embed/' ), 'ID structure must support embed endpoints.' );

// Slug routes use the stored WordPress slug, including encoded Japanese characters.
$original_book_slug = get_post_field( 'post_name', $custom_post_id, 'raw' );
wp_update_post(
	array(
		'ID'        => $custom_post_id,
		'post_name' => '日本語の書籍',
	)
);
$original_genre_slug = get_term( $custom_term_id, 'smoke_genre' )->slug;
wp_update_term( $custom_term_id, 'smoke_genre', array( 'slug' => '日本語の分類' ) );
$structure_settings['post_structures']['smoke_book']  = '/catalog/%postname%.html';
$structure_settings['term_structures']['smoke_genre'] = '/subjects/%term_slug%';
update_option( $settings_option, $structure_settings );
$hooked_plugin->refresh_rewrite_rules_after_registration();
flush_rewrite_rules( false );
$book_slug  = get_post_field( 'post_name', $custom_post_id, 'raw' );
$genre_slug = get_term( $custom_term_id, 'smoke_genre' )->slug;
ptid_smoke_assert_same( home_url( user_trailingslashit( 'catalog/' . $book_slug . '.html' ) ), get_permalink( $custom_post_id ), 'Post slug structure must use the stored slug.' );
ptid_smoke_assert_same( $custom_post_id, url_to_postid( get_permalink( $custom_post_id ) ), 'Encoded slug URL must resolve.' );
ptid_smoke_assert_same( home_url( user_trailingslashit( 'subjects/' . $genre_slug ) ), get_term_link( $custom_term_id, 'smoke_genre' ), 'Term slug structure must use the stored slug.' );
$original_server        = $_SERVER;
$_SERVER['REQUEST_URI'] = (string) wp_parse_url( get_term_link( $custom_term_id, 'smoke_genre' ), PHP_URL_PATH );
$_SERVER['PATH_INFO']   = '';
$_SERVER['PHP_SELF']    = '/index.php';
$slug_request           = new WP();
$slug_request->parse_request();
ptid_smoke_assert_same( $genre_slug, $slug_request->query_vars['term'] ?? '', 'Encoded term slug URL must resolve.' );
$_SERVER = $original_server;
wp_update_post(
	array(
		'ID'        => $custom_post_id,
		'post_name' => $original_book_slug,
	)
);
wp_update_term( $custom_term_id, 'smoke_genre', array( 'slug' => $original_genre_slug ) );

// Combined routes resolve using one primary ID capture, even when the slug comes first.
$structure_settings['post_structures']['smoke_book']  = '/catalog/%post_id%-%postname%';
$structure_settings['term_structures']['smoke_genre'] = '/subjects/%term_slug%/%term_id%';
update_option( $settings_option, $structure_settings );
$hooked_plugin->refresh_rewrite_rules_after_registration();
flush_rewrite_rules( false );
ptid_smoke_assert_same( home_url( user_trailingslashit( 'catalog/' . $custom_post_id . '-' . $original_book_slug ) ), get_permalink( $custom_post_id ), 'Combined post structure must expand both identifiers.' );
ptid_smoke_assert_same( $custom_post_id, url_to_postid( get_permalink( $custom_post_id ) ), 'Combined post URL must resolve by ID.' );
ptid_smoke_assert_same( 0, url_to_postid( home_url( '/catalog/' . $custom_post_id . '-wrong-slug/' ) ), 'Noncanonical secondary identifier must remain invalid for strict URL lookup.' );
$original_server           = $_SERVER;
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI']    = (string) wp_parse_url( home_url( '/catalog/' . $custom_post_id . '-wrong-slug/' ), PHP_URL_PATH );
$_SERVER['PATH_INFO']      = '';
$_SERVER['PHP_SELF']       = '/index.php';
$secondary_request         = new WP();
$secondary_request->parse_request();
ptid_smoke_assert_same( $custom_post_id, (int) ( $secondary_request->query_vars['p'] ?? 0 ), 'A matched ID route must resolve outdated secondary identifiers for canonical redirects.' );
$_SERVER = $original_server;
ptid_smoke_assert_same( home_url( user_trailingslashit( 'subjects/' . $original_genre_slug . '/' . $custom_term_id ) ), get_term_link( $custom_term_id, 'smoke_genre' ), 'Combined term structure must expand both identifiers.' );
$original_server        = $_SERVER;
$_SERVER['REQUEST_URI'] = untrailingslashit( (string) wp_parse_url( get_term_link( $custom_term_id, 'smoke_genre' ), PHP_URL_PATH ) ) . '/' . $GLOBALS['wp_rewrite']->pagination_base . '/2/';
$_SERVER['PATH_INFO']   = '';
$_SERVER['PHP_SELF']    = '/index.php';
$combined_request       = new WP();
$combined_request->parse_request();
ptid_smoke_assert_same( $original_genre_slug, $combined_request->query_vars['term'] ?? '', 'Combined term route must resolve its term.' );
ptid_smoke_assert_same( '2', (string) ( $combined_request->query_vars['paged'] ?? '' ), 'Combined term route must preserve pagination capture.' );
$_SERVER = $original_server;
ptid_smoke_assert_same( null, $compile_structure->invoke( $hooked_plugin, '/catalog/%post_id%/%post_id%', 'smoke_book', false ), 'Repeated identifier tags must be rejected.' );
ptid_smoke_assert_same( null, $compile_structure->invoke( $hooked_plugin, '/catalog/%post_id%abc%postname%', 'smoke_book', false ), 'Ambiguous combined segments must be rejected.' );
ptid_smoke_assert_same( null, $compile_structure->invoke( $hooked_plugin, '/catalog/%post_id%-%custom_field%', 'smoke_book', false ), 'Custom fields must be separated from other identifiers by a slash.' );
$structure_settings['post_structures']['smoke_book'] = '/catalog/%postname%-%post_id%';
update_option( $settings_option, $structure_settings );
$hooked_plugin->refresh_rewrite_rules_after_registration();
flush_rewrite_rules( false );
ptid_smoke_assert_same( home_url( user_trailingslashit( 'catalog/' . $original_book_slug . '-' . $custom_post_id ) ), get_permalink( $custom_post_id ), 'Slug-first structure must refresh the compiled route.' );
ptid_smoke_assert_same( $custom_post_id, url_to_postid( get_permalink( $custom_post_id ) ), 'Slug-first URL must resolve by ID.' );

// Exercise term meta identifiers independently of the structure editor.
$term_field = array(
	'key'      => '_smoke_term_identifier',
	'fallback' => 'id',
);
update_term_meta( $custom_term_id, $term_field['key'], 'CAT-000' );
$term_lookup = new ReflectionMethod( PTID_Permalink_Plugin::class, 'lookup_term_identifier' );
$term_lookup->setAccessible( true );
ptid_smoke_assert_same( $custom_term_id, $term_lookup->invoke( $hooked_plugin, 'CAT-000', 'smoke_genre', $term_field ), 'Term meta identifier must resolve in its own taxonomy.' );
ptid_smoke_assert_same( 0, $term_lookup->invoke( $hooked_plugin, 'CAT-000', 'category', $term_field ), 'Term meta lookup must not cross taxonomy boundaries.' );
delete_term_meta( $custom_term_id, $term_field['key'] );

// Exercise v2 identifiers without relying on the old ID-only settings.
$v2_settings        = array(
	'post_structures' => array( 'smoke_book' => '/%post_type%/%custom_field%' ),
	'term_structures' => array(),
	'custom_fields'   => array(
		'smoke_book' => array(
			'key'      => '_smoke_identifier',
			'fallback' => 'id',
		),
		'post'       => array(
			'key'      => '_smoke_identifier',
			'fallback' => 'id',
		),
	),
);
$original_structure = get_option( 'permalink_structure' );
update_option( $settings_option, $v2_settings );
$GLOBALS['wp_rewrite']->set_permalink_structure( '/entry/%custom_field%.html' );
$hooked_plugin->refresh_rewrite_rules_after_registration();
flush_rewrite_rules( false );

$identifier = 'abc-' . $custom_post_id;
update_post_meta( $custom_post_id, '_smoke_identifier', $identifier );
update_post_meta( $created_post_id, '_smoke_identifier', '000' . $created_post_id );
ptid_smoke_assert_same( home_url( '/books/archive/' . $identifier ), untrailingslashit( get_permalink( $custom_post_id ) ), 'CPT must use the configured custom field.' );
ptid_smoke_assert_same( home_url( '/entry/000' . $created_post_id . '.html' ), get_permalink( $created_post_id ), 'Native custom tag must preserve leading zeroes.' );
$custom_lookup_url = get_permalink( $custom_post_id );
$custom_lookup_id  = url_to_postid( $custom_lookup_url );
if ( $custom_post_id !== $custom_lookup_id ) {
	$custom_lookup_path = trim( (string) wp_parse_url( $custom_lookup_url, PHP_URL_PATH ), '/' );
	fwrite( STDERR, 'Custom lookup URL: ' . $custom_lookup_url . "\n" );
	foreach ( $GLOBALS['wp_rewrite']->wp_rewrite_rules() as $lookup_regex => $lookup_query ) {
		if ( preg_match( '#^' . str_replace( '#', '\\#', $lookup_regex ) . '#', $custom_lookup_path ) ) {
			fwrite( STDERR, 'Matching rewrite: ' . $lookup_regex . ' => ' . $lookup_query . "\n" );
		}
	}
	fwrite( STDERR, 'Filtered URL: ' . $hooked_plugin->filter_url_to_postid( $custom_lookup_url ) . "\n" );
}
ptid_smoke_assert_same( $custom_post_id, $custom_lookup_id, 'CPT custom URL must resolve to its post ID.' );
ptid_smoke_assert_same( $created_post_id, url_to_postid( get_permalink( $created_post_id ) ), 'Native custom URL must resolve to its post ID.' );

// The post type tag also works with the custom field identifier.
$GLOBALS['wp_rewrite']->set_permalink_structure( '/%post_type%/%custom_field%/' );
$hooked_plugin->refresh_rewrite_rules_after_registration();
flush_rewrite_rules( false );
ptid_smoke_assert_same( home_url( '/post/000' . $created_post_id . '/' ), get_permalink( $created_post_id ), 'The post type tag must expand to post.' );
ptid_smoke_assert_same( $created_post_id, url_to_postid( get_permalink( $created_post_id ) ), 'Combined custom tags must resolve to the post.' );
ptid_smoke_assert_same( '/', $GLOBALS['wp_rewrite']->front, 'Combined custom tags must not change the global prefix.' );

// Root-level custom identifiers must not shadow existing pages.
$page_fixture = wp_insert_post(
	array(
		'post_title'  => 'Studio page ' . wp_generate_uuid4(),
		'post_type'   => 'page',
		'post_status' => 'publish',
	),
	true
);
ptid_smoke_assert_same( true, is_int( $page_fixture ) && 0 < $page_fixture, 'Page fixture must be created.' );
$GLOBALS['wp_rewrite']->set_permalink_structure( '/%custom_field%/' );
$hooked_plugin->refresh_rewrite_rules_after_registration();
flush_rewrite_rules( false );
ptid_smoke_assert_same( $page_fixture, url_to_postid( get_permalink( $page_fixture ) ), 'Existing page URL must resolve.' );
$original_server        = $_SERVER;
$_SERVER['REQUEST_URI'] = (string) wp_parse_url( get_permalink( $page_fixture ), PHP_URL_PATH );
$_SERVER['PATH_INFO']   = '';
$_SERVER['PHP_SELF']    = '/index.php';
$page_request           = new WP();
$page_request->parse_request();
$page_query = new WP_Query( $page_request->query_vars );
ptid_smoke_assert_same( $page_fixture, $page_query->get_queried_object_id(), 'Core request parsing must preserve the existing page.' );
$_SERVER = $original_server;

ptid_smoke_assert_same( $created_post_id, url_to_postid( get_permalink( $created_post_id ) ), 'Non-page custom identifier must still resolve.' );

$GLOBALS['wp_rewrite']->set_permalink_structure( '/%year%/%custom_field%/' );
$hooked_plugin->refresh_rewrite_rules_after_registration();
flush_rewrite_rules( false );
$paginated_url = trailingslashit( get_permalink( $created_post_id ) ) . '2/';
ptid_smoke_assert_same( $created_post_id, url_to_postid( $paginated_url ), 'Custom pagination with a preceding year tag must resolve.' );
$original_server        = $_SERVER;
$_SERVER['REQUEST_URI'] = (string) wp_parse_url( $paginated_url, PHP_URL_PATH );
$_SERVER['PATH_INFO']   = '';
$_SERVER['PHP_SELF']    = '/index.php';
$post_request           = new WP();
$post_request->parse_request();
ptid_smoke_assert_same( $created_post_id, $post_request->query_vars['p'] ?? 0, 'Paginated request must resolve the correct post.' );
ptid_smoke_assert_same( 2, (int) ( $post_request->query_vars['page'] ?? 0 ), 'Paginated request must preserve the page number.' );
$_SERVER = $original_server;

wp_delete_post( $page_fixture, true );

$duplicate_id = wp_insert_post(
	array(
		'post_title'  => 'Studio identifier collision ' . wp_generate_uuid4(),
		'post_type'   => 'smoke_book',
		'post_status' => 'publish',
	),
	true
);
ptid_smoke_assert_same( true, is_int( $duplicate_id ) && 0 < $duplicate_id, 'Collision fixture must be created.' );
wp_update_post(
	array(
		'ID'        => $duplicate_id,
		'post_name' => strtolower( $identifier ),
	)
);
ptid_smoke_assert_same( $custom_post_id, url_to_postid( get_permalink( $custom_post_id ) ), 'An unused CPT slug must not block a custom identifier.' );
update_post_meta( $duplicate_id, '_smoke_identifier', $identifier );
ptid_smoke_assert_same( 0, url_to_postid( get_permalink( $custom_post_id ) ), 'Ambiguous URL must not resolve through core.' );
wp_delete_post( $duplicate_id, true );

// Exercise core current and historical slug lookup without taking over redirects.
$GLOBALS['wp_rewrite']->set_permalink_structure( '/%post_type%-%post_id%/' );
$hooked_plugin->refresh_rewrite_rules_after_registration();
flush_rewrite_rules( false );
$old_slug = get_post_field( 'post_name', $created_post_id, 'raw' );
$new_slug = $old_slug . '-redirect-test';
wp_update_post(
	array(
		'ID'        => $created_post_id,
		'post_name' => $new_slug,
	)
);
ptid_smoke_assert_same( true, in_array( $old_slug, get_post_meta( $created_post_id, '_wp_old_slug', false ), true ), 'Core must retain the old slug.' );
$original_server = $_SERVER;
$original_query  = $GLOBALS['wp_query'];
foreach ( array( $old_slug, $new_slug, $new_slug . '-missing', substr( $new_slug, 0, -1 ), 'unrelated/' . $new_slug ) as $slug_path ) {
	$url                       = home_url( '/' . $slug_path . '/' );
	$_SERVER['REQUEST_METHOD'] = 'GET';
	$_SERVER['REQUEST_URI']    = (string) wp_parse_url( $url, PHP_URL_PATH );
	$_SERVER['HTTP_HOST']      = (string) wp_parse_url( $url, PHP_URL_HOST ) . ( wp_parse_url( $url, PHP_URL_PORT ) ? ':' . wp_parse_url( $url, PHP_URL_PORT ) : '' );
	$_SERVER['HTTPS']          = 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) ? 'on' : 'off';
	$_SERVER['PATH_INFO']      = '';
	$_SERVER['PHP_SELF']       = '/index.php';
	$slug_request              = new WP();
	$slug_request->parse_request();
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulate the main query in this CLI smoke test.
	$GLOBALS['wp_query'] = new WP_Query( $slug_request->query_vars );
	if ( ! $GLOBALS['wp_query']->posts ) {
		$GLOBALS['wp_query']->set_404();
	}
	ptid_smoke_assert_same( true, is_404(), 'Unresolved slug paths must initially be 404.' );
	$hooked_plugin->prepare_slug_redirect( $slug_request );
	if ( $old_slug === $slug_path ) {
		ptid_smoke_assert_same( $old_slug, get_query_var( 'name' ), 'Old slug must be supplied to core.' );
		ptid_smoke_assert_same( $created_post_id, (int) apply_filters( 'old_slug_redirect_post_id', _find_post_by_old_slug( 'post' ) ), 'Core old-slug lookup must resolve the post.' );
	} elseif ( $new_slug === $slug_path ) {
		ptid_smoke_assert_same( get_permalink( $created_post_id ), redirect_guess_404_permalink(), 'Core exact slug lookup must resolve the canonical URL.' );
		ptid_smoke_assert_same( get_permalink( $created_post_id ), redirect_canonical( $url, false ), 'Core canonical redirect must resolve the current slug.' );
		$disable_guess = static function () {
			return false;
		};
		add_filter( 'do_redirect_guess_404_permalink', $disable_guess );
		ptid_smoke_assert_same( false, redirect_guess_404_permalink(), 'An explicit core guess veto must be respected.' );
		ptid_smoke_assert_same( null, redirect_canonical( $url, false ), 'A disabled core guess must not redirect the current slug.' );
		remove_filter( 'do_redirect_guess_404_permalink', $disable_guess );
		ptid_smoke_assert_same( get_permalink( $created_post_id ), apply_filters( 'redirect_canonical', get_permalink( $created_post_id ), $url ), 'Canonical filter must accept the exact slug destination.' );
	} else {
		ptid_smoke_assert_same( false, redirect_guess_404_permalink(), 'Unrelated and nonmatching slugs must not be guessed.' );
	}
}
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original main query after the smoke test.
$GLOBALS['wp_query'] = $original_query;
$_SERVER             = $original_server;
$hooked_plugin->prepare_slug_redirect( new WP() );
wp_update_post(
	array(
		'ID'        => $created_post_id,
		'post_name' => $old_slug,
	)
);

// Archive feed URLs must remain native, even when metadata uses a reserved segment.
$GLOBALS['wp_rewrite']->set_permalink_structure( '/%postname%/' );
$hooked_plugin->refresh_rewrite_rules_after_registration();
flush_rewrite_rules( false );
update_post_meta( $custom_post_id, '_smoke_identifier', 'rss2' );
ptid_smoke_assert_same( home_url( '/books/archive/' . $custom_post_id ), untrailingslashit( get_permalink( $custom_post_id ) ), 'Reserved archive feed identifier must fall back to ID.' );
$original_server        = $_SERVER;
$_SERVER['REQUEST_URI'] = (string) wp_parse_url( home_url( '/books/archive/rss2/' ), PHP_URL_PATH );
$_SERVER['PATH_INFO']   = '';
$_SERVER['PHP_SELF']    = '/index.php';
$archive_request        = new WP();
$archive_request->parse_request();
ptid_smoke_assert_same( 'smoke_book', $archive_request->query_vars['post_type'] ?? '', 'Archive feed must retain its post type.' );
ptid_smoke_assert_same( 'rss2', $archive_request->query_vars['feed'] ?? '', 'Archive feed must retain its feed query.' );
ptid_smoke_assert_same( false, isset( $archive_request->query_vars['ptid_custom_not_found'] ), 'Archive feed must not become a custom identifier 404.' );
$_SERVER = $original_server;

update_post_meta( $custom_post_id, '_smoke_identifier', $identifier );

update_post_meta( $custom_post_id, '_smoke_identifier', 'unsafe/value' );
ptid_smoke_assert_same( home_url( '/books/archive/' . $custom_post_id ), untrailingslashit( get_permalink( $custom_post_id ) ), 'Invalid custom field must fall back to ID.' );
add_post_meta( $custom_post_id, '_smoke_identifier', $identifier );
ptid_smoke_assert_same( home_url( '/books/archive/' . $custom_post_id ), untrailingslashit( get_permalink( $custom_post_id ) ), 'Multiple meta values must fall back to ID.' );
delete_post_meta( $custom_post_id, '_smoke_identifier' );
delete_post_meta( $created_post_id, '_smoke_identifier' );
$GLOBALS['wp_rewrite']->set_permalink_structure( $original_structure );
update_option( $settings_option, $settings );
$hooked_plugin->refresh_rewrite_rules_after_registration();
flush_rewrite_rules( false );

echo "Slug-Free Permalinks Integration smoke tests passed.\n";

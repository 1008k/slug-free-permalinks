<?php
/**
 * Exercise settings normalization and validation.
 *
 * @package Slug_Free_Permalinks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

require __DIR__ . '/assertions.php';

$settings_option = 'ptid_permalink_settings';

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

ptid_smoke_assert_same( null, $compile_structure->invoke( $hooked_plugin, '/catalog/%post_id%/%post_id%', 'smoke_book', false ), 'Repeated identifier tags must be rejected.' );
ptid_smoke_assert_same( null, $compile_structure->invoke( $hooked_plugin, '/catalog/%post_id%abc%postname%', 'smoke_book', false ), 'Ambiguous combined segments must be rejected.' );
ptid_smoke_assert_same( null, $compile_structure->invoke( $hooked_plugin, '/catalog/%post_id%-%custom_field%', 'smoke_book', false ), 'Custom fields must be separated from other identifiers by a slash.' );

<?php
/**
 * Verify configured post and taxonomy URLs in a fresh request.
 *
 * @package Slug_Free_Permalinks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

require __DIR__ . '/assertions.php';

$settings_option = 'ptid_permalink_settings';

$created_post_id = 10001;
$custom_post_id  = 10002;
$custom_term_id  = (int) get_option( 'sfp_test_term_id' );
$custom_term     = get_term( $custom_term_id, 'smoke_genre' );

// Locate the active plugin instance for settings and rewrite tests.
$hooked_plugin = null;
foreach ( $GLOBALS['wp_filter']['post_link']->callbacks[10] as $callback ) {
	if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof PTID_Permalink_Plugin ) {
		$hooked_plugin = $callback['function'][0];
		break;
	}
}
ptid_smoke_assert_same( true, $hooked_plugin instanceof PTID_Permalink_Plugin, 'The active permalink filter must be available.' );

$expected_post = home_url( user_trailingslashit( 'catalog/' . $custom_post_id . '.html' ) );
$expected_term = home_url( user_trailingslashit( 'subjects/' . $custom_term_id ) );
ptid_smoke_assert_same( $expected_post, get_permalink( $custom_post_id ), 'Explicit post structure must generate the URL.' );
ptid_smoke_assert_same( $custom_post_id, url_to_postid( $expected_post ), 'Explicit post ID URL must resolve.' );
ptid_smoke_assert_same( 0, url_to_postid( home_url( '/catalog/' . $created_post_id . '.html' ) ), 'A post ID route must not resolve a post from another type.' );
ptid_smoke_assert_same( $expected_term, get_term_link( $custom_term ), 'Explicit taxonomy structure must generate the URL.' );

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

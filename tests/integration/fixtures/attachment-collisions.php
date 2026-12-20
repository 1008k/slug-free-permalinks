<?php
/**
 * Attachment slug collision fixtures.
 *
 * @package Slug_Free_Permalinks
 */

foreach ( array( 'sfp-collision', 'sfp-attachment-only', 'sfp-private-collision', 'sfp-page-collision' ) as $slug ) {
	$fixture_id = wp_insert_attachment(
		array(
			'post_title'     => $slug,
			'post_name'      => $slug,
			'post_mime_type' => 'image/png',
			'post_status'    => 'inherit',
		),
		false,
		0,
		true
	);
	if ( is_wp_error( $fixture_id ) || ! $fixture_id || get_post_field( 'post_name', $fixture_id ) !== $slug ) {
		throw new RuntimeException( 'Attachment fixture failed.' );
	}
	update_post_meta( $fixture_id, '_wp_attached_file', $slug . '.png' );
}

foreach ( array(
	array( 'sfp-collision', 'post', 'publish', 10105 ),
	array( 'sfp-private-collision', 'post', 'private', 10106 ),
	array( 'sfp-page-collision', 'page', 'publish', 10107 ),
) as $fixture ) {
	$slug           = $fixture[0];
	$fixture_type   = $fixture[1];
	$fixture_status = $fixture[2];
	$fixture_id     = $fixture[3];
	$created        = wp_insert_post(
		array(
			'import_id'    => $fixture_id,
			'post_name'    => $slug,
			'post_title'   => 'SFP collision page',
			'post_content' => 'SFP collision page',
			'post_type'    => $fixture_type,
			'post_status'  => $fixture_status,
		),
		true
	);
	if ( $fixture_id !== $created ) {
		throw new RuntimeException( 'Post collision fixture failed: ' . esc_html( $slug ) );
	}
	// Pages normally receive a unique slug; create the collision explicitly for the routing test.
	if ( 'page' === $fixture_type ) {
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_name' => $slug ), array( 'ID' => $fixture_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Isolated fixture.
		clean_post_cache( $fixture_id );
	}
	if ( get_post_field( 'post_name', $fixture_id ) !== $slug ) {
		throw new RuntimeException( 'Unexpected fixture slug: ' . esc_html( $slug ) );
	}
}
update_option( 'wp_attachment_pages_enabled', 0 );

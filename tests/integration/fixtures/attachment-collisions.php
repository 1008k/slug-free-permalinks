<?php
/**
 * Attachment slug collision fixtures.
 *
 * @package Slug_Free_Permalinks
 */

foreach ( array( 'sfp-collision', 'sfp-attachment-only', 'sfp-private-collision', 'sfp-page-collision' ) as $slug ) {
	$id = wp_insert_attachment(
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
	if ( is_wp_error( $id ) || ! $id || $slug !== get_post_field( 'post_name', $id ) ) {
		throw new RuntimeException( 'Attachment fixture failed.' );
	}
	update_post_meta( $id, '_wp_attached_file', $slug . '.png' );
}

foreach ( array(
	array( 'sfp-collision', 'post', 'publish', 10105 ),
	array( 'sfp-private-collision', 'post', 'private', 10106 ),
	array( 'sfp-page-collision', 'page', 'publish', 10107 ),
) as $fixture ) {
	list( $slug, $type, $status, $id ) = $fixture;
	$created = wp_insert_post(
		array(
			'import_id'    => $id,
			'post_name'    => $slug,
			'post_title'   => 'SFP collision page',
			'post_content' => 'SFP collision page',
			'post_type'    => $type,
			'post_status'  => $status,
		),
		true
	);
	if ( $id !== $created || $slug !== get_post_field( 'post_name', $id ) ) {
		throw new RuntimeException( 'Post collision fixture failed.' );
	}
}
update_option( 'wp_attachment_pages_enabled', 0 );

<?php
/**
 * Register a custom post type before rewrite rules are generated.
 *
 * @package Slug_Free_Permalinks
 */

add_action(
	'init',
	static function () {
		register_post_type(
			'sfp_book',
			array(
				'public'      => true,
				'has_archive' => true,
				'rewrite'     => array( 'slug' => 'books/archive' ),
				'supports'    => array( 'title', 'editor' ),
			)
		);
	}
);

<?php
/**
 * Register integration fixture content types.
 *
 * @package Slug_Free_Permalinks
 */

add_action(
	'init',
	static function () {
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
	},
	20
);

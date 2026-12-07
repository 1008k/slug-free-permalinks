<?php
/**
 * Plugin Name: Slug-Free Permalinks
 * Plugin URI: https://happas.jp/en/slug-free-permalinks/
 * Description: Use ID-based permalinks for selected post types and taxonomies without managing slugs.
 * Version: 2.0.0-beta
 * Requires at least: 6.4
 * Requires PHP: 8.2
 * Author: Kodo
 * Author URI: https://happas.jp/en/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: slug-free-permalinks
 * Domain Path: /languages
 *
 * @package Slug_Free_Permalinks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides ID-based permalink routing and plugin settings.
 */
final class PTID_Permalink_Plugin {

	private const PLUGIN_VERSION                = '2.0.0-beta';
	private const OPTION_NAME                   = 'ptid_permalink_settings';
	private const REWRITE_MARKER                = 'ptid_route=1';
	private const REWRITE_MARKER_VERSION        = '12';
	private const REWRITE_MARKER_VERSION_OPTION = 'ptid_rewrite_marker_version';
	private const REWRITE_SIGNATURE_OPTION      = 'ptid_rewrite_signature';
	/**
	 * Normalized plugin settings.
	 *
	 * @var array|null
	 */
	private ?array $settings_cache = null;

	/**
	 * Enabled post type names.
	 *
	 * @var array|null
	 */
	private ?array $enabled_post_types_cache = null;

	/**
	 * Enabled taxonomy names.
	 *
	 * @var array|null
	 */
	private ?array $enabled_taxonomies_cache = null;

	/**
	 * Selected permalink structure.
	 *
	 * @var string|null
	 */
	private ?string $permalink_structure_cache = null;

	/**
	 * Whether rewrite rules need to be flushed after registration completes.
	 *
	 * @var bool
	 */
	private bool $rewrite_rules_flush_pending = false;

	/**
	 * Whether the initial rewrite-rule registration has completed.
	 *
	 * @var bool
	 */
	private bool $rewrite_rules_registered = false;

	/**
	 * Cached post type route slugs for the current request.
	 *
	 * @var array
	 */
	private array $post_type_route_slug_cache = array();

	/**
	 * Cached taxonomy route slugs for the current request.
	 *
	 * @var array
	 */
	private array $taxonomy_route_slug_cache = array();

	/**
	 * Registers plugin hooks.
	 */
	public static function bootstrap(): void {
		$instance = new self();
		add_action( 'init', array( $instance, 'register_custom_rewrite_tag' ), 9 );
		add_action( 'permalink_structure_changed', array( $instance, 'enable_custom_verbose_page_rules' ), 10, 0 );
		add_action( 'init', array( $instance, 'register_rewrite_rules' ), 99 );
		add_action( 'registered_post_type', array( $instance, 'refresh_rewrite_rules_after_registration' ), 10, 0 );
		add_action( 'registered_taxonomy', array( $instance, 'refresh_rewrite_rules_after_registration' ), 10, 0 );
		add_action( 'wp_loaded', array( $instance, 'flush_pending_rewrite_rules' ), 999 );
		add_filter( 'post_link', array( $instance, 'filter_permalink' ), 10, 2 );
		add_filter( 'post_type_link', array( $instance, 'filter_permalink' ), 10, 2 );
		add_filter( 'term_link', array( $instance, 'filter_term_link' ), 10, 3 );
		add_filter( 'query_vars', array( $instance, 'register_query_vars' ) );
		add_action( 'parse_request', array( $instance, 'resolve_custom_request' ), 9 );
		add_action( 'parse_request', array( $instance, 'resolve_term_request' ) );
		add_filter( 'pre_handle_404', array( $instance, 'handle_custom_404' ), 10, 2 );
		add_filter( 'post_rewrite_rules', array( $instance, 'add_custom_post_pagination_rules' ) );
		add_filter( 'url_to_postid', array( $instance, 'filter_url_to_postid' ) );
		add_action( 'template_redirect', array( $instance, 'redirect_legacy_permalink' ), 9 );
		add_filter( 'available_permalink_structure_tags', array( $instance, 'add_available_permalink_tag' ) );
		add_action( 'admin_init', array( $instance, 'register_settings' ) );
		add_action( 'admin_init', array( $instance, 'normalize_stored_settings' ) );
		add_action( 'load-options-permalink.php', array( $instance, 'save_permalink_settings' ) );
		add_filter(
			'plugin_action_links_' . plugin_basename( __FILE__ ),
			array( $instance, 'add_settings_link' )
		);
	}

	/**
	 * Registers rewrite rules and flushes them on activation.
	 */
	public static function activate(): void {
		if ( ! get_option( self::OPTION_NAME ) ) {
			add_option( self::OPTION_NAME, self::default_settings() );
		}

		$plugin = new self();
		$plugin->register_rewrite_rules();
		flush_rewrite_rules();
		$plugin->persist_rewrite_state();
	}

	/**
	 * Flushes rewrite rules on deactivation.
	 */
	public static function deactivate(): void {
		flush_rewrite_rules();
	}

	/**
	 * Replaces a post permalink with its configured ID-based form.
	 *
	 * @param string  $post_link Existing post permalink.
	 * @param WP_Post $post      Post object.
	 * @return string Filtered post permalink.
	 */
	public function filter_permalink( string $post_link, $post ): string {

		if ( $post instanceof WP_Post && 'post' === $post->post_type && ! in_array( 'post', $this->get_enabled_post_types(), true ) ) {
			$post_link = str_replace( '%post_type%', 'post', $post_link );
			if ( str_contains( $post_link, '%custom_field%' ) ) {
				$field      = $this->get_settings()['custom_fields']['post'] ?? null;
				$identifier = null === $field ? (string) $post->ID : $this->get_custom_identifier( $post, $field['key'], $field['fallback'] );
				$post_link  = str_replace( '%custom_field%', $identifier, $post_link );
			}
			return $post_link;
		}

		if ( ! $this->is_feature_enabled() ) {
			return $post_link;
		}

		$post_context = $this->get_post_permalink_context( $post );
		if ( null === $post_context ) {
			return $post_link;
		}

		if ( ! in_array( $post_context['post_status'], array( 'publish', 'private' ), true ) ) {
			return $post_link;
		}

		if ( ! in_array( $post_context['post_type'], $this->get_enabled_post_types(), true ) ) {
			return $post_link;
		}

		$route = $this->get_content_route( $post_context['post_type'], false );
		if ( null === $route ) {
			return $post_link;
		}

		$identifier = (string) $post_context['ID'];
		$field      = $this->get_settings()['custom_fields'][ $post_context['post_type'] ] ?? null;
		if ( '%custom_field%' === $route['tag'] && null !== $field && $post instanceof WP_Post ) {
			$identifier = $this->get_custom_identifier( $post, $field['key'], $field['fallback'] );
		} elseif ( '%postname%' === $route['tag'] && $post instanceof WP_Post ) {
			$identifier = $post->post_name;
			if ( '' === $identifier || in_array( $identifier, $this->get_reserved_cpt_identifiers( $post->post_type ), true ) ) {
				return $post_link;
			}
		}

		return $this->build_content_permalink( $route['prefix'] . $identifier . $route['suffix'], $this->get_polylang_home_url_for_post( $post_context['ID'] ) );
	}
	/**
	 * Registers the extension tag for the native permalink editor and rewrite engine.
	 */
	public function register_custom_rewrite_tag(): void {
		add_rewrite_tag( '%post_type%', '(post)', 'post_type=' );
		add_rewrite_tag( '%custom_field%', '([^/]+)', 'ptid_native_identifier=' );
		$this->enable_custom_verbose_page_rules();
	}

	/**
	 * Exposes the custom identifier in WordPress's native tag picker.
	 *
	 * @param array $tags Available permalink structure tags.
	 * @return array Available tags including the custom identifier.
	 */
	public function add_available_permalink_tag( array $tags ): array {
		/* translators: %s: Permalink structure tag. */
		$tags['post_type'] = __( '%s (Post type name, for example post.)', 'slug-free-permalinks' );
		/* translators: %s: Permalink structure tag. */
		$tags['custom_field'] = __( '%s (Value of the custom field configured below.)', 'slug-free-permalinks' );
		return $tags;
	}

	/**
	 * Treats the custom wildcard like native slug tags when selecting page rules.
	 */
	public function enable_custom_verbose_page_rules(): void {
		global $wp_rewrite;
		if ( preg_match( '/^[^%]*%(?:post_type|custom_field)%/', (string) $wp_rewrite->permalink_structure ) ) {
			$wp_rewrite->use_verbose_page_rules = true;
		}
	}

	/**
	 * Validates one URL segment without changing its spelling.
	 *
	 * @param mixed $value Stored value or requested identifier.
	 * @return bool Whether the value is usable.
	 */
	private function is_valid_identifier( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 200
			&& '.' !== $value && '..' !== $value
			&& 1 === preg_match( '/\\A[A-Za-z0-9._~-]+\\z/D', $value );
	}

	/**
	 * Reads a single existing metadata value or returns the configured fallback.
	 *
	 * @param WP_Post $post     Post object.
	 * @param string  $meta_key Metadata key.
	 * @param string  $fallback Fallback mode.
	 * @return string URL identifier.
	 */
	private function get_custom_identifier( WP_Post $post, string $meta_key, string $fallback ): string {
		$values = get_post_meta( $post->ID, $meta_key, false );
		if ( 1 === count( $values ) && $this->is_valid_post_identifier( $values[0], $post->post_type ) ) {
			return $values[0];
		}

		if ( 'slug' === $fallback && $this->is_valid_post_identifier( $post->post_name, $post->post_type ) ) {
			return $post->post_name;
		}

		return (string) $post->ID;
	}

	/**
	 * Rejects identifiers reserved for native archive feeds on slash-based CPT routes.
	 *
	 * @param mixed  $value     Candidate identifier.
	 * @param string $post_type Post type.
	 * @return bool Whether the identifier is available for this route.
	 */
	private function is_valid_post_identifier( $value, string $post_type ): bool {
		if ( ! $this->is_valid_identifier( $value ) ) {
			return false;
		}

		return ! in_array( $value, $this->get_reserved_cpt_identifiers( $post_type ), true );
	}

	/**
	 * Returns native archive feed segments that overlap the custom single route.
	 *
	 * @param string $post_type Post type.
	 * @return array Reserved path segments.
	 */
	private function get_reserved_cpt_identifiers( string $post_type ): array {
		$route  = $this->get_content_route( $post_type, false );
		$object = get_post_type_object( $post_type );
		if ( 'post' === $post_type || null === $route || ! $object || ! $object->has_archive || ! is_array( $object->rewrite ) || '' !== $route['suffix'] ) {
			return array();
		}

		global $wp_rewrite;
		$archive = true === $object->has_archive ? $this->get_post_type_route_slug( $post_type ) : trim( (string) $object->has_archive, '/' );
		$front   = ! empty( $object->rewrite['with_front'] ) ? $wp_rewrite->front : $wp_rewrite->root;
		$archive = trim( $front . $archive, '/' );
		if ( $archive . '/' !== $route['prefix'] ) {
			return array();
		}

		$reserved = array();
		if ( ! empty( $object->rewrite['feeds'] ) ) {
			$reserved = array_merge( array( $wp_rewrite->feed_base ), $wp_rewrite->feeds );
		}
		if ( ! empty( $object->rewrite['pages'] ) ) {
			$reserved[] = $wp_rewrite->pagination_base;
		}
		return array_unique( $reserved );
	}

	/**
	 * Resolves a leaf slug only when it identifies one readable post in the type.
	 *
	 * @param string $identifier Captured URL segment.
	 * @param string $post_type  Registered post type.
	 * @return int Post ID, or zero for missing or ambiguous slugs.
	 */
	private function lookup_post_slug( string $identifier, string $post_type ): int {
		$slug = sanitize_title( $identifier );
		if ( '' === $slug ) {
			return 0;
		}
		$ids = get_posts(
			array(
				'post_type'        => $post_type,
				'post_status'      => array( 'publish', 'private' ),
				'post_name__in'    => array( $slug ),
				'posts_per_page'   => 2,
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);
		if ( 1 !== count( $ids ) || ( 'private' === get_post_status( $ids[0] ) && ! current_user_can( 'read_post', $ids[0] ) ) ) {
			return 0;
		}
		return (int) $ids[0];
	}

	/**
	 * Resolves a leaf slug within a single taxonomy.
	 *
	 * @param string $identifier Captured URL segment.
	 * @param string $taxonomy   Registered taxonomy.
	 * @return int Term ID, or zero for missing or ambiguous slugs.
	 */
	private function lookup_term_slug( string $identifier, string $taxonomy ): int {
		$slug = sanitize_title( $identifier );
		if ( '' === $slug ) {
			return 0;
		}
		$ids = get_terms(
			array(
				'taxonomy'        => $taxonomy,
				'slug'            => $slug,
				'hide_empty'      => false,
				'fields'          => 'ids',
				'number'          => 2,
				'suppress_filter' => true,
			)
		);
		return ! is_wp_error( $ids ) && 1 === count( $ids ) ? (int) $ids[0] : 0;
	}

	/**
	 * Finds a unique identifier owner within a single post type.
	 *
	 * @param string $identifier Requested identifier.
	 * @param string $post_type  Target post type.
	 * @param string $meta_key   Metadata key.
	 * @param string $fallback   Fallback mode.
	 * @return int Post ID, or zero when missing or ambiguous.
	 */
	private function lookup_custom_identifier( string $identifier, string $post_type, string $meta_key, string $fallback ): int {
		if ( '' === $meta_key || ! $this->is_valid_identifier( $identifier ) ) {
			return 0;
		}

		// Never truncate a candidate set and then assume its remaining owner is unique.
		$limit = 100;
		$ids   = get_posts(
			array(
				'post_type'        => $post_type,
				'post_status'      => array( 'publish', 'private' ),
				'meta_key'         => $meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Scoped to a configured identifier route.
				'meta_value'       => $identifier, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Scoped to a configured identifier route.
				'posts_per_page'   => $limit,
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);
		if ( count( $ids ) >= $limit ) {
			return 0;
		}

		// Numeric identifiers can also be a different post's fallback ID.
		if ( ctype_digit( $identifier ) && 0 < (int) $identifier && (string) (int) $identifier === $identifier ) {
			$ids[] = (int) $identifier;
		}

		// Slug lookups must include every candidate, including hierarchical CPTs.
		$slug_ids = get_posts(
			array(
				'post_type'        => $post_type,
				'post_status'      => array( 'publish', 'private' ),
				'post_name__in'    => array( $identifier ),
				'posts_per_page'   => $limit,
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);
		if ( count( $slug_ids ) >= $limit ) {
			return 0;
		}

		$owner = 0;
		foreach ( array_unique( array_merge( $ids, $slug_ids ) ) as $id ) {
			$post = get_post( (int) $id );
			if ( ! ( $post instanceof WP_Post ) || $post_type !== $post->post_type || ! in_array( $post->post_status, array( 'publish', 'private' ), true ) ) {
				continue;
			}

			if ( $identifier !== $this->get_custom_identifier( $post, $meta_key, $fallback ) ) {
				continue;
			}

			if ( 0 !== $owner ) {
				return 0;
			}
			$owner = (int) $post->ID;
		}

		if ( 0 !== $owner ) {
			foreach ( $slug_ids as $id ) {
				if ( (int) $id !== $owner && 0 === strcmp( $identifier, (string) get_post_field( 'post_name', $id, 'raw' ) ) ) {
					return 0;
				}
			}
			if ( 'private' === get_post_status( $owner ) && ! current_user_can( 'read_post', $owner ) ) {
				return 0;
			}
		}

		return $owner;
	}

	/**
	 * Replaces a term permalink with its configured ID-based form.
	 *
	 * @param string  $term_link Existing term permalink.
	 * @param WP_Term $term      Term object.
	 * @param string  $taxonomy  Taxonomy name.
	 * @return string Filtered term permalink.
	 */
	public function filter_term_link( string $term_link, WP_Term $term, string $taxonomy ): string {

		if ( ! $this->is_feature_enabled() ) {
			return $term_link;
		}
		if ( ! in_array( $taxonomy, $this->get_enabled_taxonomies(), true ) ) {
			return $term_link;
		}

		$route = $this->get_content_route( $taxonomy, true );
		if ( null === $route ) {
			return $term_link;
		}
		$field      = $this->get_settings()['term_fields'][ $taxonomy ] ?? null;
		$identifier = match ( $route['tag'] ) {
			'%term_slug%' => $term->slug,
			'%custom_field%' => null === $field ? (string) $term->term_id : $this->get_term_identifier( $term, $field ),
			default => (string) $term->term_id,
		};

		return $this->build_content_permalink(
			$route['prefix'] . $identifier . $route['suffix'],
			$this->get_polylang_home_url_for_term( $term->term_id )
		);
	}

	/**
	 * Returns an existing term meta value or its configured fallback.
	 *
	 * @param WP_Term $term  Term object.
	 * @param array   $field Identifier configuration.
	 * @return string Identifier.
	 */
	private function get_term_identifier( WP_Term $term, array $field ): string {
		$values = get_term_meta( $term->term_id, $field['key'], false );
		if ( 1 === count( $values ) && $this->is_valid_identifier( $values[0] ) ) {
			return $values[0];
		}
		if ( 'slug' === $field['fallback'] && $this->is_valid_identifier( $term->slug ) ) {
			return $term->slug;
		}
		return (string) $term->term_id;
	}

	/**
	 * Finds a unique term identifier within the configured taxonomy.
	 *
	 * @param string $identifier Requested identifier.
	 * @param string $taxonomy   Taxonomy name.
	 * @param array  $field      Identifier configuration.
	 * @return int Resolved term ID.
	 */
	private function lookup_term_identifier( string $identifier, string $taxonomy, array $field ): int {
		if ( ! $this->is_valid_identifier( $identifier ) ) {
			return 0;
		}
		$limit = 100;
		$args  = array(
			'taxonomy'        => $taxonomy,
			'hide_empty'      => false,
			'fields'          => 'ids',
			'number'          => $limit,
			'suppress_filter' => true,
		);
		$ids   = get_terms(
			array_merge(
				$args,
				array(
					'meta_key'   => $field['key'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Scoped identifier lookup.
					'meta_value' => $identifier, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Scoped identifier lookup.
				)
			)
		);
		$slugs = get_terms( array_merge( $args, array( 'slug' => $identifier ) ) );
		if ( is_wp_error( $ids ) || is_wp_error( $slugs ) || count( $ids ) >= $limit || count( $slugs ) >= $limit ) {
			return 0;
		}
		if ( ctype_digit( $identifier ) && 0 < (int) $identifier && (string) (int) $identifier === $identifier ) {
			$ids[] = (int) $identifier;
		}
		$owner = 0;
		foreach ( array_unique( array_merge( $ids, $slugs ) ) as $id ) {
			$term = get_term( (int) $id, $taxonomy );
			if ( ! ( $term instanceof WP_Term ) || $identifier !== $this->get_term_identifier( $term, $field ) ) {
				continue;
			}
			if ( 0 !== $owner ) {
				return 0;
			}
			$owner = (int) $term->term_id;
		}
		return $owner;
	}

	/**
	 * Registers ID-based rewrite rules for enabled content types.
	 */
	public function register_rewrite_rules(): void {
		$structure  = $this->get_permalink_structure();
		$post_types = $this->get_enabled_post_types();
		$taxonomies = $this->get_enabled_taxonomies();
		$enabled    = array() !== $post_types || array() !== $taxonomies;
		$signature  = $this->build_rewrite_signature( $structure, $post_types, $taxonomies, $enabled );

		$this->register_rewrite_rules_for( $post_types, $taxonomies, $enabled );
		$this->rewrite_rules_registered = true;

		$this->rewrite_rules_flush_pending = (string) get_option( self::REWRITE_SIGNATURE_OPTION, '' ) !== $signature
			|| self::REWRITE_MARKER_VERSION !== (string) get_option( self::REWRITE_MARKER_VERSION_OPTION, '' );
	}

	/**
	 * Refreshes rewrite rules after a post type or taxonomy is registered.
	 */
	public function refresh_rewrite_rules_after_registration(): void {
		$this->settings_cache             = null;
		$this->enabled_post_types_cache   = null;
		$this->enabled_taxonomies_cache   = null;
		$this->permalink_structure_cache  = null;
		$this->post_type_route_slug_cache = array();
		$this->taxonomy_route_slug_cache  = array();

		if ( ! $this->rewrite_rules_registered ) {
			return;
		}

		$this->register_rewrite_rules();
	}

	/**
	 * Flushes rewrite rules once when registration changed the persisted set.
	 */
	public function flush_pending_rewrite_rules(): void {
		if ( ! $this->rewrite_rules_flush_pending ) {
			return;
		}

		$this->rewrite_rules_flush_pending = false;
		flush_rewrite_rules( false );
		$this->persist_rewrite_state();
	}

	/**
	 * Registers the taxonomy query variable used by ID-based rules.
	 *
	 * @param array $query_vars Existing public query variables.
	 * @return array Filtered public query variables.
	 */
	public function register_query_vars( array $query_vars ): array {
		$query_vars[] = 'ptid_taxonomy';
		$query_vars[] = 'ptid_term_id';
		$query_vars[] = 'ptid_term_identifier';
		$query_vars[] = 'ptid_route';
		$query_vars[] = 'ptid_identifier';
		$query_vars[] = 'ptid_native_identifier';

		return $query_vars;
	}

	/**
	 * Resolves only a matched custom rewrite, not arbitrary query parameters.
	 *
	 * @param WP $wp Current WordPress request.
	 */
	public function resolve_custom_request( WP $wp ): void {
		$matched = array();
		parse_str( (string) $wp->matched_query, $matched );
		$native = isset( $matched['ptid_native_identifier'] );

		if ( ! $native && ( empty( $matched['ptid_route'] ) || ! isset( $matched['ptid_identifier'], $matched['post_type'] ) ) ) {
			return;
		}

		$type = $native ? 'post' : (string) $matched['post_type'];
		$id   = $this->resolve_matched_identifier( $matched, $wp->request );

		// Do not permit request parameters to override the resolved object.
		foreach ( array( 'name', 'pagename', 'page_id', 'attachment', 'attachment_id', 'taxonomy', 'term', 'ptid_taxonomy', 'ptid_term_id', 'error', 'year', 'monthnum', 'day', 'hour', 'minute', 'second', 'category_name', 'cat', 'tag', 'tag_id', 'author', 'author_name' ) as $var ) {
			unset( $wp->query_vars[ $var ] );
		}
		foreach ( array( 'feed', 'embed', 'tb', 'page', 'cpage' ) as $endpoint ) {
			if ( isset( $matched[ $endpoint ] ) ) {
				$wp->query_vars[ $endpoint ] = $matched[ $endpoint ];
			} else {
				unset( $wp->query_vars[ $endpoint ] );
			}
		}
		$wp->query_vars['post_type'] = $type;
		$wp->query_vars['p']         = $id;
		if ( ! $id ) {
			$wp->query_vars['post__in']              = array( 0 );
			$wp->query_vars['ptid_custom_not_found'] = true;
		}
	}

	/**
	 * Resolves a matched identifier and verifies its canonical path.
	 *
	 * @param array  $matched Matched rewrite variables.
	 * @param string $request Path relative to site home.
	 * @return int Resolved post ID.
	 */
	private function resolve_matched_identifier( array $matched, string $request ): int {
		$native = isset( $matched['ptid_native_identifier'] );
		if ( $native && in_array( 'post', $this->get_enabled_post_types(), true ) ) {
			return 0;
		}
		if ( ! $native && ( empty( $matched['ptid_route'] ) || ! isset( $matched['ptid_identifier'], $matched['post_type'] ) ) ) {
			return 0;
		}

		$type       = $native ? 'post' : (string) $matched['post_type'];
		$identifier = (string) ( $native ? $matched['ptid_native_identifier'] : $matched['ptid_identifier'] );
		$field      = $this->get_settings()['custom_fields'][ $type ] ?? null;
		$route      = $native ? null : $this->get_content_route( $type, false );
		if ( ! $native && ! in_array( $type, $this->get_enabled_post_types(), true ) ) {
			return 0;
		}
		if ( ! $native && ! in_array( $route['tag'] ?? '', array( '%postname%', '%custom_field%' ), true ) ) {
			return 0;
		}
		$id = '%postname%' === ( $route['tag'] ?? '' )
			? $this->lookup_post_slug( $identifier, $type )
			: ( null === $field ? 0 : $this->lookup_custom_identifier( $identifier, $type, $field['key'], $field['fallback'] ) );
		if ( $native && null === $field && ctype_digit( $identifier ) && 0 < (int) $identifier && (string) (int) $identifier === $identifier ) {
			$post = get_post( (int) $identifier );
			if ( $post instanceof WP_Post && 'post' === $post->post_type && ( 'publish' === $post->post_status || ( 'private' === $post->post_status && current_user_can( 'read_post', $post->ID ) ) ) ) {
				$id = $post->ID;
			}
		}

		if ( $id ) {
			$path = (string) wp_parse_url( get_permalink( $id ), PHP_URL_PATH );
			$home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
			if ( '' !== $home && str_starts_with( $path, $home . '/' ) ) {
				$path = substr( $path, strlen( $home ) );
			}
			if ( ! $this->matches_custom_request_path( rawurldecode( trim( $path, '/' ) ), rawurldecode( trim( $request, '/' ) ), $matched ) ) {
				$id = 0;
			}
		}

		return $id;
	}

	/**
	 * Complements native pagination rules for structures using the custom tag.
	 *
	 * @param array $rules Post rewrite rules.
	 * @return array Updated rules.
	 */
	public function add_custom_post_pagination_rules( array $rules ): array {
		$structure = (string) get_option( 'permalink_structure', '' );
		if ( false === strpos( $structure, '%custom_field%' ) ) {
			return $rules;
		}

		// Core may reset the flag while saving permalink or taxonomy bases.
		$this->enable_custom_verbose_page_rules();
		$tag_count = preg_match_all( '/%.+?%/', $structure );

		// Core already generated a post pagination rule for the complete structure.
		foreach ( $rules as $query ) {
			if ( false !== strpos( $query, 'ptid_native_identifier=' ) && str_ends_with( $query, '&page=$matches[' . ( $tag_count + 1 ) . ']' ) ) {
				return $rules;
			}
		}

		$updated = array();
		foreach ( $rules as $regex => $query ) {
			if ( false !== strpos( $query, 'ptid_native_identifier=' )
				&& preg_match( '/\?(?:[a-zA-Z0-9_]+=\$matches\[[0-9]+\]&)*[a-zA-Z0-9_]+=\$matches\[[0-9]+\]$/D', $query )
				&& preg_match( '#\\A(.+)/\\?\\$\\z#', $regex, $base )
				&& 0 === ( $tag_count - preg_match_all( '/\\$matches\\[([0-9]+)\\]/', $query, $indices ) )
			) {
				$next_index = max( array_map( 'intval', $indices[1] ) ) + 1;

				$updated[ $base[1] . '/([0-9]+)/?$' ] = $query . '&page=$matches[' . $next_index . ']';
			}
			$updated[ $regex ] = $query;
		}

		return $updated;
	}


	/**
	 * Resolves verified custom permalinks for core consumers such as oEmbed.
	 *
	 * @param string $url Input URL.
	 * @return string Original URL or equivalent native post query URL.
	 */
	public function filter_url_to_postid( string $url ): string {
		$settings = $this->get_settings();
		if ( array() === $settings['custom_fields'] && empty( $settings['post_structures'] ) && ! str_contains( (string) get_option( 'permalink_structure' ), '%custom_field%' ) ) {
			return $url;
		}

		$home  = wp_parse_url( home_url( '/' ) );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! is_array( $home ) || empty( $parts['host'] ) || strtolower( $parts['host'] ) !== strtolower( $home['host'] ?? '' ) || ( $parts['port'] ?? null ) !== ( $home['port'] ?? null ) ) {
			return $url;
		}
		$path = trim( $parts['path'] ?? '', '/' );
		$base = trim( $home['path'] ?? '', '/' );
		if ( '' !== $base ) {
			if ( ! str_starts_with( $path, $base . '/' ) ) {
				return $url;
			}
			$path = substr( $path, strlen( $base ) + 1 );
		}
		if ( '' === $path ) {
			return $url;
		}

		global $wp_rewrite;
		foreach ( (array) $wp_rewrite->wp_rewrite_rules() as $regex => $query ) {
			if ( 1 !== preg_match( '#^' . str_replace( '#', '\\#', $regex ) . '#', $path, $matches ) ) {
				continue;
			}
			if ( $wp_rewrite->use_verbose_page_rules && preg_match( '/pagename=\$matches\[([0-9]+)\]/', $query, $varmatch ) ) {
				$page = get_page_by_path( $matches[ $varmatch[1] ] );
				if ( ! $page ) {
					continue;
				}
				$status = get_post_status_object( $page->post_status );
				if ( ! $status->public && ! $status->protected && ! $status->private && $status->exclude_from_search ) {
					continue;
				}
			}
			if ( ! str_contains( $query, 'ptid_identifier=' ) && ! str_contains( $query, 'ptid_native_identifier=' ) ) {
				break;
			}
			$query = preg_replace( '/^.+?\\?/', '', $query );
			parse_str( WP_MatchesMapRegex::apply( $query, $matches ), $vars );
			$id = $this->resolve_matched_identifier( $vars, $path );
			return $id ? add_query_arg( 'p', $id, home_url( '/' ) ) : '';
		}

		return $url;
	}

	/**
	 * Checks the canonical path and core-recognized single post endpoints.
	 *
	 * @param string $canonical Canonical relative path.
	 * @param string $request Requested relative path.
	 * @param array  $vars Matched rewrite variables.
	 * @return bool Whether the path belongs to the resolved post.
	 */
	private function matches_custom_request_path( string $canonical, string $request, array $vars ): bool {
		if ( $canonical === $request ) {
			return true;
		}

		global $wp_rewrite;
		if ( ! empty( $vars['feed'] ) && in_array( $vars['feed'], array_merge( array( 'feed' ), $wp_rewrite->feeds ), true ) ) {
			$feed_base = trim( $wp_rewrite->feed_base, '/' );
			if ( in_array( $request, array( $canonical . '/' . $feed_base, $canonical . '/' . $feed_base . '/' . $vars['feed'], $canonical . '/' . $vars['feed'] ), true ) ) {
				return true;
			}
		}

		return ( ! empty( $vars['paged'] ) && $request === $canonical . '/' . $wp_rewrite->pagination_base . '/' . absint( $vars['paged'] ) )
			|| ( ! empty( $vars['embed'] ) && $request === $canonical . '/embed' )
			|| ( ! empty( $vars['tb'] ) && $request === $canonical . '/trackback' )
			|| ( ! empty( $vars['page'] ) && 1 < absint( $vars['page'] ) && $request === $canonical . '/' . absint( $vars['page'] ) )
			|| ( ! empty( $vars['cpage'] ) && $request === $canonical . '/' . $wp_rewrite->comments_pagination_base . '-' . absint( $vars['cpage'] ) );
	}

	/**
	 * Forces ambiguous or invalid custom routes to return 404.
	 *
	 * @param mixed    $preempt Existing preemption.
	 * @param WP_Query $query   Main query.
	 * @return mixed
	 */
	public function handle_custom_404( $preempt, WP_Query $query ) {
		if ( ! $query->get( 'ptid_custom_not_found' ) ) {
			return $preempt;
		}
		$query->set_404();
		status_header( 404 );
		nocache_headers();
		remove_action( 'template_redirect', 'redirect_canonical' );
		remove_action( 'template_redirect', 'wp_old_slug_redirect' );
		return true;
	}

	/**
	 * Resolves an ID-based taxonomy request to its term query variable.
	 *
	 * @param WP $wp Current WordPress request object.
	 */
	public function resolve_term_request( WP $wp ): void {
		if ( ! $this->is_feature_enabled() ) {
			return;
		}

		$matched = array();
		parse_str( (string) $wp->matched_query, $matched );
		if ( empty( $matched['ptid_route'] ) || ! isset( $matched['ptid_taxonomy'] ) ) {
			return;
		}
		$custom   = isset( $matched['ptid_term_identifier'] );
		$taxonomy = sanitize_key( (string) $matched['ptid_taxonomy'] );
		$term_id  = absint( $matched['ptid_term_id'] ?? 0 );
		if ( ! in_array( $taxonomy, $this->get_enabled_taxonomies(), true ) ) {
			return;
		}

		if ( $custom ) {
			$field      = $this->get_settings()['term_fields'][ $taxonomy ] ?? null;
			$route      = $this->get_content_route( $taxonomy, true );
			$identifier = (string) $matched['ptid_term_identifier'];
			$term_id    = '%term_slug%' === ( $route['tag'] ?? '' )
				? $this->lookup_term_slug( $identifier, $taxonomy )
				: ( null === $field ? 0 : $this->lookup_term_identifier( $identifier, $taxonomy, $field ) );
			if ( ! $term_id ) {
				$wp->query_vars['post__in']              = array( 0 );
				$wp->query_vars['ptid_custom_not_found'] = true;
				return;
			}
		}

		if ( '' === $taxonomy || 1 > $term_id ) {
			return;
		}

		$term = get_term( $term_id, $taxonomy );
		if ( ! ( $term instanceof WP_Term ) || is_wp_error( $term ) ) {
			return;
		}

		$url  = get_term_link( $term );
		$home = trim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
		$path = is_wp_error( $url ) ? '' : trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		if ( '' !== $home && str_starts_with( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) + 1 );
		}
		if ( '' === $path || ! $this->matches_custom_request_path( rawurldecode( $path ), rawurldecode( trim( $wp->request, '/' ) ), $matched ) ) {
			$wp->query_vars['post__in']              = array( 0 );
			$wp->query_vars['ptid_custom_not_found'] = true;
			return;
		}
		foreach ( array( 'p', 'name', 'post_type', 'pagename', 'page_id', 'attachment', 'attachment_id', 'cat', 'category_name', 'tag', 'tag_id', 'author', 'author_name', 'year', 'monthnum', 'day', 'error' ) as $var ) {
			unset( $wp->query_vars[ $var ] );
		}
		foreach ( get_taxonomies( array(), 'objects' ) as $object ) {
			if ( is_string( $object->query_var ) ) {
				unset( $wp->query_vars[ $object->query_var ] );
			}
		}
		foreach ( array( 'feed', 'paged' ) as $endpoint ) {
			if ( isset( $matched[ $endpoint ] ) ) {
				$wp->query_vars[ $endpoint ] = $matched[ $endpoint ];
			}
		}
		$wp->query_vars['taxonomy'] = $taxonomy;
		$wp->query_vars['term']     = $term->slug;

		$taxonomy_object = get_taxonomy( $taxonomy );
		if ( $taxonomy_object && is_string( $taxonomy_object->query_var ) && '' !== $taxonomy_object->query_var ) {
			$wp->query_vars[ $taxonomy_object->query_var ] = $term->slug;
		}
	}

	/**
	 * Registers the plugin setting and its sanitizer.
	 */
	public function register_settings(): void {
		add_settings_section(
			'ptid_permalink_settings',
			__( 'Slug-Free Permalinks', 'slug-free-permalinks' ),
			array( $this, 'render_settings_page' ),
			'permalink'
		);
	}

	/**
	 * Saves plugin settings from the native permalink form.
	 */
	public function save_permalink_settings(): void {
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_POST[ self::OPTION_NAME ] ) ) {
			return;
		}

		check_admin_referer( 'update-permalink' );

		// All fields are validated against the registered content types in sanitize_settings().
		$input = wp_unslash( $_POST[ self::OPTION_NAME ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! is_array( $input ) ) {
			return;
		}

		$this->store_settings( $this->sanitize_settings( $input ) );
	}

	/**
	 * Normalizes stored settings during an administrative request.
	 */
	public function normalize_stored_settings(): void {

		$settings = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $settings ) ) {
			return;
		}

		$normalized = $this->normalize_settings( $settings );
		$conflicts  = $this->get_route_slug_conflicts( $normalized['post_types'], $normalized['taxonomies'] );
		if ( array() !== $conflicts ) {
			$this->add_route_slug_conflict_errors( $conflicts, true );
			$normalized = $this->remove_route_slug_conflicts( $normalized, $conflicts );
		}

		$migrating = in_array( 'post', $normalized['post_types'], true );
		if ( $migrating ) {
			global $wp_rewrite;
			$structure = $this->get_legacy_post_structure( $normalized['structure'] );
			$wp_rewrite->set_permalink_structure( $structure );
			if ( 0 !== strcmp( $structure, (string) get_option( 'permalink_structure' ) ) ) {
				return;
			}
			$normalized['post_types'] = array_values( array_diff( $normalized['post_types'], array( 'post' ) ) );
		}

		if ( $settings !== $normalized ) {
			$this->store_settings( $normalized );
		}

		if ( $migrating ) {
			// Rebuild on the next request, when other content types use the new WordPress front.
			delete_option( self::REWRITE_SIGNATURE_OPTION );
		}
	}

	/**
	 * Persists settings before refreshing request-local state and rewrite rules.
	 *
	 * @param array $settings Validated settings.
	 */
	private function store_settings( array $settings ): void {
		if ( get_option( self::OPTION_NAME ) === $settings ) {
			return;
		}

		if ( ! update_option( self::OPTION_NAME, $settings ) ) {
			add_settings_error( self::OPTION_NAME, 'ptid_save_failed', __( 'Could not save permalink settings.', 'slug-free-permalinks' ) );
			return;
		}

		$this->prime_settings_cache( $settings );
		$this->register_rewrite_rules();
		$this->flush_pending_rewrite_rules();
	}

	/**
	 * Adds a settings link to the Plugins screen.
	 *
	 * @param array $links Existing plugin action links.
	 * @return array Filtered plugin action links.
	 */
	public function add_settings_link( array $links ): array {
		$url = admin_url( 'options-permalink.php' );
		array_unshift(
			$links,
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'slug-free-permalinks' ) . '</a>'
		);

		return $links;
	}

	/**
	 * Sanitizes submitted plugin settings.
	 *
	 * @param mixed $input Submitted setting value.
	 * @return array Sanitized settings.
	 */
	public function sanitize_settings( $input ): array {
		$previous = $this->get_settings();
		if ( ! is_array( $input ) ) {
			return $previous;
		}

		foreach ( array( 'custom_fields', 'term_fields' ) as $field_group ) {
			if ( isset( $input[ $field_group ] ) && ! is_array( $input[ $field_group ] ) ) {
				return $previous;
			}
		}

		// Structure input is authoritative for each content group.
		$input['structure'] = $previous['structure'];
		foreach ( array(
			'post_structures' => false,
			'term_structures' => true,
		) as $group => $taxonomy ) {
			$types  = $taxonomy ? 'taxonomies' : 'post_types';
			$fields = $taxonomy ? 'term_fields' : 'custom_fields';
			if ( ! isset( $input[ $group ] ) || ! is_array( $input[ $group ] ) ) {
				$input[ $group ]  = $previous[ $group ] ?? array();
				$input[ $types ]  = $previous[ $types ];
				$input[ $fields ] = $taxonomy ? ( $previous[ $fields ] ?? array() ) : array_merge( $previous[ $fields ], $input[ $fields ] ?? array() );
				continue;
			}
			$objects         = $taxonomy ? $this->get_available_taxonomies() : $this->get_available_post_types();
			$input[ $types ] = array();
			foreach ( $objects as $name => $object ) {
				if ( ! $taxonomy && 'post' === $name ) {
					continue;
				}
				$value = $input[ $group ][ $name ] ?? '';
				if ( '' === $value ) {
					unset( $input[ $fields ][ $name ] );
					continue;
				}
				$route = is_string( $value ) ? $this->compile_content_structure( $value, $name, $taxonomy ) : null;
				if ( null === $route ) {
					add_settings_error( self::OPTION_NAME, 'ptid_invalid_structure', __( 'Enter a valid permalink structure containing one identifier tag and a fixed prefix.', 'slug-free-permalinks' ) );
					return $previous;
				}
				if ( '%custom_field%' === $route['tag'] ) {
					if ( ! isset( $this->normalize_custom_fields( $input[ $fields ] ?? array(), array( $name ) )[ $name ] ) ) {
						add_settings_error( self::OPTION_NAME, 'ptid_invalid_meta_key', __( 'Enter a valid custom field name for each selected custom field identifier.', 'slug-free-permalinks' ) );
						return $previous;
					}
				} else {
					unset( $input[ $fields ][ $name ] );
				}
				$input[ $types ][] = $name;
			}
		}
		$settings               = $this->normalize_settings( $input );
		$settings['post_types'] = array_values( array_diff( $settings['post_types'], array( 'post' ) ) );
		// Keep the old route if the automatic migration could not be persisted.
		if ( in_array( 'post', $previous['post_types'], true ) ) {
			return $previous;
		}

		$native_key = $input['custom_fields']['post']['key'] ?? '';
		if ( '' !== $native_key && ! isset( $settings['custom_fields']['post'] ) ) {
			add_settings_error( self::OPTION_NAME, 'ptid_invalid_meta_key', __( 'Enter a valid custom field name for each selected custom field identifier.', 'slug-free-permalinks' ) );
			return $previous;
		}

		$routes = array();
		$native = $this->compile_content_structure( (string) get_option( 'permalink_structure' ), 'post', false );
		if ( null !== $native ) {
			$routes[] = $native;
		}
		foreach ( array(
			'post_structures' => false,
			'term_structures' => true,
		) as $group => $taxonomy ) {
			foreach ( $settings[ $group ] ?? array() as $name => $value ) {
				$route = $this->compile_content_structure( $value, $name, $taxonomy );
				foreach ( $routes as $other ) {
					// Conservatively reject routes with overlapping literal prefixes and suffixes.
					$prefix_overlap = str_starts_with( $route['prefix'], $other['prefix'] ) || str_starts_with( $other['prefix'], $route['prefix'] );
					$suffix_overlap = str_ends_with( $route['suffix'], $other['suffix'] ) || str_ends_with( $other['suffix'], $route['suffix'] );
					if ( $prefix_overlap && $suffix_overlap ) {
						add_settings_error( self::OPTION_NAME, 'ptid_structure_conflict', __( 'Two content types use conflicting permalink structures.', 'slug-free-permalinks' ) );
						return $previous;
					}
				}
				$routes[] = $route;
			}
		}

		$conflicts = $this->get_route_slug_conflicts( $settings['post_types'], $settings['taxonomies'] );

		if ( array() !== $conflicts ) {
			$this->add_route_slug_conflict_errors( $conflicts );
			return $previous;
		}

		return $settings;
	}

	/**
	 * Renders the plugin settings page.
	 */
	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings   = $this->get_settings();
		$post_types = $this->get_available_post_types();
		unset( $post_types['post'] );
		$taxonomies             = $this->get_available_taxonomies();
		$custom_targets_enabled = array() !== array_diff( $settings['post_types'], array( 'post' ) ) || array() !== $settings['taxonomies'];
		$content_groups         = array(
			'post_types' => $post_types,
			'taxonomies' => $taxonomies,
		);
		?>
		<p><?php echo esc_html__( 'Regular posts use the WordPress permalink structure above. Leave a content structure empty to keep its default URL.', 'slug-free-permalinks' ); ?></p>
		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row"><?php /* translators: %s: Literal permalink tag. */ printf( esc_html__( 'Custom field (%s)', 'slug-free-permalinks' ), '<code>%custom_field%</code>' ); ?></th>
					<td>
						<p class="description">
							<?php
							/* translators: %s: Literal WordPress rewrite tag. */
							printf( esc_html__( 'Use %s in the custom structure above to insert the value of the field named below. Choose a field whose values may be publicly visible in URLs.', 'slug-free-permalinks' ), '<code>%custom_field%</code>' );
							?>
						</p>
						<?php $native_field = $settings['custom_fields']['post'] ?? array(); ?>
						<p><label for="ptid-native-key"><?php esc_html_e( 'Custom field name', 'slug-free-permalinks' ); ?></label><br />
						<input type="text" id="ptid-native-key" name="<?php echo esc_attr( self::OPTION_NAME . '[custom_fields][post][key]' ); ?>" value="<?php echo esc_attr( $native_field['key'] ?? '' ); ?>" class="regular-text" /></p>
						<p><label for="ptid-native-fallback"><?php esc_html_e( 'Fallback identifier', 'slug-free-permalinks' ); ?></label><br />
						<select id="ptid-native-fallback" name="<?php echo esc_attr( self::OPTION_NAME . '[custom_fields][post][fallback]' ); ?>">
							<option value="id" <?php selected( $native_field['fallback'] ?? 'id', 'id' ); ?>><?php esc_html_e( 'ID', 'slug-free-permalinks' ); ?></option>
							<option value="slug" <?php selected( $native_field['fallback'] ?? 'id', 'slug' ); ?>><?php esc_html_e( 'Slug', 'slug-free-permalinks' ); ?></option>
						</select></p>
					</td>
				</tr>
				<?php foreach ( $content_groups as $group => $objects ) : ?>
					<?php if ( array() === $objects ) : ?>
						<?php continue; ?>
					<?php endif; ?>
					<tr>
						<th scope="row"><?php echo 'post_types' === $group ? esc_html__( 'Custom post types', 'slug-free-permalinks' ) : esc_html__( 'Taxonomies', 'slug-free-permalinks' ); ?></th>
						<td>
							<?php
							$is_taxonomy = 'taxonomies' === $group;
							$structures  = $is_taxonomy ? 'term_structures' : 'post_structures';
							$fields      = $is_taxonomy ? 'term_fields' : 'custom_fields';
							?>
							<p class="description"><code><?php echo esc_html( $is_taxonomy ? '%taxonomy% %term_id% %term_slug% %custom_field%' : '%post_type% %post_id% %postname% %custom_field%' ); ?></code></p>
							<?php foreach ( $objects as $name => $object ) : ?>
								<?php
								$field = $settings[ $fields ][ $name ] ?? array();
								$value = '';
								if ( in_array( $name, $settings[ $group ], true ) ) {
									$route = $this->get_content_route( $name, $is_taxonomy );
									if ( null !== $route ) {
										$value = $settings[ $structures ][ $name ] ?? ( '/' . $route['prefix'] . $route['tag'] . $route['suffix'] );
									}
								}
								$id = 'ptid-' . $group . '-' . $name;
								?>
								<p>
									<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $object->labels->singular_name . ' (' . $name . ')' ); ?></label><br />
									<input type="text" class="regular-text code" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::OPTION_NAME . '[' . $structures . '][' . $name . ']' ); ?>" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php esc_attr_e( 'Default', 'slug-free-permalinks' ); ?>" />
								</p>
								<details <?php echo str_contains( $value, '%custom_field%' ) ? 'open' : ''; ?>>
									<summary><?php esc_html_e( 'Custom field settings', 'slug-free-permalinks' ); ?></summary>
									<p>
										<label for="<?php echo esc_attr( $id . '-key' ); ?>"><?php esc_html_e( 'Custom field name', 'slug-free-permalinks' ); ?></label><br />
										<input type="text" class="regular-text" id="<?php echo esc_attr( $id . '-key' ); ?>" name="<?php echo esc_attr( self::OPTION_NAME . '[' . $fields . '][' . $name . '][key]' ); ?>" value="<?php echo esc_attr( $field['key'] ?? '' ); ?>" />
									</p>
									<p>
										<label for="<?php echo esc_attr( $id . '-fallback' ); ?>"><?php esc_html_e( 'Fallback identifier', 'slug-free-permalinks' ); ?></label><br />
										<select id="<?php echo esc_attr( $id . '-fallback' ); ?>" name="<?php echo esc_attr( self::OPTION_NAME . '[' . $fields . '][' . $name . '][fallback]' ); ?>">
											<option value="id" <?php selected( $field['fallback'] ?? 'id', 'id' ); ?>><?php esc_html_e( 'ID', 'slug-free-permalinks' ); ?></option>
											<option value="slug" <?php selected( $field['fallback'] ?? 'id', 'slug' ); ?>><?php esc_html_e( 'Slug', 'slug-free-permalinks' ); ?></option>
										</select>
									</p>
								</details>
							<?php endforeach; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				<tr>
					<th scope="row"><?php echo esc_html__( 'Redirect legacy permalinks', 'slug-free-permalinks' ); ?></th>
					<td>
						<label>
							<input
								name="<?php echo esc_attr( self::OPTION_NAME ); ?>[redirect_legacy]"
								type="checkbox"
								value="1"
							<?php checked( ! empty( $settings['redirect_legacy'] ) ); ?>
							/>
						<?php echo esc_html__( 'Redirect legacy permalinks', 'slug-free-permalinks' ); ?>
						</label>
					</td>
				</tr>
			</tbody>
		</table>

		<?php if ( $custom_targets_enabled ) : ?>
			<p class="description"><?php echo esc_html__( 'Custom post types and taxonomies are not controlled by the regular WordPress post permalink setting. Check their rewrite settings before deactivating the plugin.', 'slug-free-permalinks' ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Returns the native equivalent of the existing regular post route.
	 *
	 * @param string $structure Legacy ID format.
	 * @return string Native permalink structure.
	 */
	private function get_legacy_post_structure( string $structure ): string {
		$separator = 'hyphen' === $structure ? '-' : '/';
		return '/' . user_trailingslashit( '%post_type%' . $separator . '%post_id%', 'single' );
	}

	/**
	 * Redirects a resolved legacy permalink to its ID-based permalink.
	 */
	public function redirect_legacy_permalink(): void {
		if (
		is_admin()
		|| ! $this->is_feature_enabled()
		|| ! $this->should_redirect_legacy_requests()
		|| is_feed()
		|| is_preview()
		|| is_embed()
		|| is_trackback()
		|| get_query_var( 'page' ) > 1
		|| get_query_var( 'cpage' ) > 0
		|| headers_sent()
		) {
			return;
		}

		$target_url = '';

		if ( is_404() ) {
			if ( get_query_var( 'ptid_custom_not_found' ) ) {
				return;
			}
			$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
			if ( ! in_array( $method, array( 'get', 'head' ), true ) ) {
				return;
			}

			$target_url = $this->get_previous_format_target( $this->get_current_request_url() );
		} elseif ( is_singular() ) {
			$post = get_queried_object();

			if ( ! ( $post instanceof WP_Post ) ) {
				return;
			}

			if ( ! in_array( $post->post_type, $this->get_enabled_post_types(), true ) ) {
				return;
			}

			if ( ! in_array( $post->post_status, array( 'publish', 'private' ), true ) ) {
				return;
			}

			$target_url = get_permalink( $post );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();

			if ( ! ( $term instanceof WP_Term ) ) {
				return;
			}

			if ( ! in_array( $term->taxonomy, $this->get_enabled_taxonomies(), true ) ) {
				return;
			}

			$term_link = get_term_link( $term );
			if ( is_wp_error( $term_link ) ) {
				return;
			}

			$target_url = $term_link;
		} else {
			return;
		}

		if ( ! is_string( $target_url ) || '' === $target_url ) {
			return;
		}

		$current_url  = $this->get_current_request_url();
		$redirect_url = $this->append_current_query_args( $target_url, $current_url );

		if ( '' === $current_url || ! $this->should_redirect_to_target( $current_url, $redirect_url ) ) {
			return;
		}

		if ( wp_safe_redirect( $redirect_url, 301, 'Post Type ID Permalink' ) ) {
			exit;
		}
	}

	/**
	 * Finds an accessible target for an exact previous-format ID path.
	 *
	 * @param string $current_url Request URL.
	 * @return string Canonical target or an empty string.
	 */
	private function get_previous_format_target( string $current_url ): string {
		if ( ! $this->should_redirect_legacy_requests() ) {
			return '';
		}

		$path      = trim( (string) wp_parse_url( $current_url, PHP_URL_PATH ), '/' );
		$home_path = trim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
		if ( '' !== $home_path ) {
			if ( 0 !== strpos( $path, $home_path . '/' ) ) {
				return '';
			}
			$path = substr( $path, strlen( $home_path ) + 1 );
		}

		$separator      = 'hyphen' === $this->get_permalink_structure() ? '/' : '-';
		$custom_targets = $this->get_previous_custom_format_targets( $path, $separator );
		if ( array() !== $custom_targets ) {
			return 1 === count( $custom_targets ) ? $custom_targets[0] : '';
		}
		if ( 1 !== preg_match( '#^(.+)' . preg_quote( $separator, '#' ) . '([1-9][0-9]*)$#D', $path, $matches ) ) {
			return '';
		}

		$route     = $matches[1];
		$object_id = (int) $matches[2];
		if ( (string) $object_id !== $matches[2] ) {
			return '';
		}

		$targets = array();
		foreach ( $this->get_rewrite_path_prefixes() as $prefix ) {
			$base = '' === $prefix ? '' : trim( $prefix, '/' ) . '/';
			foreach ( $this->get_enabled_post_types() as $post_type ) {
				if ( ( 'post' !== $post_type && isset( $this->get_settings()['custom_fields'][ $post_type ] ) ) || $route !== $base . $this->get_post_type_route_slug( $post_type ) ) {
					continue;
				}

				$post = get_post( $object_id );
				if ( $post instanceof WP_Post && $post->post_type === $post_type && ( 'publish' === $post->post_status || ( 'private' === $post->post_status && current_user_can( 'read_post', $object_id ) ) ) ) {
					$targets[] = get_permalink( $post );
				}
			}

			foreach ( $this->get_enabled_taxonomies() as $taxonomy ) {
				if ( $route !== $base . $this->get_taxonomy_route_slug( $taxonomy ) ) {
					continue;
				}

				$term = get_term( $object_id, $taxonomy );
				if ( $term instanceof WP_Term ) {
					$targets[] = get_term_link( $term );
				}
			}
		}

		// Do not redirect ambiguous paths or cross-language URLs.
		if ( 1 !== count( $targets ) || ! is_string( $targets[0] ) || '' === $targets[0] ) {
			return '';
		}

		$target = $targets[0];
		$parts  = wp_parse_url( $target );
		$source = wp_parse_url( $current_url );
		if ( ! is_array( $parts ) || ! is_array( $source ) || empty( $parts['path'] ) || empty( $source['path'] ) ) {
			return '';
		}

		if ( strtolower( $parts['host'] ?? '' ) !== strtolower( $source['host'] ?? '' ) || ( $parts['port'] ?? null ) !== ( $source['port'] ?? null ) ) {
			return '';
		}

		$current_separator = 'hyphen' === $this->get_permalink_structure() ? '-' : '/';
		$previous_path     = preg_replace( '#' . preg_quote( $current_separator, '#' ) . '([1-9][0-9]*)/?$#D', $separator . '$1', $parts['path'] );
		if ( ! is_string( $previous_path ) || trim( $previous_path, '/' ) !== trim( $source['path'], '/' ) ) {
			return '';
		}

		return $target;
	}


	/**
	 * Resolves an alternate custom identifier path only after native routing fails.
	 *
	 * @param string $path      Request relative to the site home.
	 * @param string $separator Previous format separator.
	 * @return array Verified target URLs.
	 */
	private function get_previous_custom_format_targets( string $path, string $separator ): array {
		$targets = array();
		$current = 'hyphen' === $this->get_permalink_structure() ? '-' : '/';
		foreach ( $this->get_rewrite_path_prefixes() as $prefix ) {
			$base = '' === $prefix ? '' : trim( $prefix, '/' ) . '/';
			foreach ( $this->get_enabled_post_types() as $type ) {
				$field = $this->get_settings()['custom_fields'][ $type ] ?? null;
				if ( 'post' === $type || null === $field ) {
					continue;
				}
				$route = $base . $this->get_post_type_route_slug( $type );
				if ( ! str_starts_with( $path, $route . $separator ) ) {
					continue;
				}
				$identifier = substr( $path, strlen( $route . $separator ) );
				$id         = $this->lookup_custom_identifier( $identifier, $type, $field['key'], $field['fallback'] );
				if ( ! $id ) {
					continue;
				}
				$target   = get_permalink( $id );
				$expected = home_url( '/' . $route . $current . $identifier );
				if ( untrailingslashit( $target ) === untrailingslashit( $expected ) ) {
					$targets[] = $target;
				}
			}
		}
		return array_values( array_unique( $targets ) );
	}

	/**
	 * Returns the default plugin settings.
	 *
	 * @return array Default settings.
	 */
	private static function default_settings(): array {
		return array(
			'structure'       => 'slash',
			'post_types'      => array(),
			'taxonomies'      => array(),
			'redirect_legacy' => false,
			'custom_fields'   => array(),
		);
	}

	/**
	 * Returns normalized plugin settings.
	 *
	 * @return array Normalized settings.
	 */
	private function get_settings(): array {
		if ( is_array( $this->settings_cache ) ) {
			return $this->settings_cache;
		}

		$settings   = get_option( self::OPTION_NAME, array() );
		$normalized = $this->normalize_settings( is_array( $settings ) ? $settings : array() );
		return $this->prime_settings_cache( $normalized );
	}

	/**
	 * Determines whether any permalink targets are enabled.
	 *
	 * @return bool Whether the feature is enabled.
	 */
	private function is_feature_enabled(): bool {
		return $this->has_enabled_targets( $this->get_settings() );
	}

	/**
	 * Returns enabled public post type names.
	 *
	 * @return array Enabled post type names.
	 */
	private function get_enabled_post_types(): array {
		if ( is_array( $this->enabled_post_types_cache ) ) {
			return $this->enabled_post_types_cache;
		}

		$settings                       = $this->get_settings();
		$this->enabled_post_types_cache = $settings['post_types'];

		return $this->enabled_post_types_cache;
	}

	/**
	 * Returns enabled public taxonomy names.
	 *
	 * @return array Enabled taxonomy names.
	 */
	private function get_enabled_taxonomies(): array {

		if ( is_array( $this->enabled_taxonomies_cache ) ) {
			return $this->enabled_taxonomies_cache;
		}
		$settings                       = $this->get_settings();
		$this->enabled_taxonomies_cache = $settings['taxonomies'];

		return $this->enabled_taxonomies_cache;
	}

	/**
	 * Returns post types available for configuration.
	 *
	 * @return array Available post type objects keyed by name.
	 */
	private function get_available_post_types(): array {
		$post_types = get_post_types(
			array(
				'public'  => true,
				'show_ui' => true,
			),
			'objects'
		);

		unset( $post_types['attachment'], $post_types['page'] );

		return $post_types;
	}

	/**
	 * Returns taxonomies available for configuration.
	 *
	 * @return array Available taxonomy objects keyed by name.
	 */
	private function get_available_taxonomies(): array {
		$taxonomies = get_taxonomies(
			array(
				'public'  => true,
				'show_ui' => true,
			),
			'objects'
		);

		unset( $taxonomies['post_format'] );

		return $taxonomies;
	}

	/**
	 * Returns the rewrite slug used for a post type's public URL.
	 *
	 * @param string $post_type Post type name.
	 * @return string Route slug.
	 */
	private function get_post_type_route_slug( string $post_type ): string {
		if ( isset( $this->post_type_route_slug_cache[ $post_type ] ) ) {
			return $this->post_type_route_slug_cache[ $post_type ];
		}

		$post_type_object = get_post_type_object( $post_type );
		$route_slug       = $post_type;

		if ( $post_type_object && is_array( $post_type_object->rewrite ) && ! empty( $post_type_object->rewrite['slug'] ) ) {
			$registered_slug = trim( (string) $post_type_object->rewrite['slug'], '/' );
			if ( '' !== $registered_slug ) {
				$route_slug = $registered_slug;
			}
		}

		$this->post_type_route_slug_cache[ $post_type ] = $route_slug;

		return $route_slug;
	}

	/**
	 * Returns the rewrite slug used for a taxonomy's public URL.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @return string Route slug.
	 */
	private function get_taxonomy_route_slug( string $taxonomy ): string {
		// Core updates these options independently of taxonomy registration.
		if ( 'category' === $taxonomy || 'post_tag' === $taxonomy ) {
			$base = trim( (string) get_option( 'category' === $taxonomy ? 'category_base' : 'tag_base' ), '/' );
			return '' !== $base ? $base : ( 'category' === $taxonomy ? 'category' : 'tag' );
		}

		if ( isset( $this->taxonomy_route_slug_cache[ $taxonomy ] ) ) {
			return $this->taxonomy_route_slug_cache[ $taxonomy ];
		}

		$taxonomy_object = get_taxonomy( $taxonomy );
		$route_slug      = $taxonomy;

		if ( $taxonomy_object && is_array( $taxonomy_object->rewrite ) && ! empty( $taxonomy_object->rewrite['slug'] ) ) {
			$registered_slug = trim( (string) $taxonomy_object->rewrite['slug'], '/' );
			if ( '' !== $registered_slug ) {
				$route_slug = $registered_slug;
			}
		}

		$this->taxonomy_route_slug_cache[ $taxonomy ] = $route_slug;

		return $route_slug;
	}

	/**
	 * Compiles a custom content structure into one identifier slot and literal paths.
	 *
	 * @param string $structure Requested structure.
	 * @param string $name      Registered content type name.
	 * @param bool   $taxonomy  Whether the type is a taxonomy.
	 * @return array|null Compiled structure, or null for unsupported input.
	 */
	private function compile_content_structure( string $structure, string $name, bool $taxonomy ): ?array {
		$base_tag = $taxonomy ? '%taxonomy%' : '%post_type%';
		$base     = $taxonomy ? $this->get_taxonomy_route_slug( $name ) : $this->get_post_type_route_slug( $name );
		$tags     = $taxonomy ? array( '%term_id%', '%term_slug%', '%custom_field%' ) : array( '%post_id%', '%postname%', '%custom_field%' );

		if ( strlen( $structure ) > 200 || ! str_starts_with( $structure, '/' ) || str_contains( $structure, '//' ) ) {
			return null;
		}
		$expanded = trim( str_replace( $base_tag, $base, $structure ), '/' );
		preg_match_all( '/%[^%]+%/', $expanded, $matches );
		if ( 1 !== count( $matches[0] ) || ! in_array( $matches[0][0], $tags, true ) ) {
			return null;
		}

		$tag                     = $matches[0][0];
		list( $prefix, $suffix ) = explode( $tag, $expanded, 2 );
		// Require a literal namespace, and disallow ambiguous or unsafe path segments.
		if ( '' === $prefix || ! preg_match( '#\\A[A-Za-z0-9._~/-]+\\z#D', $prefix )
			|| ( '' !== $suffix && ! preg_match( '#\\A[A-Za-z0-9._~/-]+\\z#D', $suffix ) )
			|| preg_match( '#(?:^|/)(?:\\.{1,2})(?:/|$)|//#', $prefix . 'identifier' . $suffix ) ) {
			return null;
		}

		return array(
			'prefix' => $prefix,
			'suffix' => $suffix,
			'tag'    => $tag,
		);
	}

	/**
	 * Gets a compiled route, including the equivalent structure for a legacy selection.
	 *
	 * @param string $name     Content type name.
	 * @param bool   $taxonomy Whether the type is a taxonomy.
	 * @return array|null Compiled route.
	 */
	private function get_content_route( string $name, bool $taxonomy ): ?array {
		$settings = $this->get_settings();
		$group    = $taxonomy ? 'term_structures' : 'post_structures';
		$value    = $settings[ $group ][ $name ] ?? '';
		// Regular posts still need their old route until native migration succeeds.
		if ( ! $taxonomy && 'post' === $name ) {
			$value = '/post' . ( 'hyphen' === $settings['structure'] ? '-' : '/' ) . '%post_id%';
		}
		return $this->compile_content_structure( $value, $name, $taxonomy );
	}

	/**
	 * Builds the rewrite pattern from a compiled route.
	 *
	 * @param array  $route    Compiled route.
	 * @param string $exclude  Optional non-capturing reservation pattern.
	 * @return string Rewrite pattern without anchors.
	 */
	private function content_route_pattern( array $route, string $exclude = '' ): string {
		$identifier = match ( $route['tag'] ) {
			'%post_id%', '%term_id%' => '([0-9]+)',
			'%postname%', '%term_slug%' => '([^/]+)',
			default => '([A-Za-z0-9._~-]+)',
		};
		return preg_quote( $route['prefix'], '#' ) . $exclude . $identifier . preg_quote( $route['suffix'], '#' );
	}

	/**
	 * Finds duplicate rewrite slugs among selected content types.
	 *
	 * @param array $post_types Enabled post type names.
	 * @param array $taxonomies Enabled taxonomy names.
	 * @return array Conflicts keyed by rewrite slug.
	 */
	private function get_route_slug_conflicts( array $post_types, array $taxonomies ): array {
		$routes = array();

		foreach ( $post_types as $post_type ) {
			$routes[ $this->get_post_type_route_slug( $post_type ) ][] = $post_type;
		}

		foreach ( $taxonomies as $taxonomy ) {
			$routes[ $this->get_taxonomy_route_slug( $taxonomy ) ][] = $taxonomy;
		}

		return array_filter(
			$routes,
			static function ( array $content_types ): bool {
				return 1 < count( $content_types );
			}
		);
	}

	/**
	 * Adds settings errors for duplicate rewrite slugs.
	 *
	 * @param array $conflicts Conflicts keyed by rewrite slug.
	 * @param bool  $disabled  Whether conflicting saved selections were disabled.
	 */
	private function add_route_slug_conflict_errors( array $conflicts, bool $disabled = false ): void {
		if ( $disabled ) {
			/* translators: 1: rewrite slug, 2: selected content type names. */
			$message = __( 'The rewrite slug "%1$s" is shared by selected content types: %2$s. The conflicting saved selections were disabled.', 'slug-free-permalinks' );
		} else {
			/* translators: 1: rewrite slug, 2: selected content type names. */
			$message = __( 'The rewrite slug "%1$s" is shared by selected content types: %2$s. Choose unique rewrite slugs before saving.', 'slug-free-permalinks' );
		}

		foreach ( $conflicts as $route_slug => $content_types ) {
			add_settings_error(
				self::OPTION_NAME,
				'rewrite_slug_conflict_' . sanitize_key( $route_slug ),
				sprintf(
					/* translators: 1: rewrite slug, 2: selected content type names. */
					$message,
					esc_html( $route_slug ),
					esc_html( implode( ', ', $content_types ) )
				),
				'error'
			);
		}
	}

	/**
	 * Removes all content types involved in rewrite slug conflicts.
	 *
	 * @param array $settings  Normalized settings.
	 * @param array $conflicts Conflicts keyed by rewrite slug.
	 * @return array Settings without conflicting content types.
	 */
	private function remove_route_slug_conflicts( array $settings, array $conflicts ): array {
		$conflicting_types = array();

		foreach ( $conflicts as $content_types ) {
			$conflicting_types = array_merge( $conflicting_types, $content_types );
		}

		$settings['post_types']    = array_values( array_diff( $settings['post_types'], $conflicting_types ) );
		$settings['taxonomies']    = array_values( array_diff( $settings['taxonomies'], $conflicting_types ) );
		$settings['custom_fields'] = $this->normalize_custom_fields( $settings['custom_fields'], $settings['post_types'] );
		foreach ( array(
			'post_structures' => 'post_types',
			'term_structures' => 'taxonomies',
		) as $group => $types ) {
			if ( isset( $settings[ $group ] ) ) {
				$settings[ $group ] = array_intersect_key( $settings[ $group ], array_flip( $settings[ $types ] ) );
				if ( array() === $settings[ $group ] ) {
					unset( $settings[ $group ] );
				}
			}
		}
		if ( isset( $settings['term_fields'] ) ) {
			$settings['term_fields'] = array_intersect_key( $settings['term_fields'], array_flip( $settings['taxonomies'] ) );
			if ( array() === $settings['term_fields'] ) {
				unset( $settings['term_fields'] );
			}
		}

		return $settings;
	}

	/**
	 * Returns the selected permalink structure.
	 *
	 * @return string Permalink structure name.
	 */
	private function get_permalink_structure(): string {
		if ( is_string( $this->permalink_structure_cache ) ) {
			return $this->permalink_structure_cache;
		}

		$settings                        = $this->get_settings();
		$this->permalink_structure_cache = $this->sanitize_structure( $settings['structure'] ?? '' );

		return $this->permalink_structure_cache;
	}

	/**
	 * Sanitizes a submitted permalink structure.
	 *
	 * @param mixed $structure Submitted structure value.
	 * @return string Sanitized structure name.
	 */
	private function sanitize_structure( $structure ): string {
		return 'hyphen' === $structure ? 'hyphen' : 'slash';
	}

	/**
	 * Normalizes a settings array against available content types.
	 *
	 * @param array $settings Settings to normalize.
	 * @return array Normalized settings.
	 */
	private function normalize_settings( array $settings ): array {
		$defaults = self::default_settings();

		$normalized                  = array(
			'structure'       => $this->sanitize_structure( $settings['structure'] ?? $defaults['structure'] ),
			'post_types'      => $this->sanitize_enabled_items(
				$settings['post_types'] ?? $defaults['post_types'],
				array_keys( $this->get_available_post_types() )
			),
			'taxonomies'      => $this->sanitize_enabled_items(
				$settings['taxonomies'] ?? $defaults['taxonomies'],
				array_keys( $this->get_available_taxonomies() )
			),
			'redirect_legacy' => ! empty( $settings['redirect_legacy'] ),
		);
		$normalized['custom_fields'] = $this->normalize_custom_fields( $settings['custom_fields'] ?? array(), $normalized['post_types'] );
		$term_fields                 = array_intersect_key( $this->normalize_custom_fields( $settings['term_fields'] ?? array(), $normalized['taxonomies'] ), array_flip( $normalized['taxonomies'] ) );
		if ( array() !== $term_fields ) {
			$normalized['term_fields'] = $term_fields;
		}
		foreach ( array(
			'post_structures' => false,
			'term_structures' => true,
		) as $group => $taxonomy ) {
			$types  = $taxonomy ? $normalized['taxonomies'] : $normalized['post_types'];
			$fields = $taxonomy ? ( $normalized['term_fields'] ?? array() ) : $normalized['custom_fields'];
			foreach ( $types as $name ) {
				$value = $settings[ $group ][ $name ] ?? null;
				if ( ! $taxonomy && 'post' === $name ) {
					continue;
				}
				if ( null === $value ) {
					$base  = $taxonomy ? $this->get_taxonomy_route_slug( $name ) : $this->get_post_type_route_slug( $name );
					$tag   = isset( $fields[ $name ] ) ? '%custom_field%' : ( $taxonomy ? '%term_id%' : '%post_id%' );
					$value = '/' . $base . ( 'hyphen' === $normalized['structure'] ? '-' : '/' ) . $tag;
				}
				if ( ! is_string( $value ) ) {
					continue;
				}
				$route = $this->compile_content_structure( $value, $name, $taxonomy );
				if ( null !== $route && ( '%custom_field%' !== $route['tag'] || isset( $fields[ $name ] ) ) ) {
					$normalized[ $group ][ $name ] = $value;
				}
			}
			// Invalid explicit structures must not become legacy selections on the next read.
			$enabled_key = $taxonomy ? 'taxonomies' : 'post_types';
			$valid       = array_keys( $normalized[ $group ] ?? array() );
			if ( ! $taxonomy && in_array( 'post', $types, true ) ) {
				$valid[] = 'post';
			}
			$normalized[ $enabled_key ] = array_values( array_intersect( $types, $valid ) );
		}
		$normalized['custom_fields'] = array_intersect_key( $normalized['custom_fields'], array_flip( array_merge( array( 'post' ), $normalized['post_types'] ) ) );
		if ( isset( $normalized['term_fields'] ) ) {
			$normalized['term_fields'] = array_intersect_key( $normalized['term_fields'], array_flip( $normalized['taxonomies'] ) );
			if ( array() === $normalized['term_fields'] ) {
				unset( $normalized['term_fields'] );
			}
		}
		return $normalized;
	}

	/**
	 * Normalizes explicitly selected custom field configurations.
	 *
	 * @param mixed $fields     Submitted or saved field settings.
	 * @param array $post_types Enabled custom post types.
	 * @return array Valid configurations keyed by post type.
	 */
	private function normalize_custom_fields( $fields, array $post_types ): array {
		if ( ! is_array( $fields ) ) {
			return array();
		}

		$result = array();
		foreach ( array_unique( array_merge( array( 'post' ), $post_types ) ) as $post_type ) {
			if ( ! isset( $fields[ $post_type ] ) || ! is_array( $fields[ $post_type ] ) ) {
				continue;
			}

			$field = $fields[ $post_type ];
			$key   = $field['key'] ?? '';
			if ( ! is_string( $key ) || '' === $key || strlen( $key ) > 255 || sanitize_text_field( $key ) !== $key ) {
				continue;
			}

			$result[ $post_type ] = array(
				'key'      => $key,
				'fallback' => 'slug' === ( $field['fallback'] ?? '' ) ? 'slug' : 'id',
			);
		}

		ksort( $result );
		return $result;
	}

	/**
	 * Builds permalink context for a valid post.
	 *
	 * @param WP_Post $post Post object.
	 * @return array|null Permalink context, or null when unavailable.
	 */
	private function get_post_permalink_context( $post ): ?array {

		if ( ! is_object( $post ) ) {
			return null;
		}

		$post_id     = absint( $post->ID ?? 0 );
		$post_type   = isset( $post->post_type ) ? sanitize_key( (string) $post->post_type ) : '';
		$post_status = isset( $post->post_status ) ? sanitize_key( (string) $post->post_status ) : '';
		if ( 1 > $post_id || '' === $post_type || '' === $post_status ) {
			return null;
		}

		return array(
			'ID'          => $post_id,
			'post_type'   => $post_type,
			'post_status' => $post_status,
		);
	}

	/**
	 * Builds an ID-based permalink from the site or language home URL.
	 *
	 * @param string $path              Relative content path.
	 * @param string $language_home_url Optional language home URL.
	 * @return string ID-based content permalink.
	 */
	private function build_content_permalink( string $path, string $language_home_url = '' ): string {
		$relative_id_path = user_trailingslashit( $path );

		if ( '' !== $language_home_url ) {
			$language_url = $this->join_url_path( $language_home_url, $relative_id_path );
			if ( '' !== $language_url ) {
				return $language_url;
			}
		}

		return home_url( $relative_id_path );
	}

	/**
	 * Determines whether settings contain enabled targets.
	 *
	 * @param array $settings Normalized settings.
	 * @return bool Whether at least one target is enabled.
	 */
	private function has_enabled_targets( array $settings ): bool {
		return array() !== $settings['post_types'] || array() !== $settings['taxonomies'];
	}

	/**
	 * Returns the Polylang home URL for a post language.
	 *
	 * @param int $post_id Post ID.
	 * @return string Language home URL, or an empty string.
	 */
	private function get_polylang_home_url_for_post( int $post_id ): string {
		return $this->get_polylang_home_url( 'pll_get_post_language', $post_id );
	}

	/**
	 * Returns the Polylang home URL for a term language.
	 *
	 * @param int $term_id Term ID.
	 * @return string Language home URL, or an empty string.
	 */
	private function get_polylang_home_url_for_term( int $term_id ): string {
		return $this->get_polylang_home_url( 'pll_get_term_language', $term_id );
	}

	/**
	 * Determines whether legacy permalink redirects are enabled.
	 *
	 * @return bool Whether legacy redirects are enabled.
	 */
	private function should_redirect_legacy_requests(): bool {
		$settings = $this->get_settings();

		return ! empty( $settings['redirect_legacy'] );
	}

	/**
	 * Returns the current request URL.
	 *
	 * @return string Current request URL, or an empty string.
	 */
	private function get_current_request_url(): string {
		$request_uri = isset( $_SERVER['REQUEST_URI'] )
			? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) )
			: '';
		$host        = isset( $_SERVER['HTTP_HOST'] )
			? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_HOST'] ) )
			: '';

		if ( '' === $request_uri || '' === $host ) {
			return '';
		}

		return ( is_ssl() ? 'https://' : 'http://' ) . $host . $request_uri;
	}

	/**
	 * Determines whether the current URL differs from a redirect target.
	 *
	 * @param string $current_url Current request URL.
	 * @param string $target_url  Redirect target URL.
	 * @return bool Whether a redirect is required.
	 */
	private function should_redirect_to_target( string $current_url, string $target_url ): bool {
		return $this->normalize_url_for_compare( $current_url ) !== $this->normalize_url_for_compare( $target_url );
	}

	/**
	 * Normalizes a URL for redirect comparison.
	 *
	 * @param string $url URL to normalize.
	 * @return string Normalized URL.
	 */
	private function normalize_url_for_compare( string $url ): string {
		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) ) {
			return untrailingslashit( $url );
		}

		$host  = strtolower( (string) ( $parts['host'] ?? '' ) );
		$path  = isset( $parts['path'] ) ? user_trailingslashit( ltrim( (string) $parts['path'], '/' ) ) : '';
		$query = isset( $parts['query'] ) && '' !== $parts['query'] ? '?' . (string) $parts['query'] : '';

		return $host . '|' . $path . $query;
	}

	/**
	 * Appends current query arguments to a redirect target.
	 *
	 * @param string $target_url  Redirect target URL.
	 * @param string $current_url Current request URL.
	 * @return string Target URL with current query arguments.
	 */
	private function append_current_query_args( string $target_url, string $current_url ): string {
		$query = wp_parse_url( $current_url, PHP_URL_QUERY );

		if ( ! is_string( $query ) || '' === $query ) {
			return $target_url;
		}

		parse_str( $query, $query_args );

		if ( array() === $query_args ) {
			return $target_url;
		}

		foreach ( array( 'p', 'page_id', 'post_type', 'name', 'attachment_id', 'cat', 'tag', 'tag_id', 'taxonomy', 'term' ) as $routing_query_var ) {
			unset( $query_args[ $routing_query_var ] );
		}

		if ( array() === $query_args ) {
			return $target_url;
		}

		return add_query_arg( $query_args, $target_url );
	}

	/**
	 * Joins a base URL and a relative path.
	 *
	 * @param string $base_url      Base URL.
	 * @param string $relative_path Relative path.
	 * @return string Joined URL.
	 */
	private function join_url_path( string $base_url, string $relative_path ): string {
		$parts = wp_parse_url( $base_url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}

		$base_path = isset( $parts['path'] ) ? trim( (string) $parts['path'], '/' ) : '';
		$new_path  = trim( $relative_path, '/' );

		if ( '' !== $base_path ) {
			$new_path = $base_path . '/' . $new_path;
		}

		$parts['path'] = '/' . ltrim( user_trailingslashit( $new_path ), '/' );

		return $this->build_url_from_parts( $parts );
	}

	/**
	 * Rebuilds a URL from parsed URL parts.
	 *
	 * @param array $parts Parsed URL parts.
	 * @return string Rebuilt URL.
	 */
	private function build_url_from_parts( array $parts ): string {
		if ( empty( $parts['host'] ) ) {
			return '';
		}

		$scheme   = isset( $parts['scheme'] ) ? $parts['scheme'] . '://' : ( is_ssl() ? 'https://' : 'http://' );
		$user     = isset( $parts['user'] ) ? (string) $parts['user'] : '';
		$pass     = isset( $parts['pass'] ) ? ':' . (string) $parts['pass'] : '';
		$auth     = '' !== $user ? $user . $pass . '@' : '';
		$host     = (string) $parts['host'];
		$port     = isset( $parts['port'] ) ? ':' . (string) $parts['port'] : '';
		$path     = isset( $parts['path'] ) ? (string) $parts['path'] : '';
		$query    = isset( $parts['query'] ) && '' !== $parts['query'] ? '?' . (string) $parts['query'] : '';
		$fragment = isset( $parts['fragment'] ) && '' !== $parts['fragment'] ? '#' . (string) $parts['fragment'] : '';

		return $scheme . $auth . $host . $port . $path . $query . $fragment;
	}

	/**
	 * Sanitizes enabled content type names.
	 *
	 * @param mixed $items   Submitted item names.
	 * @param array $allowed Optional allowed names.
	 * @return array Sanitized item names.
	 */
	private function sanitize_enabled_items( $items, array $allowed = array() ): array {
		if ( ! is_array( $items ) ) {
			return array();
		}

		$allowed_lookup = array() === $allowed ? array() : array_fill_keys( $allowed, true );
		$sanitized      = array();

		foreach ( $items as $item ) {
			$item = sanitize_key( $item );
			if ( '' === $item ) {
				continue;
			}

			if ( array() !== $allowed_lookup && ! isset( $allowed_lookup[ $item ] ) ) {
				continue;
			}

			$sanitized[] = $item;
		}

		return array_values( array_unique( $sanitized ) );
	}

	/**
	 * Returns a Polylang home URL for a content object's language.
	 *
	 * @param string $language_callback Polylang language callback name.
	 * @param int    $object_id         Content object ID.
	 * @return string Language home URL, or an empty string.
	 */
	private function get_polylang_home_url( string $language_callback, int $object_id ): string {
		if ( ! function_exists( $language_callback ) || ! function_exists( 'pll_home_url' ) ) {
			return '';
		}

		$language = $language_callback( $object_id, 'slug' );

		if ( ! is_string( $language ) || '' === $language ) {
			return '';
		}

		$home_url = pll_home_url( $language );

		return is_string( $home_url ) ? $home_url : '';
	}

	/**
	 * Returns path prefixes that Polylang exposes through language home URLs.
	 *
	 * Query-based and domain-based language modes do not need an additional
	 * rewrite path unless the language home URL also contains a path prefix.
	 *
	 * @return array Language path prefixes relative to the WordPress home path.
	 */
	private function get_polylang_rewrite_prefixes(): array {
		if ( ! function_exists( 'pll_languages_list' ) || ! function_exists( 'pll_home_url' ) ) {
			return array();
		}

		$languages  = pll_languages_list( array( 'fields' => 'slug' ) );
		$home_parts = wp_parse_url( (string) get_option( 'home' ) );

		if ( ! is_array( $languages ) || ! is_array( $home_parts ) ) {
			return array();
		}

		$home_path = trim( isset( $home_parts['path'] ) ? (string) $home_parts['path'] : '', '/' );
		$prefixes  = array();

		foreach ( $languages as $language ) {
			if ( ! is_string( $language ) || '' === $language ) {
				continue;
			}

			$language_home_url = pll_home_url( $language );
			if ( ! is_string( $language_home_url ) || '' === $language_home_url ) {
				continue;
			}

			$language_parts = wp_parse_url( $language_home_url );
			if ( ! is_array( $language_parts ) ) {
				continue;
			}

			$language_path = trim( isset( $language_parts['path'] ) ? (string) $language_parts['path'] : '', '/' );

			if ( $language_path === $home_path ) {
				continue;
			}

			if ( '' !== $home_path ) {
				if ( 0 !== strpos( $language_path, $home_path . '/' ) ) {
					continue;
				}

				$language_path = substr( $language_path, strlen( $home_path ) + 1 );
			}

			if ( '' !== $language_path ) {
				$prefixes[] = $language_path;
			}
		}

		$prefixes = array_values( array_unique( $prefixes ) );
		sort( $prefixes );

		return $prefixes;
	}

	/**
	 * Returns the path prefixes accepted by this plugin's rewrite rules.
	 *
	 * @return array Relative path prefixes. The empty string is the base route.
	 */
	private function get_rewrite_path_prefixes(): array {
		return array_merge( array( '' ), $this->get_polylang_rewrite_prefixes() );
	}

	/**
	 * Registers rewrite rules for configured content types.
	 *
	 * @param array $post_types  Enabled post type names.
	 * @param array $taxonomies Enabled taxonomy names.
	 * @param bool  $enabled    Whether routing is enabled.
	 */
	private function register_rewrite_rules_for( array $post_types, array $taxonomies, bool $enabled ): void {
		$this->remove_plugin_rewrite_rules();

		if ( ! $enabled ) {
			return;
		}

		global $wp_rewrite;
		foreach ( $this->get_rewrite_path_prefixes() as $path_prefix ) {
			$prefix_pattern = '^';
			if ( '' !== $path_prefix ) {
				$prefix_pattern .= preg_quote( trim( $path_prefix, '/' ), '#' ) . '/';
			}

			foreach ( $post_types as $post_type ) {
				$route = $this->get_content_route( $post_type, false );
				if ( null === $route ) {
					continue;
				}
				$reserved = $this->get_reserved_cpt_identifiers( $post_type );
				$exclude  = array() === $reserved ? '' : '(?!(?:' . implode( '|', array_map( static fn( $value ) => preg_quote( $value, '#' ), $reserved ) ) . ')(?:/|$))';
				$pattern  = $prefix_pattern . $this->content_route_pattern( $route, $exclude );
				$variable = '%post_id%' === $route['tag'] ? 'p' : 'ptid_identifier';
				$query    = 'index.php?post_type=' . $post_type . '&' . $variable . '=$matches[1]&' . self::REWRITE_MARKER;
				$feeds    = implode( '|', array_map( static fn( $feed ) => preg_quote( $feed, '#' ), $wp_rewrite->feeds ) );
				add_rewrite_rule( $pattern . '/?$', $query, 'top' );
				add_rewrite_rule( $pattern . '/embed/?$', $query . '&embed=true', 'top' );
				add_rewrite_rule( $pattern . '/([0-9]+)/?$', $query . '&page=$matches[2]', 'top' );
				add_rewrite_rule( $pattern . '/' . preg_quote( $wp_rewrite->feed_base, '#' ) . '/(' . $feeds . ')/?$', $query . '&feed=$matches[2]', 'top' );
				add_rewrite_rule( $pattern . '/' . preg_quote( $wp_rewrite->feed_base, '#' ) . '/?$', $query . '&feed=feed', 'top' );
				add_rewrite_rule( $pattern . '/(' . $feeds . ')/?$', $query . '&feed=$matches[2]', 'top' );
				add_rewrite_rule( $pattern . '/trackback/?$', $query . '&tb=1', 'top' );
				add_rewrite_rule( $pattern . '/' . preg_quote( $wp_rewrite->comments_pagination_base, '#' ) . '-([0-9]+)/?$', $query . '&cpage=$matches[2]', 'top' );
			}

			foreach ( $taxonomies as $taxonomy ) {
				$route = $this->get_content_route( $taxonomy, true );
				if ( null === $route ) {
					continue;
				}
				$pattern  = $prefix_pattern . $this->content_route_pattern( $route );
				$variable = '%term_id%' === $route['tag'] ? 'ptid_term_id' : 'ptid_term_identifier';
				$query    = 'index.php?ptid_taxonomy=' . $taxonomy . '&' . $variable . '=$matches[1]&' . self::REWRITE_MARKER;
				$feeds    = implode( '|', array_map( static fn( $feed ) => preg_quote( $feed, '#' ), $wp_rewrite->feeds ) );
				add_rewrite_rule( $pattern . '/?$', $query, 'top' );
				add_rewrite_rule( $pattern . '/' . preg_quote( $wp_rewrite->pagination_base, '#' ) . '/([0-9]+)/?$', $query . '&paged=$matches[2]', 'top' );
				add_rewrite_rule( $pattern . '/' . preg_quote( $wp_rewrite->feed_base, '#' ) . '/(' . $feeds . ')/?$', $query . '&feed=$matches[2]', 'top' );
				add_rewrite_rule( $pattern . '/' . preg_quote( $wp_rewrite->feed_base, '#' ) . '/?$', $query . '&feed=feed', 'top' );
				add_rewrite_rule( $pattern . '/(' . $feeds . ')/?$', $query . '&feed=$matches[2]', 'top' );
			}
		}
	}

	/**
	 * Removes rewrite rules previously registered by this plugin.
	 */
	private function remove_plugin_rewrite_rules(): void {
		global $wp_rewrite;

		foreach ( array( 'extra_rules_top', 'extra_rules' ) as $rules_property ) {
			if ( ! isset( $wp_rewrite->{$rules_property} ) || ! is_array( $wp_rewrite->{$rules_property} ) ) {
				continue;
			}

			foreach ( $wp_rewrite->{$rules_property} as $regex => $query ) {
				if ( $this->is_plugin_rewrite_query( $query ) ) {
					unset( $wp_rewrite->{$rules_property}[ $regex ] );
				}
			}
		}
	}

	/**
	 * Builds a signature for the rewrite rules generated by current settings.
	 *
	 * @param string $structure  Permalink structure name.
	 * @param array  $post_types Enabled post type names.
	 * @param array  $taxonomies Enabled taxonomy names.
	 * @param bool   $enabled    Whether routing is enabled.
	 * @return string Rewrite signature.
	 */
	private function build_rewrite_signature( string $structure, array $post_types, array $taxonomies, bool $enabled ): string {
		$post_routes = array();
		foreach ( $post_types as $post_type ) {
			$post_routes[ $post_type ] = array(
				'route'    => $this->get_content_route( $post_type, false ),
				'reserved' => $this->get_reserved_cpt_identifiers( $post_type ),
			);
		}

		$custom_types    = array_values( array_intersect( array_keys( $this->get_settings()['custom_fields'] ), array_diff( $post_types, array( 'post' ) ) ) );
		$taxonomy_routes = array();
		foreach ( $taxonomies as $taxonomy ) {
			$taxonomy_routes[ $taxonomy ] = $this->get_content_route( $taxonomy, true );
		}

		return (string) wp_json_encode(
			array(
				'structure'       => $structure,
				'enabled'         => $enabled,
				'post_routes'     => $post_routes,
				'custom_types'    => $custom_types,
				'taxonomy_routes' => $taxonomy_routes,
				'custom_terms'    => array_keys( $this->get_settings()['term_fields'] ?? array() ),
				'path_prefixes'   => $this->get_rewrite_path_prefixes(),
			)
		);
	}

	/**
	 * Persists the rewrite marker version and current rewrite signature.
	 */
	private function persist_rewrite_state(): void {
		$structure  = $this->get_permalink_structure();
		$post_types = $this->get_enabled_post_types();
		$taxonomies = $this->get_enabled_taxonomies();
		$enabled    = array() !== $post_types || array() !== $taxonomies;

		update_option( self::REWRITE_MARKER_VERSION_OPTION, self::REWRITE_MARKER_VERSION, true );
		update_option(
			self::REWRITE_SIGNATURE_OPTION,
			$this->build_rewrite_signature( $structure, $post_types, $taxonomies, $enabled ),
			true
		);
	}

	/**
	 * Determines whether a query belongs to this plugin's rewrite rules.
	 *
	 * @param mixed $query Rewrite query value.
	 * @return bool Whether the query belongs to this plugin.
	 */
	private function is_plugin_rewrite_query( $query ): bool {
		if ( ! is_string( $query ) ) {
			return false;
		}

		return false !== strpos( $query, '&' . self::REWRITE_MARKER )
			&& (
				0 === strpos( $query, 'index.php?ptid_taxonomy=' )
				|| 0 === strpos( $query, 'index.php?post_type=' )
			);
	}

	/**
	 * Stores normalized settings in request-local caches.
	 *
	 * @param array $settings Normalized settings.
	 * @return array Cached settings.
	 */
	private function prime_settings_cache( array $settings ): array {
		$this->settings_cache            = wp_parse_args( $settings, self::default_settings() );
		$this->enabled_post_types_cache  = null;
		$this->enabled_taxonomies_cache  = null;
		$this->permalink_structure_cache = null;

		return $this->settings_cache;
	}
}

PTID_Permalink_Plugin::bootstrap();
register_activation_hook( __FILE__, array( 'PTID_Permalink_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'PTID_Permalink_Plugin', 'deactivate' ) );

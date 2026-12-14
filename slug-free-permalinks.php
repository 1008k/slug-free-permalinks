<?php
/**
 * Plugin Name: Slug-Free Permalinks
 * Plugin URI: https://happas.jp/en/slug-free-permalinks/
 * Description: Extend WordPress permalink settings with IDs, slugs and custom fields for posts, custom post types and taxonomies.
 * Version: 2.0.1-beta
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

	private const PLUGIN_VERSION                = '2.0.1-beta';
	private const OPTION_NAME                   = 'ptid_permalink_settings';
	private const REWRITE_MARKER                = 'ptid_route=1';
	private const REWRITE_MARKER_VERSION        = '15';
	private const REWRITE_MARKER_VERSION_OPTION = 'ptid_rewrite_marker_version';
	private const REWRITE_SIGNATURE_OPTION      = 'ptid_rewrite_signature';
	/**
	 * Normalized plugin settings.
	 *
	 * @var array|null
	 */
	private ?array $settings_cache = null;

	/**
	 * Compiled structures for the current settings and registered content types.
	 *
	 * @var array
	 */
	private array $compiled_routes = array();

	/**
	 * Whether a matched ID route has an outdated secondary identifier.
	 *
	 * @var bool
	 */
	private bool $secondary_identifier_redirect = false;

	/**
	 * Language or site home of a 404 eligible for core slug redirects.
	 *
	 * @var string
	 */
	private string $slug_redirect_home = '';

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
	 * Whether native migration changed the permalink structure in this request.
	 *
	 * @var bool
	 */
	private bool $native_migration_pending_refresh = false;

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
		add_action( 'wp', array( $instance, 'prepare_slug_redirect' ) );
		add_action( 'wp', array( $instance, 'debug_slug_redirect' ), 99 );
		add_filter( 'strict_redirect_guess_404_permalink', array( $instance, 'filter_strict_slug_redirect' ) );
		add_filter( 'redirect_canonical', array( $instance, 'filter_slug_canonical_redirect' ), 10, 2 );
		add_filter( 'old_slug_redirect_post_id', array( $instance, 'filter_old_slug_redirect_post_id' ) );
		add_action( 'template_redirect', array( $instance, 'redirect_canonical_fallback' ), 11 );
		add_filter( 'available_permalink_structure_tags', array( $instance, 'add_available_permalink_tag' ) );
		add_action( 'admin_init', array( $instance, 'register_settings' ) );
		add_action( 'admin_init', array( $instance, 'normalize_stored_settings' ) );
		add_action( 'load-options-permalink.php', array( $instance, 'save_permalink_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $instance, 'enqueue_permalink_assets' ) );
		add_filter( 'plugin_row_meta', array( $instance, 'add_sponsor_link' ), 10, 2 );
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
			add_option(
				self::OPTION_NAME,
				array(
					'custom_fields'   => array(),
					'post_structures' => array(),
					'term_structures' => array(),
				)
			);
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

		$values = array( '%post_id%' => (string) $post_context['ID'] );
		$field  = $this->get_settings()['custom_fields'][ $post_context['post_type'] ] ?? null;
		if ( in_array( '%custom_field%', $route['tags'], true ) ) {
			$values['%custom_field%'] = null !== $field && $post instanceof WP_Post ? $this->get_custom_identifier( $post, $field['key'], $field['fallback'] ) : $values['%post_id%'];
		}
		if ( in_array( '%postname%', $route['tags'], true ) ) {
			if ( ! $post instanceof WP_Post || '' === $post->post_name || in_array( $post->post_name, $this->get_reserved_cpt_identifiers( $post->post_type ), true ) ) {
				return $post_link;
			}
			$values['%postname%'] = $post->post_name;
		}

		return $this->build_content_permalink( strtr( $route['structure'], $values ), $this->get_polylang_home_url_for_post( $post_context['ID'] ) );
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
		if ( 'post' === $post_type ) {
			return array();
		}
		$route  = $this->get_content_route( $post_type, false );
		$object = get_post_type_object( $post_type );
		if ( null === $route || ! $object || ! $object->has_archive || ! is_array( $object->rewrite ) || 1 !== count( $route['tags'] ) || '' !== $route['suffix'] ) {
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
				'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Check identifier uniqueness across language and query filters; canonical path and read permissions are verified separately.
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
				'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Check identifier uniqueness across language and query filters; canonical path and read permissions are verified separately.
			)
		);
		if ( count( $ids ) >= $limit ) {
			return 0;
		}

		// Numeric identifiers can also be a different post's fallback ID.
		if ( ctype_digit( $identifier ) && 0 < (int) $identifier && (string) (int) $identifier === $identifier ) {
			$ids[] = (int) $identifier;
		}

		$slug_ids = array();
		// Native post slugs may still be used by WordPress's own routes.
		if ( 'slug' === $fallback || 'post' === $post_type ) {
			$slug_ids = get_posts(
				array(
					'post_type'        => $post_type,
					'post_status'      => array( 'publish', 'private' ),
					'post_name__in'    => array( $identifier ),
					'posts_per_page'   => $limit,
					'fields'           => 'ids',
					'suppress_filters' => true, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.SuppressFilters_suppress_filters -- Check identifier uniqueness across language and query filters; canonical path and read permissions are verified separately.
				)
			);
			if ( count( $slug_ids ) >= $limit ) {
				return 0;
			}
		}

		$candidates = array_unique( array_merge( $ids, $slug_ids ) );
		if ( count( $candidates ) > 1 ) {
			_prime_post_caches( $candidates, false, true );
		}
		$owner = 0;
		foreach ( $candidates as $id ) {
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
			if ( 'post' === $post_type ) {
				foreach ( $slug_ids as $id ) {
					if ( (int) $id !== $owner && 0 === strcmp( $identifier, (string) get_post_field( 'post_name', $id, 'raw' ) ) ) {
						return 0;
					}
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
		$field  = $this->get_settings()['term_fields'][ $taxonomy ] ?? null;
		$values = array(
			'%term_id%'   => (string) $term->term_id,
			'%term_slug%' => $term->slug,
		);
		if ( in_array( '%custom_field%', $route['tags'], true ) ) {
			$values['%custom_field%'] = null === $field ? $values['%term_id%'] : $this->get_term_identifier( $term, $field );
		}

		return $this->build_content_permalink(
			strtr( $route['structure'], $values ),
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
		if ( is_wp_error( $ids ) || count( $ids ) >= $limit ) {
			return 0;
		}
		$slugs = array();
		if ( 'slug' === $field['fallback'] ) {
			$slugs = get_terms( array_merge( $args, array( 'slug' => $identifier ) ) );
			if ( is_wp_error( $slugs ) || count( $slugs ) >= $limit ) {
				return 0;
			}
		}
		if ( ctype_digit( $identifier ) && 0 < (int) $identifier && (string) (int) $identifier === $identifier ) {
			$ids[] = (int) $identifier;
		}
		$candidates = array_unique( array_merge( $ids, $slugs ) );
		if ( count( $candidates ) > 1 ) {
			_prime_term_caches( $candidates, true );
		}
		$owner = 0;
		foreach ( $candidates as $id ) {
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
		$post_types    = $this->get_enabled_post_types();
		$taxonomies    = $this->get_enabled_taxonomies();
		$enabled       = array() !== $post_types || array() !== $taxonomies;
		$configuration = $this->get_rewrite_configuration( $post_types, $taxonomies, $enabled );
		$signature     = (string) wp_json_encode( $configuration );

		$this->register_rewrite_rules_for( $configuration );
		$this->rewrite_rules_registered = true;

		$this->rewrite_rules_flush_pending = (string) get_option( self::REWRITE_SIGNATURE_OPTION, '' ) !== $signature
			|| self::REWRITE_MARKER_VERSION !== (string) get_option( self::REWRITE_MARKER_VERSION_OPTION, '' );
	}

	/**
	 * Refreshes rewrite rules after a post type or taxonomy is registered.
	 */
	public function refresh_rewrite_rules_after_registration(): void {
		$this->settings_cache             = null;
		$this->compiled_routes            = array();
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
		if ( ! $this->rewrite_rules_flush_pending || $this->native_migration_pending_refresh ) {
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
		$this->secondary_identifier_redirect = false;
		$matched                             = array();
		parse_str( (string) $wp->matched_query, $matched );
		$native = isset( $matched['ptid_native_identifier'] );

		if ( ! $native && ( empty( $matched['ptid_route'] ) || ! isset( $matched['post_type'] ) || ( ! isset( $matched['ptid_identifier'] ) && ! isset( $matched['p'] ) ) ) ) {
			return;
		}

		$type = $native ? 'post' : (string) $matched['post_type'];
		$id   = $this->resolve_matched_identifier( $matched, $wp->request, $wp->query_vars );

		// Do not permit request parameters to override the resolved object.
		foreach ( array( 'name', 'pagename', 'page_id', 'attachment', 'attachment_id', 'taxonomy', 'term', 'ptid_taxonomy', 'ptid_term_id', 'error', 'year', 'monthnum', 'day', 'hour', 'minute', 'second', 'category_name', 'cat', 'tag', 'tag_id', 'author', 'author_name' ) as $var ) {
			unset( $wp->query_vars[ $var ] );
		}
		foreach ( array( 'feed', 'embed', 'tb', 'page', 'cpage' ) as $endpoint ) {
			if ( isset( $matched[ $endpoint ] ) ) {
				$wp->query_vars[ $endpoint ] = $matched[ $endpoint ];
			}
		}
		$wp->query_vars['post_type'] = $type;
		$wp->query_vars['p']         = $id;
		if ( ! $id ) {
			$this->mark_custom_not_found( $wp );
		}
	}

	/**
	 * Resolves a matched identifier and verifies its canonical path.
	 *
	 * @param array      $matched Matched rewrite variables.
	 * @param string     $request Path relative to site home.
	 * @param array|null $request_vars Current request query variables, or null for strict URL lookup.
	 * @return int Resolved post ID.
	 */
	private function resolve_matched_identifier( array $matched, string $request, ?array $request_vars = null ): int {
		$native = isset( $matched['ptid_native_identifier'] );
		if ( $native && in_array( 'post', $this->get_enabled_post_types(), true ) ) {
			return 0;
		}
		if ( ! $native && ( empty( $matched['ptid_route'] ) || ! isset( $matched['post_type'] ) || ( ! isset( $matched['ptid_identifier'] ) && ! isset( $matched['p'] ) ) ) ) {
			return 0;
		}

		$type       = $native ? 'post' : (string) $matched['post_type'];
		$identifier = (string) ( $native ? $matched['ptid_native_identifier'] : ( $matched['ptid_identifier'] ?? $matched['p'] ) );
		$field      = $this->get_settings()['custom_fields'][ $type ] ?? null;
		$route      = $native ? null : $this->get_content_route( $type, false );
		if ( ! $native && ! in_array( $type, $this->get_enabled_post_types(), true ) ) {
			return 0;
		}
		$tag = $route['tag'] ?? '';
		$id  = 0;
		if ( '%post_id%' === $tag || ( $native && null === $field ) ) {
			if ( ctype_digit( $identifier ) && 0 < (int) $identifier && (string) (int) $identifier === $identifier ) {
				$post = get_post( (int) $identifier );
				if ( $post instanceof WP_Post && $type === $post->post_type && ( 'publish' === $post->post_status || ( 'private' === $post->post_status && current_user_can( 'read_post', $post->ID ) ) ) ) {
					$id = $post->ID;
				}
			}
		} elseif ( '%postname%' === $tag ) {
			$id = $this->lookup_post_slug( $identifier, $type );
		} elseif ( ( $native || '%custom_field%' === $tag ) && null !== $field ) {
			$id = $this->lookup_custom_identifier( $identifier, $type, $field['key'], $field['fallback'] );
		}

		if ( $id ) {
			$path = (string) wp_parse_url( get_permalink( $id ), PHP_URL_PATH );
			$home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
			if ( '' !== $home && str_starts_with( $path, $home . '/' ) ) {
				$path = substr( $path, strlen( $home ) );
			}
			if ( ! $this->matches_custom_request_path( rawurldecode( trim( $path, '/' ) ), rawurldecode( trim( $request, '/' ) ), $matched )
				&& ( null === $request_vars || ! $this->allows_secondary_identifier_redirect( $route, array_merge( $request_vars, $matched ), $request, $path ) ) ) {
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
			if ( ! str_contains( $query, 'ptid_identifier=' ) && ! str_contains( $query, 'ptid_native_identifier=' ) && ! ( $this->is_plugin_rewrite_query( $query ) && str_contains( $query, '&p=' ) ) ) {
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
	 * Allows an outdated secondary identifier only for an explicitly matched ID route.
	 *
	 * @param array|null $route Compiled route.
	 * @param array      $vars Matched rewrite variables.
	 * @param string     $request Requested relative path.
	 * @param string     $canonical Canonical relative path.
	 * @return bool Whether the matched ID route can be normalized.
	 */
	private function allows_secondary_identifier_redirect( ?array $route, array $vars, string $request, string $canonical ): bool {
		if ( null === $route || count( $route['tags'] ) < 2 || ! in_array( $route['tag'], array( '%post_id%', '%term_id%' ), true ) ) {
			return false;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( is_admin() || ! in_array( $method, array( 'get', 'head' ), true ) || headers_sent() ) {
			return false;
		}
		foreach ( array( 'feed', 'embed', 'tb', 'page', 'cpage', 'paged', 'preview' ) as $endpoint ) {
			if ( ! empty( $vars[ $endpoint ] ) ) {
				return false;
			}
		}
		// Require the same registered language prefix, not an arbitrary path.
		$pattern = $this->content_route_pattern( $route );
		foreach ( $this->get_rewrite_path_prefixes() as $prefix ) {
			$regex = '#^' . ( '' === $prefix ? '' : preg_quote( trim( $prefix, '/' ), '#' ) . '/' ) . $pattern . '$#D';
			if ( preg_match( $regex, trim( $canonical, '/' ), $current ) && preg_match( $regex, trim( $request, '/' ), $incoming ) && $current[1] === $incoming[1] ) {
				$this->secondary_identifier_redirect = true;
				return true;
			}
		}
		return false;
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
	 * Prevents invalid matched routes from falling back to the posts index.
	 *
	 * @param WP $wp Current WordPress request.
	 */
	private function mark_custom_not_found( WP $wp ): void {
		$wp->query_vars['post__in']              = array( 0 );
		$wp->query_vars['ptid_custom_not_found'] = true;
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
		$matched = array();
		parse_str( (string) $wp->matched_query, $matched );
		if ( empty( $matched['ptid_route'] ) || ! isset( $matched['ptid_taxonomy'] ) ) {
			return;
		}
		$custom   = isset( $matched['ptid_term_identifier'] );
		$taxonomy = sanitize_key( (string) $matched['ptid_taxonomy'] );
		$raw_id   = (string) ( $matched['ptid_term_id'] ?? '' );
		$term_id  = ctype_digit( $raw_id ) && (string) (int) $raw_id === $raw_id ? (int) $raw_id : 0;
		if ( ! in_array( $taxonomy, $this->get_enabled_taxonomies(), true ) ) {
			$this->mark_custom_not_found( $wp );
			return;
		}

		if ( $custom ) {
			$field      = $this->get_settings()['term_fields'][ $taxonomy ] ?? null;
			$route      = $this->get_content_route( $taxonomy, true );
			$identifier = (string) $matched['ptid_term_identifier'];
			$term_id    = '%term_slug%' === ( $route['tag'] ?? '' )
				? $this->lookup_term_slug( $identifier, $taxonomy )
				: ( null === $field ? 0 : $this->lookup_term_identifier( $identifier, $taxonomy, $field ) );
		}

		if ( 1 > $term_id ) {
			$this->mark_custom_not_found( $wp );
			return;
		}

		$term = get_term( $term_id, $taxonomy );
		if ( ! ( $term instanceof WP_Term ) ) {
			$this->mark_custom_not_found( $wp );
			return;
		}

		$url  = get_term_link( $term );
		$home = trim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
		$path = is_wp_error( $url ) ? '' : trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		if ( '' !== $home && str_starts_with( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) + 1 );
		}
		$route = $this->get_content_route( $taxonomy, true );
		if ( '' === $path || ( ! $this->matches_custom_request_path( rawurldecode( $path ), rawurldecode( trim( $wp->request, '/' ) ), $matched )
			&& ! $this->allows_secondary_identifier_redirect( $route, array_merge( $wp->query_vars, $matched ), $wp->request, $path ) ) ) {
			$this->mark_custom_not_found( $wp );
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
		// Core saves its permalink structure after the load hook runs.
		$native_structure = isset( $_POST['permalink_structure'] ) && is_string( $_POST['permalink_structure'] )
			? sanitize_option( 'permalink_structure', wp_unslash( $_POST['permalink_structure'] ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Core option sanitizer.
			: null;
		if ( null !== $native_structure && isset( $_POST['selection'] ) && is_string( $_POST['selection'] ) && 'custom' !== $_POST['selection'] ) {
			$native_structure = sanitize_option( 'permalink_structure', wp_unslash( $_POST['selection'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Core option sanitizer.
		}
		if ( null !== $native_structure && '' !== $native_structure ) {
			$native_structure = preg_replace( '#/+#', '/', '/' . str_replace( '#', '', $native_structure ) );
		}
		$taxonomy_bases = array();
		foreach ( array(
			'category' => 'category_base',
			'post_tag' => 'tag_base',
		) as $taxonomy => $option ) {
			if ( ! isset( $_POST[ $option ] ) || ! is_string( $_POST[ $option ] ) ) {
				continue;
			}
			$base = wp_unslash( $_POST[ $option ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Core option sanitizer below.
			if ( ! empty( $base ) ) {
				$prefix = is_multisite() && ! is_subdomain_install() && is_main_site() ? '/blog' : '';
				$base   = $prefix . preg_replace( '#/+#', '/', '/' . str_replace( '#', '', $base ) );
			}
			$taxonomy_bases[ $taxonomy ] = sanitize_option( $option, $base );
		}
		$settings = $this->validate_settings( $input, $native_structure, $taxonomy_bases );
		if ( null === $settings || ! $this->store_settings( $settings ) ) {
			if ( ! get_settings_errors( self::OPTION_NAME ) ) {
				add_settings_error( self::OPTION_NAME, 'ptid_save_failed', __( 'Could not save permalink settings.', 'slug-free-permalinks' ) );
			}
			set_transient( 'settings_errors', get_settings_errors(), 30 );
			wp_safe_redirect( admin_url( 'options-permalink.php?settings-updated=true' ) );
			exit;
		}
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
			$normalized['post_types']               = array_values( array_diff( $normalized['post_types'], array( 'post' ) ) );
			$this->native_migration_pending_refresh = true;
			delete_option( self::REWRITE_SIGNATURE_OPTION );
		}

		$this->store_settings( $normalized );
	}

	/**
	 * Persists settings before refreshing request-local state and rewrite rules.
	 *
	 * @param array $settings Validated settings.
	 * @return bool Whether settings were saved or already matched.
	 */
	private function store_settings( array $settings ): bool {
		$previous = get_option( self::OPTION_NAME, array() );
		$previous = is_array( $previous ) ? $previous : array();
		$stored   = $settings;
		unset( $stored['post_types'], $stored['taxonomies'], $stored['structure'] );
		$stored['post_structures'] = $settings['post_structures'] ?? array();
		$stored['term_structures'] = $settings['term_structures'] ?? array();
		$stored                    = $this->preserve_unavailable_settings( $stored, $previous );
		if ( in_array( 'post', $settings['post_types'], true ) ) {
			$stored['post_types'][] = 'post';
			$stored['structure']    = $settings['structure'];
		}
		if ( $previous === $stored ) {
			$this->prime_settings_cache( $settings );
			return true;
		}

		if ( ! update_option( self::OPTION_NAME, $stored ) ) {
			add_settings_error( self::OPTION_NAME, 'ptid_save_failed', __( 'Could not save permalink settings.', 'slug-free-permalinks' ) );
			return false;
		}

		$this->prime_settings_cache( $settings );
		if ( $this->native_migration_pending_refresh ) {
			// Other plugins registered their permastructs before the native front changed.
			$this->register_rewrite_rules();
			delete_option( self::REWRITE_SIGNATURE_OPTION );
			$this->rewrite_rules_flush_pending = false;
		} else {
			$this->register_rewrite_rules();
			$this->flush_pending_rewrite_rules();
		}
		return true;
	}

	/**
	 * Retains saved settings for content types that are temporarily unavailable.
	 *
	 * @param array $stored   Validated settings to persist.
	 * @param array $previous Previously saved settings.
	 * @return array Settings including inactive targets.
	 */
	private function preserve_unavailable_settings( array $stored, array $previous ): array {
		foreach ( array(
			'post_structures' => false,
			'term_structures' => true,
		) as $group => $taxonomy ) {
			$types          = $taxonomy ? 'taxonomies' : 'post_types';
			$fields         = $taxonomy ? 'term_fields' : 'custom_fields';
			$objects        = $taxonomy ? $this->get_available_taxonomies() : $this->get_available_post_types();
			$excluded       = $taxonomy ? array( 'post_format' ) : array( 'post', 'page', 'attachment' );
			$available      = array_fill_keys( array_merge( array_keys( $objects ), $excluded ), true );
			$old_structures = isset( $previous[ $group ] ) && is_array( $previous[ $group ] ) ? $previous[ $group ] : array();
			$inactive       = array_diff_key( $old_structures, $available );
			$legacy         = array();
			if ( ! isset( $previous[ $group ] ) || ! is_array( $previous[ $group ] ) ) {
				$legacy = array_diff( $this->sanitize_enabled_items( $previous[ $types ] ?? array() ), array_keys( $available ) );
			}
			$inactive_names  = array_merge( array_keys( $inactive ), $legacy );
			$inactive_fields = array_intersect_key(
				$this->normalize_custom_fields( $previous[ $fields ] ?? array(), $inactive_names ),
				array_flip( $inactive_names )
			);
			foreach ( $legacy as $name ) {
				$base              = $taxonomy ? '%taxonomy%' : '%post_type%';
				$tag               = isset( $inactive_fields[ $name ] ) ? '%custom_field%' : ( $taxonomy ? '%term_id%' : '%post_id%' );
				$separator         = 'hyphen' === $this->sanitize_structure( $previous['structure'] ?? 'slash' ) ? '-' : '/';
				$inactive[ $name ] = '/' . $base . $separator . $tag;
			}
			foreach ( $inactive as $name => $value ) {
				if ( is_string( $name ) && sanitize_key( $name ) === $name && is_string( $value ) && null !== $this->compile_content_structure( $value, $name, $taxonomy ) ) {
					if ( str_contains( $value, '%custom_field%' ) && ! isset( $inactive_fields[ $name ] ) ) {
						continue;
					}
					$stored[ $group ][ $name ] = $value;
					if ( isset( $inactive_fields[ $name ] ) ) {
						$stored[ $fields ][ $name ] = $inactive_fields[ $name ];
					}
				}
			}
			if ( isset( $stored[ $fields ] ) ) {
				ksort( $stored[ $fields ] );
			}
		}
		return $stored;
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
	 * Adds an optional sponsorship link to this plugin's metadata row.
	 *
	 * @param array  $links Existing plugin metadata links.
	 * @param string $file  Plugin file relative to the plugins directory.
	 * @return array Filtered metadata links.
	 */
	public function add_sponsor_link( array $links, string $file ): array {
		if ( plugin_basename( __FILE__ ) === $file ) {
			$links[] = '<a href="' . esc_url( 'https://github.com/sponsors/1008k' ) . '">' . esc_html__( 'Sponsor', 'slug-free-permalinks' ) . '</a>';
		}

		return $links;
	}

	/**
	 * Sanitizes submitted plugin settings.
	 *
	 * @param mixed       $input            Submitted setting value.
	 * @param string|null $native_structure Submitted native structure, or null to use the saved structure.
	 * @return array Sanitized settings.
	 */
	public function sanitize_settings( $input, ?string $native_structure = null ): array {
		return $this->validate_settings( $input, $native_structure ) ?? $this->get_settings();
	}

	/**
	 * Validates the whole submission before either settings group is saved.
	 *
	 * @param mixed       $input            Submitted setting value.
	 * @param string|null $native_structure Submitted native structure.
	 * @param array       $taxonomy_bases   Submitted native taxonomy bases.
	 * @return array|null Valid settings, or null on rejection.
	 */
	private function validate_settings( $input, ?string $native_structure, array $taxonomy_bases = array() ): ?array {
		$previous = $this->get_settings();
		// Keep the old route if the automatic migration could not be persisted.
		if ( in_array( 'post', $previous['post_types'], true ) ) {
			add_settings_error( self::OPTION_NAME, 'ptid_migration_pending', __( 'The previous permalink settings could not be migrated. Reload this page and try again before saving.', 'slug-free-permalinks' ) );
			return null;
		}
		if ( ! is_array( $input ) ) {
			return null;
		}

		foreach ( array( 'custom_fields', 'term_fields' ) as $field_group ) {
			if ( isset( $input[ $field_group ] ) && ! is_array( $input[ $field_group ] ) ) {
				return null;
			}
		}

		// Structure input is authoritative for each content group.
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
			$input[ $group ] = array_intersect_key( $input[ $group ], $objects );
			$input[ $types ] = array();
			foreach ( $objects as $name => $object ) {
				if ( ! $taxonomy && 'post' === $name ) {
					continue;
				}
				$value = $input[ $group ][ $name ] ?? '';
				if ( is_string( $value ) ) {
					$value = trim( $value );
					if ( '' !== $value && ! str_starts_with( $value, '/' ) ) {
						$value = '/' . $value;
					}
					$input[ $group ][ $name ] = $value;
				}
				if ( '' === $value ) {
					unset( $input[ $group ][ $name ], $input[ $fields ][ $name ] );
					continue;
				}
				$route = is_string( $value ) ? $this->compile_content_structure( $value, $name, $taxonomy, $taxonomy_bases ) : null;
				if ( null === $route ) {
					add_settings_error( self::OPTION_NAME, 'ptid_invalid_structure', __( 'Enter a valid permalink structure with a fixed prefix and one or more distinct identifier tags.', 'slug-free-permalinks' ) );
					return null;
				}
				if ( in_array( '%custom_field%', $route['tags'], true ) ) {
					if ( ! isset( $this->normalize_custom_fields( $input[ $fields ] ?? array(), array( $name ) )[ $name ] ) ) {
						add_settings_error( self::OPTION_NAME, 'ptid_invalid_meta_key', __( 'Enter a valid custom field name for each selected custom field identifier.', 'slug-free-permalinks' ) );
						return null;
					}
				} else {
					unset( $input[ $fields ][ $name ] );
				}
				$input[ $types ][] = $name;
			}
		}
		$settings               = $this->normalize_settings( $input, $taxonomy_bases );
		$settings['post_types'] = array_values( array_diff( $settings['post_types'], array( 'post' ) ) );

		$native_key       = $input['custom_fields']['post']['key'] ?? '';
		$native_structure = $native_structure ?? (string) get_option( 'permalink_structure' );
		if ( ( '' !== $native_key || str_contains( $native_structure, '%custom_field%' ) ) && ! isset( $settings['custom_fields']['post'] ) ) {
			add_settings_error( self::OPTION_NAME, 'ptid_invalid_meta_key', __( 'Enter a valid custom field name for each selected custom field identifier.', 'slug-free-permalinks' ) );
			return null;
		}

		$routes = array();
		$native = $this->compile_content_structure( $native_structure, 'post', false );
		if ( null !== $native ) {
			$routes[] = $native;
		}
		foreach ( array(
			'post_structures' => false,
			'term_structures' => true,
		) as $group => $taxonomy ) {
			foreach ( $settings[ $group ] ?? array() as $name => $value ) {
				$route = $this->compile_content_structure( $value, $name, $taxonomy, $taxonomy_bases );
				foreach ( $routes as $other ) {
					// Conservatively reject routes with overlapping literal prefixes and suffixes.
					$prefix_overlap = str_starts_with( $route['prefix'], $other['prefix'] ) || str_starts_with( $other['prefix'], $route['prefix'] );
					$suffix_overlap = str_ends_with( $route['suffix'], $other['suffix'] ) || str_ends_with( $other['suffix'], $route['suffix'] );
					if ( $prefix_overlap && $suffix_overlap ) {
						add_settings_error( self::OPTION_NAME, 'ptid_structure_conflict', __( 'Two content types use conflicting permalink structures.', 'slug-free-permalinks' ) );
						return null;
					}
				}
				$routes[] = $route;
			}
		}

		$conflicts = $this->get_route_slug_conflicts( $settings['post_types'], $settings['taxonomies'], $taxonomy_bases );

		if ( array() !== $conflicts ) {
			$this->add_route_slug_conflict_errors( $conflicts );
			return null;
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
		$website_url            = str_starts_with( get_user_locale(), 'ja' )
			? 'https://happas.jp/slug-free-permalinks/'
			: 'https://happas.jp/en/slug-free-permalinks/';
		?>
		<div class="ptid-settings-intro">
			<p><?php echo esc_html__( 'Regular posts use the WordPress permalink structure above. Leave a content structure empty to keep its default URL.', 'slug-free-permalinks' ); ?></p>
			<p><?php esc_html_e( 'Visit the official website for documentation and configuration examples. Reviews and support for continued development are welcome.', 'slug-free-permalinks' ); ?></p>
			<ul class="ptid-resource-links">
				<li><a href="<?php echo esc_url( $website_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Website', 'slug-free-permalinks' ); ?></a></li>
				<li><a href="https://wordpress.org/support/plugin/slug-free-permalinks/reviews/#new-post" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Review', 'slug-free-permalinks' ); ?></a></li>
				<li><a href="https://github.com/sponsors/1008k" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Sponsor', 'slug-free-permalinks' ); ?></a></li>
			</ul>
		</div>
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
						<?php $this->render_custom_field_inputs( 'ptid-native', self::OPTION_NAME . '[custom_fields][post]', $native_field, false, 'post' ); ?>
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
							$tags        = $is_taxonomy ? array( '%taxonomy%', '%term_id%', '%term_slug%', '%custom_field%' ) : array( '%post_type%', '%post_id%', '%postname%', '%custom_field%' );
							?>
							<?php foreach ( $objects as $name => $object ) : ?>
								<?php
								$field = $settings[ $fields ][ $name ] ?? array();
								$value = '';
								if ( in_array( $name, $settings[ $group ], true ) ) {
									$route = $this->get_content_route( $name, $is_taxonomy );
									if ( null !== $route ) {
										$value = $settings[ $structures ][ $name ] ?? ( '/' . $route['structure'] );
									}
								}
								$id   = 'ptid-' . $group . '-' . $name;
								$base = $is_taxonomy ? $this->get_taxonomy_route_slug( $name ) : $this->get_post_type_route_slug( $name );
								?>
								<p>
									<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $object->labels->singular_name . ' (' . $name . ')' ); ?></label><br />
									<input type="text" class="regular-text code" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::OPTION_NAME . '[' . $structures . '][' . $name . ']' ); ?>" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php esc_attr_e( 'Default', 'slug-free-permalinks' ); ?>" data-ptid-preview="<?php echo esc_attr( $base ); ?>" data-ptid-type="<?php echo esc_attr( $is_taxonomy ? 'term' : 'post' ); ?>" aria-describedby="<?php echo esc_attr( $id . '-preview' ); ?>" />
								</p>
								<p class="description ptid-url-preview" id="<?php echo esc_attr( $id . '-preview' ); ?>" hidden><?php esc_html_e( 'Example URL:', 'slug-free-permalinks' ); ?> <span></span></p>
								<fieldset class="ptid-structure-tags hide-if-no-js" data-ptid-target="<?php echo esc_attr( $id ); ?>">
									<legend><?php esc_html_e( 'Available tags:', 'slug-free-permalinks' ); ?></legend>
									<?php foreach ( $tags as $tag ) : ?>
										<button type="button" class="button button-secondary" data-ptid-tag="<?php echo esc_attr( $tag ); ?>" aria-controls="<?php echo esc_attr( $id ); ?>" aria-pressed="<?php echo str_contains( $value, $tag ) ? 'true' : 'false'; ?>"><?php echo esc_html( $tag ); ?></button>
									<?php endforeach; ?>
								</fieldset>
								<details class="ptid-field-settings" <?php echo str_contains( $value, '%custom_field%' ) ? 'open' : ''; ?>>
									<summary><?php esc_html_e( 'Custom field settings', 'slug-free-permalinks' ); ?></summary>
									<?php $this->render_custom_field_inputs( $id, self::OPTION_NAME . '[' . $fields . '][' . $name . ']', $field, $is_taxonomy, $name ); ?>
								</details>
							<?php endforeach; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( $custom_targets_enabled ) : ?>
			<p class="description"><?php echo esc_html__( 'Custom post types and taxonomies are not controlled by the regular WordPress post permalink setting. Check their rewrite settings before deactivating the plugin.', 'slug-free-permalinks' ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Loads the small progressive enhancement on the native settings screen only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_permalink_assets( string $hook ): void {
		if ( 'options-permalink.php' !== $hook ) {
			return;
		}

		wp_enqueue_style( 'ptid-permalink-settings', plugins_url( 'assets/settings.css', __FILE__ ), array(), self::PLUGIN_VERSION );
		wp_enqueue_script(
			'ptid-permalink-settings',
			plugins_url( 'assets/settings.js', __FILE__ ),
			array( 'common' ),
			self::PLUGIN_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		wp_localize_script(
			'ptid-permalink-settings',
			'ptidPreview',
			array(
				'home'    => trailingslashit( home_url() ),
				'label'   => __( 'Example URL:', 'slug-free-permalinks' ),
				'default' => __( 'Use the default WordPress URL.', 'slug-free-permalinks' ),
			)
		);
	}

	/**
	 * Suggests existing meta keys from a bounded sample of the selected content type.
	 *
	 * Only called when rendering the administrator's permalink settings.
	 * Values are never selected, and the list is not a validation whitelist.
	 *
	 * @param string $content_type Registered post type or taxonomy.
	 * @param bool   $taxonomy     Whether to sample terms.
	 * @return array Suggested field names.
	 */
	private function get_custom_field_suggestions( string $content_type, bool $taxonomy ): array {
		global $wpdb;

		// Limit the sampled objects before reading their metadata, not just the returned keys.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded, fresh admin-only key suggestions; core has no equivalent scoped key-list API.
		if ( $taxonomy ) {
			$keys = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT m.meta_key
					FROM (SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s ORDER BY term_id DESC LIMIT 100) AS recent
					INNER JOIN {$wpdb->termmeta} AS m ON m.term_id = recent.term_id
					WHERE m.meta_key <> ''
					ORDER BY m.meta_key LIMIT 100",
					$content_type
				)
			);
		} else {
			$keys = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT m.meta_key
					FROM (SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status NOT IN ('trash', 'auto-draft') ORDER BY ID DESC LIMIT 100) AS recent
					INNER JOIN {$wpdb->postmeta} AS m ON m.post_id = recent.ID
					WHERE m.meta_key <> ''
					ORDER BY m.meta_key LIMIT 100",
					$content_type
				)
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return array_values(
			array_filter(
				$keys,
				static fn( string $key ): bool => strlen( $key ) <= 255 && sanitize_text_field( $key ) === $key
			)
		);
	}

	/**
	 * Renders the shared custom field and fallback controls.
	 *
	 * @param string $id       Input ID prefix.
	 * @param string $name     Input name prefix.
	 * @param array  $field    Saved field settings.
	 * @param bool   $taxonomy     Whether the controls configure a taxonomy.
	 * @param string $content_type Registered post type or taxonomy.
	 */
	private function render_custom_field_inputs( string $id, string $name, array $field, bool $taxonomy, string $content_type ): void {
		$suggestions = $this->get_custom_field_suggestions( $content_type, $taxonomy );
		?>
		<div class="ptid-field-controls">
			<p>
				<label for="<?php echo esc_attr( $id . '-key' ); ?>"><?php esc_html_e( 'Custom field name', 'slug-free-permalinks' ); ?></label><br />
				<input type="text" class="regular-text" id="<?php echo esc_attr( $id . '-key' ); ?>" name="<?php echo esc_attr( $name . '[key]' ); ?>" value="<?php echo esc_attr( $field['key'] ?? '' ); ?>" list="<?php echo esc_attr( $id . '-keys' ); ?>" />
				<datalist id="<?php echo esc_attr( $id . '-keys' ); ?>">
					<?php foreach ( $suggestions as $key ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>"></option>
					<?php endforeach; ?>
				</datalist>
			</p>
			<p>
				<label for="<?php echo esc_attr( $id . '-fallback' ); ?>"><?php esc_html_e( 'Fallback identifier', 'slug-free-permalinks' ); ?></label><br />
				<select id="<?php echo esc_attr( $id . '-fallback' ); ?>" name="<?php echo esc_attr( $name . '[fallback]' ); ?>">
					<option value="id" <?php selected( $field['fallback'] ?? 'id', 'id' ); ?>><?php /* translators: %s: Literal permalink tag. */ printf( esc_html__( 'ID (%s)', 'slug-free-permalinks' ), esc_html( $taxonomy ? '%term_id%' : '%post_id%' ) ); ?></option>
					<option value="slug" <?php selected( $field['fallback'] ?? 'id', 'slug' ); ?>><?php /* translators: %s: Literal permalink tag. */ printf( esc_html__( 'Slug (%s)', 'slug-free-permalinks' ), esc_html( $taxonomy ? '%term_slug%' : '%postname%' ) ); ?></option>
				</select>
			</p>
		</div>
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
	 * Supplies a missing post name after core has resolved the request to a 404.
	 *
	 * @param WP $wp Current WordPress request.
	 */
	public function prepare_slug_redirect( WP $wp ): void {
		$this->slug_redirect_home = '';
		if ( ! is_404() || get_query_var( 'name' ) || get_query_var( 'ptid_custom_not_found' ) || ! $this->is_canonical_redirect_request() ) {
			return;
		}

		$structure = (string) get_option( 'permalink_structure' );
		if ( ! str_contains( $structure, '%post_type%' ) && ! str_contains( $structure, '%custom_field%' ) ) {
			return;
		}

		// A missing page or unmatched path may be a post slug; other routes retain their 404.
		$matched = array();
		parse_str( (string) $wp->matched_query, $matched );
		if ( array_diff( array_keys( array_filter( $matched ) ), array( 'pagename', 'lang' ) ) || array_diff( array_keys( array_filter( $wp->query_vars ) ), array( 'error', 'pagename', 'lang' ) ) ) {
			return;
		}

		$current = wp_parse_url( $this->get_current_request_url() );
		if ( ! is_array( $current ) || empty( $current['path'] ) ) {
			return;
		}
		parse_str( (string) ( $current['query'] ?? '' ), $args );
		if ( array_intersect( array_keys( $args ), array_merge( $wp->public_query_vars, $wp->private_query_vars, array( 'rest_route' ) ) ) ) {
			return;
		}

		$home     = (string) get_option( 'home' );
		$language = function_exists( 'pll_current_language' ) ? pll_current_language( 'slug' ) : false;
		if ( $language && function_exists( 'pll_home_url' ) ) {
			$home = (string) pll_home_url( $language );
		}
		$base = wp_parse_url( $home );
		if ( ! is_array( $base ) || strtolower( $current['host'] ?? '' ) !== strtolower( $base['host'] ?? '' ) || ( $current['port'] ?? null ) !== ( $base['port'] ?? null ) ) {
			return;
		}
		$prefix = rtrim( (string) ( $base['path'] ?? '' ), '/' ) . '/';
		$path   = (string) $current['path'];
		if ( ! str_starts_with( $path, $prefix ) ) {
			return;
		}
		$segment = rawurldecode( untrailingslashit( substr( $path, strlen( $prefix ) ) ) );
		$slug    = sanitize_title( $segment );
		if ( '' === $slug || '.' === $segment || '..' === $segment || str_contains( $segment, '/' ) || str_contains( $segment, '\\' ) || rawurldecode( $slug ) !== $segment || get_page_by_path( $slug, OBJECT, 'page' ) ) {
			return;
		}

		$this->slug_redirect_home = $home;
		set_query_var( 'name', $slug );
		set_query_var( 'post_type', 'post' );
	}

	/**
	 * Temporary administrator-only diagnostics for the test site.
	 */
	public function debug_slug_redirect(): void {
		if ( ! isset( $_GET['sfp_debug'] ) || ! current_user_can( 'manage_options' ) || 'xs956904.xsrv.jp' !== wp_parse_url( (string) get_option( 'home' ), PHP_URL_HOST ) ) {
			return;
		}

		$slug    = (string) get_query_var( 'name' );
		$id      = $this->lookup_post_slug( $slug, 'post' );
		$target  = $id ? get_permalink( $id ) : false;
		$current = $this->get_current_request_url();
		$pre     = apply_filters( 'pre_redirect_guess_404_permalink', null );
		$data    = array(
			'404'              => is_404(),
			'eligible'         => $this->is_canonical_redirect_request(),
			'prepared'         => '' !== $this->slug_redirect_home,
			'name'             => '' !== $slug,
			'custom_404'       => (bool) get_query_var( 'ptid_custom_not_found' ),
			'lookup'           => $id > 0,
			'public_same_home' => $id > 0 && $this->is_slug_redirect_post( $id ),
			'exact'            => $id > 0 && get_post_field( 'post_name', $id, 'raw' ) === $slug,
			'guess_enabled'    => false !== apply_filters( 'do_redirect_guess_404_permalink', true ),
			'guess_override'   => null === $pre ? 'none' : ( false === $pre ? 'false' : gettype( $pre ) ),
			'core_hook'        => false !== has_action( 'template_redirect', 'redirect_canonical' ),
			'core_guess'       => (bool) redirect_guess_404_permalink(),
			'fallback_target'  => (bool) $this->get_current_slug_redirect_target(),
			'own_filter'       => $target && (bool) $this->filter_slug_canonical_redirect( $target, $current ),
			'all_filters'      => $target && (bool) apply_filters( 'redirect_canonical', $target, $current ),
		);
		global $wp_filter;
		$data['guess_callbacks'] = array();
		$hook                    = $wp_filter['do_redirect_guess_404_permalink'] ?? null;
		if ( $hook instanceof WP_Hook ) {
			foreach ( $hook->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $entry ) {
					$callback = $entry['function'];
					try {
						if ( is_array( $callback ) ) {
							$reflection = new ReflectionMethod( $callback[0], $callback[1] );
						} elseif ( is_string( $callback ) && str_contains( $callback, '::' ) ) {
							$reflection = new ReflectionMethod( $callback );
						} elseif ( is_object( $callback ) && ! ( $callback instanceof Closure ) ) {
							$reflection = new ReflectionMethod( $callback, '__invoke' );
						} else {
							$reflection = new ReflectionFunction( $callback );
						}
						$file                      = $reflection->getFileName();
						$data['guess_callbacks'][] = array(
							'priority' => $priority,
							'callback' => $reflection instanceof ReflectionMethod ? $reflection->getDeclaringClass()->getName() . '::' . $reflection->getName() : $reflection->getName(),
							'file'     => $file ? str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $file ) ) : null,
							'line'     => $reflection->getStartLine(),
						);
					} catch ( ReflectionException $e ) {
						$data['guess_callbacks'][] = array(
							'priority' => $priority,
							'callback' => 'unresolved',
						);
					}
				}
			}
		}

		// Only simulate core's redirect, without sending a Location header.
		if ( '' !== $this->slug_redirect_home && is_404() && $this->is_canonical_redirect_request() ) {
			add_filter( 'do_redirect_guess_404_permalink', '__return_true', PHP_INT_MAX );
			try {
				$data['forced_core_guess']          = redirect_guess_404_permalink();
				$data['forced_core_canonical']      = redirect_canonical( $current, false );
				$data['forced_core_matches_target'] = is_string( $data['forced_core_canonical'] ) && $target && url_to_postid( $data['forced_core_canonical'] ) === $id;
			} finally {
				remove_filter( 'do_redirect_guess_404_permalink', '__return_true', PHP_INT_MAX );
			}
		}
		nocache_headers();
		wp_send_json( $data );
	}

	/**
	 * Restricts the additional core slug lookup to exact matches.
	 *
	 * @param bool $strict Existing strict-match setting.
	 * @return bool Whether core should require an exact slug.
	 */
	public function filter_strict_slug_redirect( $strict ) {
		return '' !== $this->slug_redirect_home ? true : $strict;
	}

	/**
	 * Checks that a core redirect candidate is public and in the same language home.
	 *
	 * @param int $id Candidate post ID.
	 * @return bool Whether the candidate is safe to redirect to.
	 */
	private function is_slug_redirect_post( int $id ): bool {
		$post = get_post( $id );
		if ( ! ( $post instanceof WP_Post ) || 'post' !== $post->post_type || 'publish' !== $post->post_status || ! is_post_publicly_viewable( $post ) ) {
			return false;
		}
		$home   = $this->get_polylang_home_url_for_post( $id );
		$target = get_permalink( $post );
		return ! $this->should_redirect_to_target( $this->slug_redirect_home, '' !== $home ? $home : (string) get_option( 'home' ) ) && is_string( $target ) && $id === url_to_postid( $target );
	}

	/**
	 * Validates the current-slug destination returned by core.
	 *
	 * @param string|false $target Canonical redirect URL.
	 * @param string       $requested_url URL being checked by core.
	 * @return string|false Canonical redirect URL or veto.
	 */
	public function filter_slug_canonical_redirect( $target, string $requested_url ) {
		if ( '' === $this->slug_redirect_home || ! $target ) {
			return $target;
		}
		if ( $this->should_redirect_to_target( $this->get_current_request_url(), $requested_url ) ) {
			return false;
		}
		$id = url_to_postid( $target );
		return $id && $this->is_slug_redirect_post( $id ) && get_post_field( 'post_name', $id, 'raw' ) === get_query_var( 'name' ) ? $target : false;
	}

	/**
	 * Validates the old-slug destination selected by core.
	 *
	 * @param int $id Candidate post ID.
	 * @return int Post ID or zero to veto.
	 */
	public function filter_old_slug_redirect_post_id( $id ) {
		return '' === $this->slug_redirect_home || ( $id && $this->is_slug_redirect_post( (int) $id ) ) ? $id : 0;
	}

	/**
	 * Returns an exact current-slug destination when core did not redirect.
	 *
	 * @return string|false Canonical post URL or false.
	 */
	private function get_current_slug_redirect_target() {
		if ( '' === $this->slug_redirect_home || ! is_404() || false === apply_filters( 'do_redirect_guess_404_permalink', true ) ) {
			return false;
		}

		// Respect explicit overrides of the core guess before attempting an exact lookup.
		$pre = apply_filters( 'pre_redirect_guess_404_permalink', null );
		if ( null !== $pre ) {
			return is_string( $pre ) && '' !== $pre ? $pre : false;
		}

		$slug = (string) get_query_var( 'name' );
		$id   = $this->lookup_post_slug( $slug, 'post' );
		return $id && $this->is_slug_redirect_post( $id ) && get_post_field( 'post_name', $id, 'raw' ) === $slug ? get_permalink( $id ) : false;
	}

	/**
	 * Complements core canonical redirects for exact current slugs and matched ID routes.
	 */
	public function redirect_canonical_fallback(): void {
		if ( ! $this->is_canonical_redirect_request() ) {
			return;
		}

		if ( is_404() ) {
			$target = $this->get_current_slug_redirect_target();
			if ( is_string( $target ) && '' !== $target ) {
				$this->send_canonical_redirect( $target );
			}
			return;
		}

		if ( ! $this->secondary_identifier_redirect ) {
			return;
		}

		$object = get_queried_object();
		if ( is_singular() && $object instanceof WP_Post ) {
			if ( ! is_post_publicly_viewable( $object ) && ! ( 'private' === $object->post_status && current_user_can( 'read_post', $object->ID ) ) ) {
				return;
			}
			$target = get_permalink( $object );
		} elseif ( ( is_category() || is_tag() || is_tax() ) && $object instanceof WP_Term && in_array( $object->taxonomy, $this->get_enabled_taxonomies(), true ) ) {
			$target = get_term_link( $object );
		} else {
			return;
		}

		if ( is_string( $target ) && '' !== $target ) {
			$this->send_canonical_redirect( $target );
		}
	}

	/**
	 * Sends a canonical fallback redirect while respecting core's redirect filter.
	 *
	 * @param string $target Canonical destination URL.
	 */
	private function send_canonical_redirect( string $target ): void {
		$current = $this->get_current_request_url();
		if ( '' === $current ) {
			return;
		}
		$target = $this->append_current_query_args( $target, $current );
		if ( ! $this->should_redirect_to_target( $current, $target ) ) {
			return;
		}
		$target = apply_filters( 'redirect_canonical', $target, $current );
		if ( is_string( $target ) && '' !== $target && $this->should_redirect_to_target( $current, $target ) && wp_safe_redirect( $target, 301, 'Slug-Free Permalinks' ) ) {
			exit;
		}
	}

	/**
	 * Checks whether a regular front-end request may be redirected.
	 *
	 * @return bool Whether the request is eligible.
	 */
	private function is_canonical_redirect_request(): bool {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		return in_array( $method, array( 'get', 'head' ), true ) && ! is_admin() && ! is_search() && ! is_feed() && ! is_preview() && ! is_embed() && ! is_trackback() && ! is_paged() && get_query_var( 'page' ) <= 1 && get_query_var( 'cpage' ) <= 0 && ! headers_sent();
	}

	/**
	 * Returns the default plugin settings.
	 *
	 * @return array Default settings.
	 */
	private static function default_settings(): array {
		return array(
			'structure'     => 'slash',
			'post_types'    => array(),
			'taxonomies'    => array(),
			'custom_fields' => array(),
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
		return $this->get_settings()['post_types'];
	}

	/**
	 * Returns enabled public taxonomy names.
	 *
	 * @return array Enabled taxonomy names.
	 */
	private function get_enabled_taxonomies(): array {
		return $this->get_settings()['taxonomies'];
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
	 * @param string $taxonomy       Taxonomy name.
	 * @param array  $taxonomy_bases Pending native taxonomy bases.
	 * @return string Route slug.
	 */
	private function get_taxonomy_route_slug( string $taxonomy, array $taxonomy_bases = array() ): string {
		// Core updates these options independently of taxonomy registration.
		if ( 'category' === $taxonomy || 'post_tag' === $taxonomy ) {
			$base = trim( (string) ( $taxonomy_bases[ $taxonomy ] ?? get_option( 'category' === $taxonomy ? 'category_base' : 'tag_base' ) ), '/' );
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
	 * @param array  $taxonomy_bases Pending native taxonomy bases.
	 * @return array|null Compiled structure, or null for unsupported input.
	 */
	private function compile_content_structure( string $structure, string $name, bool $taxonomy, array $taxonomy_bases = array() ): ?array {
		$base_tag = $taxonomy ? '%taxonomy%' : '%post_type%';
		$base     = $taxonomy ? $this->get_taxonomy_route_slug( $name, $taxonomy_bases ) : $this->get_post_type_route_slug( $name );
		$tags     = $taxonomy ? array( '%term_id%', '%term_slug%', '%custom_field%' ) : array( '%post_id%', '%postname%', '%custom_field%' );

		if ( strlen( $structure ) > 200 || ! str_starts_with( $structure, '/' ) || str_contains( $structure, '//' ) ) {
			return null;
		}
		$expanded = trim( str_replace( $base_tag, $base, $structure ), '/' );
		$key      = ( $taxonomy ? 'term:' : 'post:' ) . $expanded;
		if ( isset( $this->compiled_routes[ $key ] ) ) {
			return $this->compiled_routes[ $key ];
		}
		preg_match_all( '/%[^%]+%/', $expanded, $matches );
		$used = $matches[0];
		if ( empty( $used ) || count( $used ) !== count( array_unique( $used ) ) || array_diff( $used, $tags ) ) {
			return null;
		}

		$parts   = preg_split( '/(%[^%]+%)/', $expanded, -1, PREG_SPLIT_DELIM_CAPTURE );
		$prefix  = $parts[0];
		$suffix  = end( $parts );
		$literal = str_replace( $used, 'identifier', $expanded );
		if ( '' === $prefix || ! preg_match( '#\\A[A-Za-z0-9._~/-]+\\z#D', $literal ) || preg_match( '#(?:^|/)(?:\\.{1,2})(?:/|$)|//#', $literal ) ) {
			return null;
		}

		// Multiple identifiers in one segment are supported only as ID-slug or slug-ID.
		foreach ( explode( '/', $expanded ) as $segment ) {
			preg_match_all( '/%[^%]+%/', $segment, $segment_matches );
			if ( count( $segment_matches[0] ) > 1 && ! in_array( $segment, array( $tags[0] . '-' . $tags[1], $tags[1] . '-' . $tags[0] ), true ) ) {
				return null;
			}
		}

		$priority = array( $tags[0], '%custom_field%', $tags[1] );
		$primary  = array_values( array_intersect( $priority, $used ) );

		$this->compiled_routes[ $key ] = array(
			'prefix'    => $prefix,
			'suffix'    => $suffix,
			'tag'       => $primary[0],
			'tags'      => $used,
			'structure' => $expanded,
		);

		return $this->compiled_routes[ $key ];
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
		$pattern = '';
		foreach ( preg_split( '/(%[^%]+%)/', $route['structure'], -1, PREG_SPLIT_DELIM_CAPTURE ) as $part ) {
			if ( ! in_array( $part, $route['tags'], true ) ) {
				$pattern .= preg_quote( $part, '#' );
				continue;
			}
			$identifier = match ( $part ) {
				'%post_id%', '%term_id%' => '[0-9]+',
				'%postname%', '%term_slug%' => '[^/]+',
				default => '[A-Za-z0-9._~-]+',
			};
			$pattern .= $part === $route['tag'] ? $exclude . '(' . $identifier . ')' : '(?:' . $identifier . ')';
		}
		return $pattern;
	}

	/**
	 * Finds duplicate rewrite slugs among selected content types.
	 *
	 * @param array $post_types Enabled post type names.
	 * @param array $taxonomies Enabled taxonomy names.
	 * @param array $taxonomy_bases Pending native taxonomy bases.
	 * @return array Conflicts keyed by rewrite slug.
	 */
	private function get_route_slug_conflicts( array $post_types, array $taxonomies, array $taxonomy_bases = array() ): array {
		$routes = array();

		foreach ( $post_types as $post_type ) {
			$routes[ $this->get_post_type_route_slug( $post_type ) ][] = $post_type;
		}

		foreach ( $taxonomies as $taxonomy ) {
			$routes[ $this->get_taxonomy_route_slug( $taxonomy, $taxonomy_bases ) ][] = $taxonomy;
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
	 * @param array $taxonomy_bases Pending native taxonomy bases.
	 * @return array Normalized settings.
	 */
	private function normalize_settings( array $settings, array $taxonomy_bases = array() ): array {
		$defaults   = self::default_settings();
		$post_types = array_keys( $this->get_available_post_types() );
		$taxonomies = array_keys( $this->get_available_taxonomies() );

		$normalized = array(
			'structure'  => $this->sanitize_structure( $settings['structure'] ?? $defaults['structure'] ),
			'post_types' => $this->sanitize_enabled_items(
				$settings['post_types'] ?? $defaults['post_types'],
				$post_types
			),
			'taxonomies' => $this->sanitize_enabled_items(
				$settings['taxonomies'] ?? $defaults['taxonomies'],
				$taxonomies
			),
		);
		// Explicit structures determine enabled targets. Legacy lists are read only for migration.
		if ( isset( $settings['post_structures'] ) && is_array( $settings['post_structures'] ) ) {
			$names                    = array_diff( array_keys( $settings['post_structures'] ), array( 'post' ) );
			$normalized['post_types'] = array_values(
				array_unique(
					array_merge(
						array_intersect( $normalized['post_types'], array( 'post' ) ),
						$this->sanitize_enabled_items( $names, $post_types )
					)
				)
			);
		}
		if ( isset( $settings['term_structures'] ) && is_array( $settings['term_structures'] ) ) {
			$normalized['taxonomies'] = $this->sanitize_enabled_items( array_keys( $settings['term_structures'] ), $taxonomies );
		}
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
				if ( null === $value && isset( $settings[ $group ] ) && is_array( $settings[ $group ] ) ) {
					continue;
				}
				if ( null === $value ) {
					$base  = $taxonomy ? $this->get_taxonomy_route_slug( $name, $taxonomy_bases ) : $this->get_post_type_route_slug( $name );
					$tag   = isset( $fields[ $name ] ) ? '%custom_field%' : ( $taxonomy ? '%term_id%' : '%post_id%' );
					$value = '/' . $base . ( 'hyphen' === $normalized['structure'] ? '-' : '/' ) . $tag;
				}
				if ( ! is_string( $value ) ) {
					continue;
				}
				$route = $this->compile_content_structure( $value, $name, $taxonomy, $taxonomy_bases );
				if ( null !== $route && ( ! in_array( '%custom_field%', $route['tags'], true ) || isset( $fields[ $name ] ) ) ) {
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
	 * Returns the current request URL.
	 *
	 * @return string Current request URL, or an empty string.
	 */
	private function get_current_request_url(): string {
		$request_uri = isset( $_SERVER['REQUEST_URI'] )
			? esc_url_raw( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) )
			: '';
		$host        = isset( $_SERVER['HTTP_HOST'] )
			? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_HOST'] ) )
			: '';

		if ( ! str_starts_with( $request_uri, '/' ) || str_starts_with( $request_uri, '//' ) || '' === $host ) {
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

		$host  = strtolower( (string) ( $parts['host'] ?? '' ) ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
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
	 * @param array $configuration Current rewrite configuration.
	 */
	private function register_rewrite_rules_for( array $configuration ): void {
		$this->remove_plugin_rewrite_rules();

		if ( ! $configuration['enabled'] ) {
			return;
		}

		global $wp_rewrite;
		foreach ( $configuration['path_prefixes'] as $path_prefix ) {
			$prefix_pattern = '^';
			if ( '' !== $path_prefix ) {
				$prefix_pattern .= preg_quote( trim( $path_prefix, '/' ), '#' ) . '/';
			}

			foreach ( $configuration['post_routes'] as $post_type => $entry ) {
				$route = $entry['route'];
				if ( null === $route ) {
					continue;
				}
				$reserved = $entry['reserved'];
				$exclude  = array() === $reserved ? '' : '(?!(?:' . implode( '|', array_map( static fn( $value ) => preg_quote( $value, '#' ), $reserved ) ) . ')(?:/|$))';
				$pattern  = $prefix_pattern . $this->content_route_pattern( $route, $exclude );
				$variable = '%post_id%' === $route['tag'] ? 'p' : 'ptid_identifier';
				$query    = 'index.php?post_type=' . $post_type . '&' . $variable . '=$matches[1]&' . self::REWRITE_MARKER;
				add_rewrite_rule( $pattern . '/?$', $query, 'top' );
				add_rewrite_rule( $pattern . '/embed/?$', $query . '&embed=true', 'top' );
				add_rewrite_rule( $pattern . '/([0-9]+)/?$', $query . '&page=$matches[2]', 'top' );
				$this->register_feed_rules( $pattern, $query );
				add_rewrite_rule( $pattern . '/trackback/?$', $query . '&tb=1', 'top' );
				add_rewrite_rule( $pattern . '/' . preg_quote( $wp_rewrite->comments_pagination_base, '#' ) . '-([0-9]+)/?$', $query . '&cpage=$matches[2]', 'top' );
			}

			foreach ( $configuration['taxonomy_routes'] as $taxonomy => $route ) {
				if ( null === $route ) {
					continue;
				}
				$pattern  = $prefix_pattern . $this->content_route_pattern( $route );
				$variable = '%term_id%' === $route['tag'] ? 'ptid_term_id' : 'ptid_term_identifier';
				$query    = 'index.php?ptid_taxonomy=' . $taxonomy . '&' . $variable . '=$matches[1]&' . self::REWRITE_MARKER;
				add_rewrite_rule( $pattern . '/?$', $query, 'top' );
				add_rewrite_rule( $pattern . '/' . preg_quote( $wp_rewrite->pagination_base, '#' ) . '/([0-9]+)/?$', $query . '&paged=$matches[2]', 'top' );
				$this->register_feed_rules( $pattern, $query );
			}
		}
	}

	/**
	 * Registers the feed endpoints shared by singular and term routes.
	 *
	 * @param string $pattern Canonical route pattern.
	 * @param string $query   Canonical route query.
	 */
	private function register_feed_rules( string $pattern, string $query ): void {
		global $wp_rewrite;
		$feeds = implode( '|', array_map( static fn( $feed ) => preg_quote( $feed, '#' ), $wp_rewrite->feeds ) );
		$base  = preg_quote( $wp_rewrite->feed_base, '#' );
		add_rewrite_rule( $pattern . '/' . $base . '/(' . $feeds . ')/?$', $query . '&feed=$matches[2]', 'top' );
		add_rewrite_rule( $pattern . '/' . $base . '/?$', $query . '&feed=feed', 'top' );
		add_rewrite_rule( $pattern . '/(' . $feeds . ')/?$', $query . '&feed=$matches[2]', 'top' );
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
	 * Builds the rewrite configuration from current settings.
	 *
	 * @param array $post_types Enabled post type names.
	 * @param array $taxonomies Enabled taxonomy names.
	 * @param bool  $enabled    Whether routing is enabled.
	 * @return array Rewrite configuration.
	 */
	private function get_rewrite_configuration( array $post_types, array $taxonomies, bool $enabled ): array {
		global $wp_rewrite;
		$post_routes = array();
		foreach ( $post_types as $post_type ) {
			$post_routes[ $post_type ] = array(
				'route'    => $this->get_content_route( $post_type, false ),
				'reserved' => $this->get_reserved_cpt_identifiers( $post_type ),
			);
		}

		$taxonomy_routes = array();
		foreach ( $taxonomies as $taxonomy ) {
			$taxonomy_routes[ $taxonomy ] = $this->get_content_route( $taxonomy, true );
		}

		return array(
			'enabled'         => $enabled,
			'post_routes'     => $post_routes,
			'taxonomy_routes' => $taxonomy_routes,
			'path_prefixes'   => $this->get_rewrite_path_prefixes(),
			'feeds'           => $wp_rewrite->feeds,
			'feed_base'       => $wp_rewrite->feed_base,
			'pagination_base' => $wp_rewrite->pagination_base,
			'comments_base'   => $wp_rewrite->comments_pagination_base,
		);
	}

	/**
	 * Persists the rewrite marker version and current rewrite signature.
	 */
	private function persist_rewrite_state(): void {
		$post_types = $this->get_enabled_post_types();
		$taxonomies = $this->get_enabled_taxonomies();
		$enabled    = array() !== $post_types || array() !== $taxonomies;

		update_option( self::REWRITE_MARKER_VERSION_OPTION, self::REWRITE_MARKER_VERSION, true );
		update_option(
			self::REWRITE_SIGNATURE_OPTION,
			(string) wp_json_encode( $this->get_rewrite_configuration( $post_types, $taxonomies, $enabled ) ),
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
		$this->settings_cache  = wp_parse_args( $settings, self::default_settings() );
		$this->compiled_routes = array();

		return $this->settings_cache;
	}
}

PTID_Permalink_Plugin::bootstrap();
register_activation_hook( __FILE__, array( 'PTID_Permalink_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'PTID_Permalink_Plugin', 'deactivate' ) );

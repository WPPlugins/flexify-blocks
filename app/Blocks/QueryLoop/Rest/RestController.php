<?php
/**
 * Editor REST endpoints.
 *
 *  POST /flexify-blocks/v1/query-loop/preview   -> items for the live editor preview (uses QueryBuilder)
 *  GET  /flexify-blocks/v1/query-loop/meta-keys -> meta key suggestions for the meta-query builder
 *
 * @package FlexifyBlocks\Blocks\QueryLoop
 */

namespace FlexifyBlocks\Blocks\QueryLoop\Rest;

use FlexifyBlocks\Blocks\QueryLoop\Query\QueryBuilder;
use FlexifyBlocks\Blocks\QueryLoop\Query\QueryRunner;

defined( 'ABSPATH' ) || exit;

final class RestController {

	public static function register_routes(): void {
		register_rest_route(
			'flexify-blocks/v1',
			'/query-loop/preview',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'preview' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'args'                => array(
					'query'   => array(
						'type'    => 'object',
						'default' => array(),
					),
					'page'    => array(
						'type'    => 'integer',
						'default' => 1,
						'minimum' => 1,
					),
					'context' => array(
						'type'    => 'object',
						'default' => array(),
					),
				),
			)
		);

		register_rest_route(
			'flexify-blocks/v1',
			'/query-loop/post-types',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'post_types' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
			)
		);

		register_rest_route(
			'flexify-blocks/v1',
			'/query-loop/posts',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'posts' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'args'                => array(
					'post_type' => array(
						'type'    => 'array',
						'default' => array( 'post' ),
						'items'   => array( 'type' => 'string' ),
					),
					'search'    => array(
						'type'    => 'string',
						'default' => '',
					),
					'include'   => array(
						'type'    => 'array',
						'default' => array(),
						'items'   => array( 'type' => 'integer' ),
					),
				),
			)
		);

		register_rest_route(
			'flexify-blocks/v1',
			'/query-loop/meta-keys',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'meta_keys' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'args'                => array(
					'post_type' => array(
						'type'    => 'array',
						'default' => array( 'post' ),
						'items'   => array( 'type' => 'string' ),
					),
					'search'    => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	public static function can_edit(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Every post type the loop can query – the same rule the frontend uses (viewable, not attachments) – whether or
	 * not it is registered with `show_in_rest`. (Core's own list only has the REST-enabled ones: usually post and page.)
	 */
	public static function post_types() {
		$list = array();
		foreach ( get_post_types( array(), 'objects' ) as $slug => $type ) {
			if ( ! QueryBuilder::is_queryable_post_type( $slug ) ) {
				continue;
			}
			$list[] = array(
				'slug'         => $slug,
				'name'         => $type->labels->name ? $type->labels->name : $slug,
				'hierarchical' => (bool) $type->hierarchical,
				'taxonomies'   => array_values( get_object_taxonomies( $slug ) ),
				'supports'     => (object) get_all_post_type_supports( $slug ),
			);
		}
		return rest_ensure_response( $list );
	}

	/** Search posts (or resolve ids) across the given post types – for the "Post Select" source and "Include / Exclude" fields. */
	public static function posts( \WP_REST_Request $request ) {
		$types = array_values( array_filter( array_map( 'sanitize_key', (array) $request->get_param( 'post_type' ) ), array( QueryBuilder::class, 'is_queryable_post_type' ) ) );
		$ids   = array_values( array_filter( array_map( 'absint', (array) $request->get_param( 'include' ) ) ) );

		$args = array(
			'post_type'              => $types ? $types : array( 'post' ),
			'post_status'            => 'any',
			'perm'                   => 'readable',
			'posts_per_page'         => $ids ? min( 100, count( $ids ) ) : 20,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		if ( $ids ) {
			$args['post__in'] = $ids;
			$args['orderby']  = 'post__in';
		} else {
			$args['s'] = sanitize_text_field( (string) $request->get_param( 'search' ) );
		}

		$post_ids = ( new \WP_Query( $args ) )->posts;
		$rows     = array();

		if ( $post_ids ) {
			// The permission and title checks both need the post records.
			_prime_post_caches( $post_ids, false, false );
		}

		foreach ( $post_ids as $id ) {
			if ( ! current_user_can( 'read_post', $id ) ) {
				continue;
			}

			$rows[] = array(
				'id'    => (int) $id,
				'title' => get_the_title( $id ),
			);
		}
		return rest_ensure_response( $rows );
	}

	public static function preview( \WP_REST_Request $request ) {
		$q    = QueryBuilder::normalize( $request->get_param( 'query' ) );
		$page = max( 1, (int) $request->get_param( 'page' ) );
		$c    = (array) $request->get_param( 'context' );

		$post_id = isset( $c['postId'] ) ? absint( $c['postId'] ) : 0;
		$ctx     = array(
			'page'              => $page,
			'post_id'           => $post_id,
			'author_id'         => $post_id ? (int) get_post_field( 'post_author', $post_id ) : 0,
			'get'               => array(), // Visitor URL params do not exist in the editor.
			'displayed'         => array(),
			'need_total'        => true,
			'inherit_post_type' => isset( $c['inheritPostType'] ) ? sanitize_key( $c['inheritPostType'] ) : 'post',
		);

		$args = QueryBuilder::is_inherit( $q ) ? QueryBuilder::inherit_preview_args( $q, $ctx ) : QueryBuilder::build( $q, $ctx );

		$args['update_post_meta_cache'] = false;
		$args['update_post_term_cache'] = false;

		$query  = new \WP_Query( $args );
		$paging = QueryRunner::paging( $query, $q, $args, true );

		$items = array();
		foreach ( $query->posts as $post ) {
			$items[] = array(
				'id'    => (int) $post->ID,
				'type'  => $post->post_type,
				'title' => get_the_title( $post ),
			);
		}

		return rest_ensure_response(
			array(
				'items'    => $items,
				'found'    => $paging['found'],
				'maxPages' => $paging['max_pages'],
				'perPage'  => (int) ( $args['posts_per_page'] ?? 0 ),
			)
		);
	}

	public static function meta_keys( \WP_REST_Request $request ) {
		global $wpdb;

		$types = array_values( array_filter( array_map( 'sanitize_key', (array) $request->get_param( 'post_type' ) ), 'post_type_exists' ) );
		if ( ! $types ) {
			return rest_ensure_response( array() );
		}
		$search = sanitize_text_field( (string) $request->get_param( 'search' ) );

		$cache_key = 'flbl_meta_' . md5( wp_json_encode( array( $types, $search ) ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return rest_ensure_response( $cached );
		}

		$keys = array();

		// Registered meta first (works with ACF / Meta Box / register_post_meta).
		foreach ( $types as $type ) {
			foreach ( array_keys( get_registered_meta_keys( 'post', $type ) ) as $key ) {
				$keys[ $key ] = true;
			}
		}

		// Then keys that really exist in the database (non-protected only, capped).
		foreach ( $types as $type ) {
			// An empty search uses '%' so the prepared query can keep one static SQL string.
			$stored_keys  = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					'SELECT DISTINCT pm.meta_key
					FROM %i pm
					INNER JOIN %i p ON p.ID = pm.post_id
					WHERE p.post_type = %s
					AND pm.meta_key NOT LIKE %s
					AND pm.meta_key LIKE %s
					ORDER BY pm.meta_key ASC
					LIMIT 80',
					array(
						$wpdb->postmeta,
						$wpdb->posts,
						$type,
						$wpdb->esc_like( '_' ) . '%',
						'' !== $search ? '%' . $wpdb->esc_like( $search ) . '%' : '%',
					)
				)
			);
			foreach ( (array) $stored_keys as $key ) {
				$keys[ $key ] = true;
			}
		}

		$out = array();
		foreach ( array_keys( $keys ) as $key ) {
			$key = (string) $key;
			if ( '' !== $search && false === stripos( $key, $search ) ) {
				continue;
			}
			if ( '' !== QueryBuilder::meta_key( $key ) ) { // Drops protected keys unless allowed by filter.
				$out[] = $key;
			}
		}
		sort( $out, SORT_NATURAL | SORT_FLAG_CASE );
		$out = array_slice( $out, 0, 80 );

		set_transient( $cache_key, $out, 5 * MINUTE_IN_SECONDS );
		return rest_ensure_response( $out );
	}
}

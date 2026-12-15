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
						'type'       => 'object',
						'default'    => array(),
						'properties' => array(
							'postId' => array(
								'type'    => array( 'integer', 'null' ),
								'minimum' => 0,
							),
						),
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

		// Templates can have no post context. Other non-public contexts require edit access.
		$post_id = (int) ( $c['postId'] ?? 0 );
		if ( $post_id ) {
			$post   = get_post( $post_id );
			$public = $post && is_post_publicly_viewable( $post ) && ! post_password_required( $post );
			if ( ! $post || ! current_user_can( 'read_post', $post_id ) || ( ! $public && ! current_user_can( 'edit_post', $post_id ) ) ) {
				return new \WP_Error( 'rest_forbidden', __( 'You cannot use this post for a query preview.', 'flexify-blocks' ), array( 'status' => 403 ) );
			}
		}

		$ctx = array(
			'page'              => $page,
			'post_id'           => $post_id,
			'author_id'         => $post_id ? (int) $post->post_author : 0,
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
		$search = sanitize_text_field( (string) $request->get_param( 'search' ) );
		$keys   = array();
		foreach ( array_unique( array_map( 'sanitize_key', (array) $request->get_param( 'post_type' ) ) ) as $type ) {
			if ( ! QueryBuilder::is_queryable_post_type( $type ) || ! current_user_can( get_post_type_object( $type )->cap->edit_posts ) ) {
				continue;
			}

			$registered = array_keys( get_registered_meta_keys( 'post', $type ) );
			foreach ( array_merge( $registered, self::stored_keys( $type, $search ) ) as $key ) {
				$keys[ $key ] = true;
			}
		}

		// Apply visibility filters for the current user even on cache hits.
		$out = array();
		foreach ( array_keys( $keys ) as $key ) {
			$key = (string) $key;
			if ( '' !== $search && false === stripos( $key, $search ) ) {
				continue;
			}
			if ( '' !== $key && QueryBuilder::meta_key( $key ) === $key ) {
				$out[] = $key;
			}
		}
		sort( $out, SORT_NATURAL | SORT_FLAG_CASE );
		return rest_ensure_response( array_slice( $out, 0, 80 ) );
	}

	/**
	 * Cache public database candidates independently of user-specific visibility.
	 *
	 * @param string $type   Authorized post type.
	 * @param string $search Optional key search.
	 */
	private static function stored_keys( string $type, string $search ): array {
		global $wpdb;

		$cache_key   = 'flbl_meta_public_' . md5( wp_json_encode( array( $type, $search ) ) );
		$stored_keys = get_transient( $cache_key );
		if ( ! is_array( $stored_keys ) ) {
			// An empty search uses '%' so the prepared query can keep one static SQL string.
			$stored_keys = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					"SELECT DISTINCT pm.meta_key
					FROM %i pm
					INNER JOIN %i p ON p.ID = pm.post_id
					WHERE p.post_type = %s
					AND p.post_status = 'publish'
					AND p.post_password = ''
					AND pm.meta_key NOT LIKE %s
					AND pm.meta_key LIKE %s
					ORDER BY pm.meta_key ASC
					LIMIT 80",
					array(
						$wpdb->postmeta,
						$wpdb->posts,
						$type,
						$wpdb->esc_like( '_' ) . '%',
						'' !== $search ? '%' . $wpdb->esc_like( $search ) . '%' : '%',
					)
				)
			);
			set_transient( $cache_key, $stored_keys, 5 * MINUTE_IN_SECONDS );
		}
		return (array) $stored_keys;
	}
}

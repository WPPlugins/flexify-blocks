<?php
/**
 * Single source of truth: turns the `query` attribute into WP_Query arguments.
 *
 * It is used by the frontend renderer AND by the editor preview REST endpoint, so what you
 * see in the editor is exactly what visitors get (core's Query Loop cannot do this because
 * its editor preview goes through the generic posts REST API).
 *
 * @package FlexifyBlocks\Blocks\QueryLoop
 */

namespace FlexifyBlocks\Blocks\QueryLoop\Query;


defined( 'ABSPATH' ) || exit;

final class QueryBuilder {

	const ORDER_BY      = array( 'date', 'modified', 'title', 'menu_order', 'rand', 'comment_count', 'id', 'author', 'name', 'parent', 'relevance', 'post__in', 'meta_value', 'meta_value_num' );
	const STATUSES      = array( 'publish', 'future', 'private' );
	const STICKY        = array( '', 'only', 'exclude', 'ignore' );
	const META_COMPARE  = array( '=', '!=', '>', '>=', '<', '<=', 'LIKE', 'NOT LIKE', 'IN', 'NOT IN', 'BETWEEN', 'NOT BETWEEN', 'EXISTS', 'NOT EXISTS', 'REGEXP' );
	const META_TYPES    = array( 'CHAR', 'NUMERIC', 'BINARY', 'DATE', 'DATETIME', 'DECIMAL', 'SIGNED', 'TIME', 'UNSIGNED' );
	const DATE_UNITS    = array( 'days', 'weeks', 'months', 'years' );
	const DATE_PERIODS  = array( 'today', 'this-week', 'this-month', 'this-year', 'upcoming', 'past' );
	const MAX_PER_PAGE  = 100;
	const MAX_META_RULES = 12;

	public static function defaults(): array {
		return array(
			'source'            => 'custom', // custom | inherit | manual.
			'postType'          => array( 'post' ),
			'perPage'           => 6,
			'offset'            => 0,
			'pages'             => 0,
			'orderBy'           => 'date',
			'order'             => 'desc',
			'orderMetaKey'      => '',
			'orderBy2'          => '',
			'order2'            => 'desc',
			'status'            => array( 'publish' ),
			'sticky'            => '',
			'include'           => array(),
			// This is a plugin attribute, not a get_posts() argument.
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude
			'exclude'           => array(),
			'excludeCurrent'    => false,
			'avoidDuplicates'   => false,
			'author'            => array(),
			'authorExclude'     => array(),
			'sameAuthor'        => false,
			'search'            => '',
			'searchFromUrl'     => false,
			'parents'           => array(),
			'childrenOfCurrent' => false,
			'taxQuery'          => array(
				'include' => array(),
				// This is taxonomy exclusion configuration, not a get_posts() argument.
				// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude
				'exclude' => array(),
			),
			'taxOptions'        => array(
				'relation'        => 'AND',
				'includeChildren' => false,
				'matchAll'        => false,
			),
			'related'           => array(
				'enabled'    => false,
				'taxonomies' => array(),
				'fallback'   => 'none', // none | latest.
			),
			'format'            => array(),
			'metaQuery'         => array(
				'relation' => 'AND',
				'rules'    => array(),
			),
			'dateQuery'         => array(
				'mode'      => 'any', // any | relative | range | period.
				'column'    => 'post_date',
				'value'     => 30,
				'unit'      => 'days',
				'after'     => '',
				'before'    => '',
				'inclusive' => true,
				'period'    => 'today',
			),
			'hasThumbnail'      => '', // '' | yes | no.
			'password'          => '', // '' | exclude | only.
			'minComments'       => 0,
		);
	}

	/* ------------------------------------------------------------------ *
	 * Normalisation (sanitises untrusted attribute / REST input)
	 * ------------------------------------------------------------------ */

	/**
	 * Merge $raw over defaults and coerce every value to a safe type.
	 *
	 * @param mixed $raw Saved `query` attribute or REST payload.
	 */
	public static function normalize( $raw ): array {
		$d = self::defaults();
		$r = is_array( $raw ) ? $raw : array();
		$q = array_replace_recursive( $d, $r ); // saved attributes can be partial

		$q['source'] = in_array( $q['source'], array( 'custom', 'inherit', 'manual' ), true ) ? $q['source'] : 'custom';

		$q['postType'] = self::slugs( $q['postType'] );
		$q['postType'] = array_values( array_filter( $q['postType'], array( __CLASS__, 'is_queryable_post_type' ) ) );
		if ( ! $q['postType'] ) {
			$q['postType'] = array( 'post' );
		}

		$q['perPage'] = min( self::MAX_PER_PAGE, max( 0, (int) $q['perPage'] ) );
		$q['offset']  = max( 0, (int) $q['offset'] );
		$q['pages']   = max( 0, (int) $q['pages'] );

		$q['orderBy']      = in_array( $q['orderBy'], self::ORDER_BY, true ) ? $q['orderBy'] : 'date';
		$q['order']        = 'asc' === strtolower( (string) $q['order'] ) ? 'asc' : 'desc';
		$q['orderMetaKey'] = self::meta_key( $q['orderMetaKey'] );
		$q['orderBy2']     = in_array( $q['orderBy2'], self::ORDER_BY, true ) ? $q['orderBy2'] : '';
		$q['order2']       = 'asc' === strtolower( (string) $q['order2'] ) ? 'asc' : 'desc';

		$q['status'] = array_values( array_intersect( self::STATUSES, self::slugs( $q['status'] ) ) );
		if ( ! $q['status'] ) {
			$q['status'] = array( 'publish' );
		}
		$q['sticky'] = in_array( $q['sticky'], self::STICKY, true ) ? $q['sticky'] : '';

		foreach ( array( 'include', 'exclude', 'author', 'authorExclude', 'parents' ) as $key ) {
			$q[ $key ] = self::ids( $q[ $key ] );
		}
		foreach ( array( 'excludeCurrent', 'avoidDuplicates', 'sameAuthor', 'searchFromUrl', 'childrenOfCurrent' ) as $key ) {
			$q[ $key ] = (bool) $q[ $key ];
		}
		$q['search'] = sanitize_text_field( (string) $q['search'] );

		// Taxonomy: accept core's legacy flat shape {category:[1]} as "include".
		$tq = is_array( $r['taxQuery'] ?? null ) ? $r['taxQuery'] : array();
		if ( $tq && array_diff( array_keys( $tq ), array( 'include', 'exclude' ) ) ) {
			$tq = array(
				'include' => $tq,
				// Legacy taxonomy input is normalized as an include-only query.
				// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude
				'exclude' => array(),
			);
		}
		$q['taxQuery'] = array(
			'include' => self::term_map( $tq['include'] ?? array() ),
			// Taxonomy terms are translated to tax_query clauses.
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude
			'exclude' => self::term_map( $tq['exclude'] ?? array() ),
		);
		$q['taxOptions']['relation']        = 'OR' === strtoupper( (string) $q['taxOptions']['relation'] ) ? 'OR' : 'AND';
		$q['taxOptions']['includeChildren'] = (bool) $q['taxOptions']['includeChildren'];
		$q['taxOptions']['matchAll']        = (bool) $q['taxOptions']['matchAll'];

		$q['related']['enabled']    = (bool) $q['related']['enabled'];
		$q['related']['taxonomies'] = array_values( array_filter( self::slugs( $q['related']['taxonomies'] ), 'taxonomy_exists' ) );
		$q['related']['fallback']   = 'latest' === $q['related']['fallback'] ? 'latest' : 'none';

		$q['format'] = self::slugs( $q['format'] );

		// Meta query.
		$q['metaQuery']['relation'] = 'OR' === strtoupper( (string) $q['metaQuery']['relation'] ) ? 'OR' : 'AND';
		$rules                      = is_array( $r['metaQuery']['rules'] ?? null ) ? $r['metaQuery']['rules'] : array();
		$clean                      = array();
		foreach ( array_slice( $rules, 0, self::MAX_META_RULES ) as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			$key = self::meta_key( $rule['key'] ?? '' );
			if ( '' === $key ) {
				continue;
			}
			$compare = strtoupper( (string) ( $rule['compare'] ?? '=' ) );
			$type    = strtoupper( (string) ( $rule['type'] ?? 'CHAR' ) );
			$clean[] = array(
				'key'     => $key,
				'compare' => in_array( $compare, self::META_COMPARE, true ) ? $compare : '=',
				'value'   => is_scalar( $rule['value'] ?? '' ) ? sanitize_text_field( (string) ( $rule['value'] ?? '' ) ) : '',
				'value2'  => is_scalar( $rule['value2'] ?? '' ) ? sanitize_text_field( (string) ( $rule['value2'] ?? '' ) ) : '',
				'type'    => in_array( $type, self::META_TYPES, true ) ? $type : 'CHAR',
			);
		}
		$q['metaQuery']['rules'] = $clean;

		// Date query.
		$dq = $q['dateQuery'];
		$dq['mode']      = in_array( $dq['mode'], array( 'any', 'relative', 'range', 'period' ), true ) ? $dq['mode'] : 'any';
		$dq['column']    = in_array( $dq['column'], array( 'post_date', 'post_modified' ), true ) ? $dq['column'] : 'post_date';
		$dq['value']     = max( 1, min( 999, (int) $dq['value'] ) );
		$dq['unit']      = in_array( $dq['unit'], self::DATE_UNITS, true ) ? $dq['unit'] : 'days';
		$dq['after']     = sanitize_text_field( (string) $dq['after'] );
		$dq['before']    = sanitize_text_field( (string) $dq['before'] );
		$dq['inclusive'] = (bool) $dq['inclusive'];
		$dq['period']    = in_array( $dq['period'], self::DATE_PERIODS, true ) ? $dq['period'] : 'today';
		$q['dateQuery']  = $dq;

		$q['hasThumbnail'] = in_array( $q['hasThumbnail'], array( 'yes', 'no' ), true ) ? $q['hasThumbnail'] : '';
		$q['password']     = in_array( $q['password'], array( 'exclude', 'only' ), true ) ? $q['password'] : '';
		$q['minComments']  = max( 0, (int) $q['minComments'] );

		return $q;
	}

	public static function is_inherit( array $q ): bool {
		return 'inherit' === ( $q['source'] ?? '' );
	}

	/* ------------------------------------------------------------------ *
	 * WP_Query args
	 * ------------------------------------------------------------------ */

	/**
	 * Build WP_Query args from a NORMALISED query.
	 *
	 * @param array $q   Output of normalize().
	 * @param array $ctx {
	 *     @type int    $page       Current page (1-based).
	 *     @type int    $post_id    Current post (page being rendered / edited).
	 *     @type int    $author_id  Author of the current post.
	 *     @type array  $get        Sanitised-on-read URL params.
	 *     @type int[]  $displayed  Post IDs already printed by other Flexify loops on this request.
	 *     @type bool   $need_total Whether total counts are required (pagination or results text).
	 * }
	 */
	public static function build( array $q, array $ctx = array() ): array {
		$ctx = wp_parse_args(
			$ctx,
			array(
				'page'       => 1,
				'post_id'    => 0,
				'author_id'  => 0,
				'get'        => array(),
				'displayed'  => array(),
				'need_total' => true,
			)
		);
		$page = max( 1, (int) $ctx['page'] );
		$status = $q['status'];

		// Scheduled posts are not public content. Only users who can edit other posts of every
		// selected post type may query them; `perm => readable` only protects private posts.
		if ( in_array( 'future', $status, true ) && ! self::can_query_future( $q['postType'] ) ) {
			$status = array_values( array_diff( $status, array( 'future' ) ) );
		}
		$future_only_denied = ! $status;

		$args = array(
			'post_type'           => $q['postType'],
			'post_status'         => $status ? $status : array( 'publish' ),
			'perm'                => 'readable', // Private posts only for people who may read them.
			'ignore_sticky_posts' => true,
			'no_found_rows'       => ! $ctx['need_total'],
		);

		$not_in = array();
		$in     = null; // null = no restriction.

		// Manual / include list.
		if ( 'manual' === $q['source'] || $q['include'] ) {
			$in = $q['include'] ? $q['include'] : array( 0 ); // Empty post__in returns everything, so use [0].
		}

		// Sticky handling (same vocabulary as core).
		if ( $q['sticky'] ) {
			$sticky = array_map( 'intval', (array) get_option( 'sticky_posts', array() ) );
			if ( 'only' === $q['sticky'] ) {
				$in = null === $in ? $sticky : array_values( array_intersect( $in, $sticky ) );
				$in = $in ? $in : array( 0 );
			} elseif ( 'exclude' === $q['sticky'] ) {
				$not_in = array_merge( $not_in, $sticky );
			}
		}

		$not_in = array_merge( $not_in, $q['exclude'] );
		if ( $q['excludeCurrent'] && $ctx['post_id'] ) {
			$not_in[] = (int) $ctx['post_id'];
		}
		if ( $q['avoidDuplicates'] && $ctx['displayed'] ) {
			$not_in = array_merge( $not_in, array_map( 'intval', $ctx['displayed'] ) );
		}
		$not_in = array_values( array_unique( array_filter( array_map( 'intval', $not_in ) ) ) );

		// Authors.
		$author_in = $q['author'];
		if ( $q['sameAuthor'] && $ctx['author_id'] ) {
			$author_in[] = (int) $ctx['author_id'];
		}
		if ( $author_in ) {
			$args['author__in'] = array_values( array_unique( $author_in ) );
		}
		if ( $q['authorExclude'] ) {
			$args['author__not_in'] = $q['authorExclude'];
		}

		// Search.
		$search = $q['search'];
		if ( $q['searchFromUrl'] && ! empty( $ctx['get']['s'] ) && is_scalar( $ctx['get']['s'] ) ) {
			$search = sanitize_text_field( (string) $ctx['get']['s'] );
		}
		if ( '' !== $search ) {
			$args['s'] = $search;
		}

		// Hierarchy.
		if ( $q['childrenOfCurrent'] && $ctx['post_id'] ) {
			$args['post_parent'] = (int) $ctx['post_id'];
		} elseif ( $q['parents'] && self::any_hierarchical( $q['postType'] ) ) {
			$args['post_parent__in'] = $q['parents'];
		}

		// Taxonomies, related terms and post formats.
		$tax_query = self::tax_query( $q, $ctx );
		if ( false === $tax_query ) {
			$in = array( 0 ); // Related posts requested but the current post has no terms -> nothing.
		} elseif ( $tax_query ) {
			// Optional taxonomy filtering is a core query-loop feature.
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			$args['tax_query'] = $tax_query;
		}

		// Meta.
		$meta_query = self::meta_query( $q, $ctx );
		if ( $meta_query ) {
			// Optional metadata filtering is capped at MAX_META_RULES.
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			$args['meta_query'] = $meta_query;
		}

		// Date.
		$date_query = self::date_query( $q['dateQuery'], $ctx );
		if ( $date_query ) {
			$args['date_query'] = $date_query;
		}

		// Misc filters.
		if ( 'exclude' === $q['password'] ) {
			$args['has_password'] = false;
		} elseif ( 'only' === $q['password'] ) {
			$args['has_password'] = true;
		}
		if ( $q['minComments'] > 0 ) {
			$args['comment_count'] = array(
				'value'   => $q['minComments'],
				'compare' => '>=',
			);
		}

		// Ordering.
		$args = array_merge( $args, self::ordering( $q, null !== $in && (bool) $in, '' !== $search ) );

		// Paging (offset based, like core, so "load more" and numbers share one code path).
		if ( null !== $in ) {
			$args['post__in'] = $in;
		}
		if ( $future_only_denied ) {
			$args['post__in'] = array( 0 );
		}
		if ( $not_in ) {
			// Optional exclusions are sanitized and deduplicated before reaching WP_Query.
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
			$args['post__not_in'] = $not_in;
		}

		$per_page = $q['perPage'] > 0 ? $q['perPage'] : (int) get_option( 'posts_per_page', 10 );
		$args['posts_per_page'] = $per_page;
		$args['offset']         = ( $per_page * ( $page - 1 ) ) + $q['offset'];

		/**
		 * Final chance to adjust the WP_Query args of a Flexify query loop (frontend and editor preview).
		 *
		 * @param array $args WP_Query args.
		 * @param array $q    Normalised query attribute.
		 * @param array $ctx  Query context.
		 */
		return apply_filters( 'flexify_blocks/query_loop/args', $args, $q, $ctx );
	}

	/**
	 * Args for `inherit` mode in the editor/REST preview only (the frontend uses the main query).
	 */
	public static function inherit_preview_args( array $q, array $ctx = array() ): array {
		$post_type = $ctx['inherit_post_type'] ?? 'post';
		$post_type = self::is_queryable_post_type( $post_type ) ? $post_type : 'post';
		$per_page  = $q['perPage'] > 0 ? $q['perPage'] : (int) get_option( 'posts_per_page', 10 );
		$page      = max( 1, (int) ( $ctx['page'] ?? 1 ) );
		return array(
			'post_type'      => $post_type,
			'post_status'    => 'publish',
			'posts_per_page' => $per_page,
			'offset'         => $per_page * ( $page - 1 ),
		);
	}

	/* ------------------------------------------------------------------ *
	 * Internals
	 * ------------------------------------------------------------------ */

	private static function ordering( array $q, bool $has_include, bool $has_search = false ): array {
		$map = array( 'id' => 'ID' );
		$by  = $q['orderBy'];
		$out = array();

		if ( 'post__in' === $by && ! $has_include ) {
			$by = 'date';
		}
		if ( 'relevance' === $by && ! $has_search ) {
			$by = 'date';
		}
		$meta_key = $q['orderMetaKey'];
		if ( in_array( $by, array( 'meta_value', 'meta_value_num' ), true ) ) {
			if ( '' === $meta_key ) {
				$by = 'date';
			} else {
				// Used only when the user selects validated metadata ordering.
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				$out['meta_key'] = $meta_key;
			}
		}
		$primary = $map[ $by ] ?? $by;

		$secondary = $q['orderBy2'];
		if ( $secondary && $secondary !== $by && ! in_array( $secondary, array( 'rand', 'post__in', 'relevance', 'meta_value', 'meta_value_num' ), true ) && ! in_array( $by, array( 'rand', 'post__in', 'relevance' ), true ) ) {
			$out['orderby'] = array(
				$primary                     => strtoupper( $q['order'] ),
				( $map[ $secondary ] ?? $secondary ) => strtoupper( $q['order2'] ),
			);
		} else {
			$out['orderby'] = $primary;
			$out['order']   = strtoupper( $q['order'] );
		}
		return $out;
	}

	/**
	 * @return array|false Empty array = no tax filter; false = "related" had no terms (force no results).
	 */
	private static function tax_query( array $q, array $ctx ) {
		$opts      = $q['taxOptions'];
		$children  = $opts['includeChildren'];
		$includes  = array();
		foreach ( $q['taxQuery']['include'] as $taxonomy => $ids ) {
			if ( ! taxonomy_exists( $taxonomy ) || ! $ids ) {
				continue;
			}
			$includes[] = array(
				'taxonomy'         => $taxonomy,
				'field'            => 'term_id',
				'terms'            => $ids,
				'operator'         => $opts['matchAll'] ? 'AND' : 'IN',
				'include_children' => $children,
			);
		}
		$excludes = array();
		foreach ( $q['taxQuery']['exclude'] as $taxonomy => $ids ) {
			if ( ! taxonomy_exists( $taxonomy ) || ! $ids ) {
				continue;
			}
			$excludes[] = array(
				'taxonomy'         => $taxonomy,
				'field'            => 'term_id',
				'terms'            => $ids,
				'operator'         => 'NOT IN',
				'include_children' => $children,
			);
		}

		$groups = array();
		if ( $includes ) {
			$groups[] = count( $includes ) > 1 ? array_merge( array( 'relation' => $opts['relation'] ), $includes ) : $includes[0];
		}
		foreach ( $excludes as $clause ) {
			$groups[] = $clause;
		}

		// Related: terms shared with the current post (any of the chosen taxonomies).
		if ( $q['related']['enabled'] ) {
			$related = array();
			$post_id = (int) $ctx['post_id'];
			if ( $post_id ) {
				$taxes = $q['related']['taxonomies'] ? $q['related']['taxonomies'] : self::default_related_taxonomies( $post_id );
				foreach ( $taxes as $taxonomy ) {
					$ids = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
					if ( ! is_wp_error( $ids ) && $ids ) {
						$related[] = array(
							'taxonomy'         => $taxonomy,
							'field'            => 'term_id',
							'terms'            => array_map( 'intval', $ids ),
							'operator'         => 'IN',
							'include_children' => false,
						);
					}
				}
			}
			if ( $related ) {
				$groups[] = count( $related ) > 1 ? array_merge( array( 'relation' => 'OR' ), $related ) : $related[0];
			} elseif ( 'none' === $q['related']['fallback'] ) {
				return false;
			}
		}

		// Post formats (identical semantics to core).
		if ( $q['format'] ) {
			$formats = array_intersect( $q['format'], array_merge( array( 'standard' ), get_post_format_slugs() ) );
			$fq      = array( 'relation' => 'OR' );
			if ( in_array( 'standard', $formats, true ) ) {
				$fq[]    = array(
					'taxonomy' => 'post_format',
					'field'    => 'slug',
					'operator' => 'NOT EXISTS',
				);
				$formats = array_diff( $formats, array( 'standard' ) );
			}
			if ( $formats ) {
				$fq[] = array(
					'taxonomy' => 'post_format',
					'field'    => 'slug',
					'terms'    => array_map(
						static function ( $f ) {
							return 'post-format-' . $f;
						},
						array_values( $formats )
					),
					'operator' => 'IN',
				);
			}
			if ( count( $fq ) > 1 ) {
				$groups[] = $fq;
			}
		}

		if ( ! $groups ) {
			return array();
		}
		return array_merge( array( 'relation' => 'AND' ), $groups );
	}

	private static function default_related_taxonomies( int $post_id ): array {
		$type = get_post_type( $post_id );
		$list = $type ? get_object_taxonomies( $type, 'objects' ) : array();
		$out  = array();
		foreach ( $list as $slug => $tax ) {
			if ( ! empty( $tax->public ) && ! empty( $tax->hierarchical ) || 'post_tag' === $slug ) {
				$out[] = $slug;
			}
		}
		return $out;
	}

	private static function meta_query( array $q, array $ctx ): array {
		$clauses = array();
		foreach ( $q['metaQuery']['rules'] as $rule ) {
			$compare = $rule['compare'];
			$clause  = array(
				'key'     => $rule['key'],
				'compare' => $compare,
				'type'    => $rule['type'],
			);
			if ( in_array( $compare, array( 'EXISTS', 'NOT EXISTS' ), true ) ) {
				unset( $clause['type'] );
				$clauses[] = $clause;
				continue;
			}
			$value  = Tokens::resolve( $rule['value'], $ctx );
			$value2 = Tokens::resolve( $rule['value2'], $ctx );
			if ( in_array( $compare, array( 'IN', 'NOT IN' ), true ) ) {
				$clause['value'] = array_values( array_filter( array_map( 'trim', explode( ',', $value ) ), 'strlen' ) );
				if ( ! $clause['value'] ) {
					continue;
				}
			} elseif ( in_array( $compare, array( 'BETWEEN', 'NOT BETWEEN' ), true ) ) {
				if ( '' === $value || '' === $value2 ) {
					continue;
				}
				$clause['value'] = array( $value, $value2 );
			} else {
				if ( '' === $value && ! in_array( $compare, array( '=', '!=' ), true ) ) {
					continue;
				}
				$clause['value'] = $value;
			}
			$clauses[] = $clause;
		}

		if ( 'yes' === $q['hasThumbnail'] || 'no' === $q['hasThumbnail'] ) {
			$clauses[] = array(
				'key'     => '_thumbnail_id',
				'compare' => 'yes' === $q['hasThumbnail'] ? 'EXISTS' : 'NOT EXISTS',
			);
			// Featured-image presence must be AND-ed with the user's rules even when their relation is OR.
			if ( 'OR' === $q['metaQuery']['relation'] && count( $clauses ) > 1 ) {
				$thumb = array_pop( $clauses );
				return array(
					'relation' => 'AND',
					array_merge( array( 'relation' => 'OR' ), $clauses ),
					$thumb,
				);
			}
		}

		if ( ! $clauses ) {
			return array();
		}
		return array_merge( array( 'relation' => $q['metaQuery']['relation'] ), $clauses );
	}

	private static function date_query( array $dq, array $ctx ): array {
		if ( 'any' === $dq['mode'] ) {
			return array();
		}
		$clause = array(
			'column'    => $dq['column'],
			'inclusive' => $dq['inclusive'],
		);

		if ( 'relative' === $dq['mode'] ) {
			$clause['after'] = $dq['value'] . ' ' . $dq['unit'] . ' ago';
		} elseif ( 'range' === $dq['mode'] ) {
			$after  = Tokens::resolve( $dq['after'], $ctx );
			$before = Tokens::resolve( $dq['before'], $ctx );
			if ( '' !== $after ) {
				$clause['after'] = $after;
			}
			if ( '' !== $before ) {
				$clause['before'] = $before;
			}
			if ( count( $clause ) < 3 ) {
				return array();
			}
		} else { // period.
			$tz  = wp_timezone();
			$now = new \DateTimeImmutable( 'now', $tz );
			switch ( $dq['period'] ) {
				case 'today':
					$clause['after']  = $now->format( 'Y-m-d 00:00:00' );
					$clause['before'] = $now->format( 'Y-m-d 23:59:59' );
					break;
				case 'this-week':
					$start            = $now->modify( 'monday this week' );
					$clause['after']  = $start->format( 'Y-m-d 00:00:00' );
					$clause['before'] = $start->modify( '+6 days' )->format( 'Y-m-d 23:59:59' );
					break;
				case 'this-month':
					$clause['after']  = $now->format( 'Y-m-01 00:00:00' );
					$clause['before'] = $now->format( 'Y-m-t 23:59:59' );
					break;
				case 'this-year':
					$clause['after']  = $now->format( 'Y-01-01 00:00:00' );
					$clause['before'] = $now->format( 'Y-12-31 23:59:59' );
					break;
				case 'upcoming':
					$clause['after'] = $now->format( 'Y-m-d H:i:s' );
					break;
				case 'past':
					$clause['before'] = $now->format( 'Y-m-d H:i:s' );
					break;
			}
		}
		return array( $clause );
	}

	/* ---- tiny sanitizers ------------------------------------------------ */

	public static function is_queryable_post_type( $slug ): bool {
		return is_string( $slug ) && 'attachment' !== $slug && post_type_exists( $slug ) && is_post_type_viewable( $slug );
	}

	/**
	 * Meta keys: protected keys (leading underscore) are refused unless a filter allows them.
	 */
	public static function meta_key( $key ): string {
		if ( ! is_string( $key ) ) {
			return '';
		}
		$key = trim( wp_strip_all_tags( $key ) );
		if ( '' === $key || strlen( $key ) > 255 ) {
			return '';
		}
		$allowed = ! is_protected_meta( $key, 'post' );
		/**
		 * Allow/deny a meta key for use in the query loop (filters, ordering).
		 *
		 * @param bool   $allowed Default: not protected.
		 * @param string $key     Meta key.
		 */
		return apply_filters( 'flexify_blocks/query_loop/allow_meta_key', $allowed, $key ) ? $key : '';
	}

	private static function slugs( $value ): array {
		if ( is_string( $value ) ) {
			$value = '' === $value ? array() : explode( ',', $value );
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		return array_values( array_unique( array_filter( array_map( 'sanitize_key', array_filter( $value, 'is_scalar' ) ) ) ) );
	}

	private static function ids( $value ): array {
		if ( is_string( $value ) ) {
			$value = '' === $value ? array() : explode( ',', $value );
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		return array_values( array_unique( array_filter( array_map( 'absint', array_filter( $value, 'is_scalar' ) ) ) ) );
	}

	private static function term_map( $value ): array {
		$out = array();
		if ( ! is_array( $value ) ) {
			return $out;
		}
		foreach ( $value as $taxonomy => $ids ) {
			$taxonomy = sanitize_key( (string) $taxonomy );
			$ids      = self::ids( $ids );
			if ( '' !== $taxonomy && $ids ) {
				$out[ $taxonomy ] = $ids;
			}
		}
		return $out;
	}

	private static function any_hierarchical( array $types ): bool {
		foreach ( $types as $type ) {
			if ( is_post_type_hierarchical( $type ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the current user may query scheduled posts for every selected post type.
	 *
	 * @param string[] $post_types Selected, already-normalised post types.
	 */
	private static function can_query_future( array $post_types ): bool {
		foreach ( $post_types as $post_type ) {
			$post_type_object = get_post_type_object( $post_type );
			$capability       = $post_type_object && isset( $post_type_object->cap->edit_others_posts )
				? $post_type_object->cap->edit_others_posts
				: 'edit_others_posts';

			if ( ! current_user_can( $capability ) ) {
				return false;
			}
		}

		return true;
	}
}

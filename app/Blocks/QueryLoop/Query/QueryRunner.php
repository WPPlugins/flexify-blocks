<?php
/**
 * Runs the WP_Query of a loop (frontend) and computes paging numbers.
 *
 * @package FlexifyBlocks\Blocks\QueryLoop
 */

namespace FlexifyBlocks\Blocks\QueryLoop\Query;

defined( 'ABSPATH' ) || exit;

final class QueryRunner {

	/**
	 * @param array         $attrs                Normalised loop attributes (built at the top of src/blocks/query-loop/render.php).
	 * @param \WP_Block|null $block                The loop block (for context / filters).
	 * @param bool          $count_pages True when the loop may print pagination (see BlockTree::may_paginate()) –
	 *                                  only then the total number of posts / pages is counted (an extra, costly SQL step).
	 */
	public static function run( array $attrs, $block = null, bool $count_pages = false ): QueryState {
		$q          = $attrs['query'];
		$query_id   = (int) $attrs['queryId'];
		$page_key   = $query_id > 0 ? 'flbl-query-' . $query_id . '-page' : 'flbl-query-page';

		$state             = new QueryState();
		$state->q          = $q;
		$state->attrs      = $attrs;
		$state->query_id   = $query_id;
		$state->page_key   = $page_key;
		$state->is_inherit = QueryBuilder::is_inherit( $q );

		if ( $state->is_inherit ) {
			global $wp_query;
			// Same approach as core: clone when already inside the main loop so the main query is untouched.
			if ( in_the_loop() ) {
				$query = clone $wp_query;
				$query->rewind_posts();
			} else {
				$query = $wp_query;
			}
			$state->query     = $query;
			$state->page      = max( 1, (int) get_query_var( 'paged' ) );
			$state->per_page  = (int) ( $query->query_vars['posts_per_page'] ?? get_option( 'posts_per_page', 10 ) );
			$state->found     = (int) $query->found_posts;
			$state->max_pages = max( 1, (int) $query->max_num_pages );
			if ( $q['pages'] ) {
				$state->max_pages = min( $state->max_pages, $q['pages'] );
			}
			return $state;
		}

		$page = isset( $_GET[ $page_key ] ) ? max( 1, absint( wp_unslash( $_GET[ $page_key ] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $q['pages'] ) {
			$page = min( $page, $q['pages'] );
		}

		$post = ContextResolver::current_post( $block );
		$ctx  = array(
			'page'       => $page,
			'post_id'    => $post['post_id'],
			'author_id'  => $post['author_id'],
			'get'        => ContextResolver::request_params(),
			'displayed'  => QueryState::displayed(),
			'need_total' => $count_pages,
		);
		$args = QueryBuilder::build( $q, $ctx );

		/**
		 * Filter the final WP_Query args of the frontend render only.
		 *
		 * @param array          $args  WP_Query args.
		 * @param \WP_Block|null $block Loop block.
		 * @param int            $page  Current page.
		 */
		$args  = apply_filters( 'flexify_blocks/query_loop/query_vars', $args, $block, $page );
		$query = new \WP_Query( $args );

		$paging = self::paging( $query, $q, $args, $count_pages );

		$state->query     = $query;
		$state->page      = $page;
		$state->per_page  = (int) ( $args['posts_per_page'] ?? 0 );
		$state->found     = $paging['found'];
		$state->max_pages = $paging['max_pages'];
		return $state;
	}

	/**
	 * `found_posts` of a WP_Query that uses `offset` still contains the skipped rows – subtract them
	 * so numbers/"last page" are right (core ignores this).
	 *
	 * @return array{found:int,max_pages:int}
	 */
	public static function paging( \WP_Query $query, array $q, array $args, bool $need_total = true ): array {
		$per = (int) ( $args['posts_per_page'] ?? 0 );
		if ( ! $need_total ) {
			return array(
				'found'     => (int) $query->post_count,
				'max_pages' => 1,
			);
		}
		$found = max( 0, (int) $query->found_posts - (int) $q['offset'] );
		$max   = $per > 0 ? (int) ceil( $found / $per ) : 1;
		if ( $q['pages'] ) {
			$max = min( $max, (int) $q['pages'] );
		}
		return array(
			'found'     => $found,
			'max_pages' => max( 1, $max ),
		);
	}
}

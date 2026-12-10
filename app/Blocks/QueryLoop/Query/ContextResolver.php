<?php
/**
 * Resolves "the current post" and request params for dynamic query filters.
 *
 * @package FlexifyBlocks\Blocks\QueryLoop
 */

namespace FlexifyBlocks\Blocks\QueryLoop\Query;


defined( 'ABSPATH' ) || exit;

final class ContextResolver {

	/**
	 * @param \WP_Block|null $block Loop block (uses `usesContext`).
	 * @return array{post_id:int,post_type:string,author_id:int}
	 */
	public static function current_post( $block ): array {
		$post_id = 0;
		if ( $block && is_array( $block->context ?? null ) ) {
			$post_id = (int) ( $block->context[ 'flexify-blocks/postId' ] ?? $block->context['postId'] ?? 0 );
		}
		if ( ! $post_id ) {
			$post_id = is_singular() ? (int) get_queried_object_id() : (int) get_the_ID();
		}
		return array(
			'post_id'   => $post_id,
			'post_type' => $post_id ? (string) get_post_type( $post_id ) : '',
			'author_id' => $post_id ? (int) get_post_field( 'post_author', $post_id ) : 0,
		);
	}

	/**
	 * URL parameters for {{get:KEY}} tokens and "search from URL". Values are sanitised when read.
	 */
	public static function request_params(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET ) && is_array( $_GET ) ? wp_unslash( $_GET ) : array();
	}
}

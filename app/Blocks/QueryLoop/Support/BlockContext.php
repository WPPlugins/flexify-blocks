<?php
/**
 * Block context contract of the Flexify query loop.
 *
 * WHY THE `providesContext` OF THE PARENT CANNOT CONTAIN postId / postType
 * ------------------------------------------------------------------------
 * `providesContext` maps a context name to one of the block's OWN ATTRIBUTES
 * ({ "context-name": "attributeName" }). The current post of a loop is not an attribute of the
 * loop – it changes for every item – so it is injected at render time instead:
 *
 *   editor   -> <BlockContextProvider value={{ postId, postType, 'flexify-blocks/postId' … }}>
 *   frontend -> per-item WP_Block constructed with the values + the early `render_block_context` filter
 *
 * Both the un-prefixed keys (so every core dynamic block – Post Title, Featured Image, Excerpt,
 * Date, Author, Terms, Post Content, Read More … – and core Block Bindings such as `core/post-meta`
 * work unchanged) and the `flexify-blocks/` keys (collision-free for your own blocks) are set.
 *
 * @package FlexifyBlocks\Blocks\QueryLoop
 */

namespace FlexifyBlocks\Blocks\QueryLoop\Support;

defined( 'ABSPATH' ) || exit;

final class BlockContext {

	/**
	 * Context for ONE item of the loop.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $post_type Post type.
	 * @param int    $index     0-based position on the current page.
	 * @param int    $query_id  Loop id.
	 */
	public static function item( int $post_id, string $post_type, int $index, int $query_id ): array {
		return array(
			// Core-compatible keys.
			'postId'                  => $post_id,
			'postType'                => $post_type,
			'queryId'                 => $query_id,
			// Namespaced keys.
			'flexify-blocks/postId' => $post_id,
			'flexify-blocks/postType' => $post_type,
			'flexify-blocks/postIndex' => $index,
			'flexify-blocks/queryId' => $query_id,
		);
	}

	/** Keys that are scoped to ONE post (and therefore safe to force through the filter). */
	public static function post_scoped_keys(): array {
		return array( 'postId', 'postType', 'flexify-blocks/postId', 'flexify-blocks/postType', 'flexify-blocks/postIndex' );
	}

	/**
	 * Early `render_block_context` filter (priority 1, same as core's Post Template) so that blocks
	 * and third-party filters running later already see the per-item values.
	 *
	 * Only post-scoped keys are forced. Loop-scoped keys (queryId …) are NOT: this filter also fires for
	 * the blocks of a loop nested inside an item, and must not overwrite what that inner loop provides.
	 *
	 * @param array $item Output of item().
	 */
	public static function filter( array $item ): \Closure {
		$scoped = array_intersect_key( $item, array_flip( self::post_scoped_keys() ) );
		return static function ( $context ) use ( $scoped ) {
			return array_merge( (array) $context, $scoped );
		};
	}
}

<?php
/**
 * Looks into the blocks below a block, at ANY depth – so a Pagination block works inside a Group, Columns, a
 * third-party container… and not only as a direct child of the loop (like core's Query Pagination).
 *
 * It reads the parsed block tree (plain arrays), so nothing has to be rendered or instantiated.
 *
 * @package FlexifyBlocks\Blocks\QueryLoop
 */

namespace FlexifyBlocks\Blocks\QueryLoop\Query;

defined( 'ABSPATH' ) || exit;

final class BlockTree {

	/** Blocks whose content only exists when they render: they may well hold a Pagination block. */
	const OPAQUE = array( 'core/block', 'core/template-part', 'core/pattern' );

	/**
	 * Is one of these block names somewhere below `$block`?
	 *
	 * @param \WP_Block $block Block to look into.
	 * @param string[]  $names Block names.
	 */
	public static function contains( $block, array $names ): bool {
		$pending = array( $block->parsed_block['innerBlocks'] ?? array() );
		while ( $pending ) {
			foreach ( array_pop( $pending ) as $inner ) {
				if ( in_array( $inner['blockName'] ?? '', $names, true ) ) {
					return true;
				}
				if ( ! empty( $inner['innerBlocks'] ) ) {
					$pending[] = $inner['innerBlocks'];
				}
			}
		}
		return false;
	}

	/**
	 * Might the loop print pagination? Only then the (costly) total number of pages is counted.
	 * A synced pattern or template part could hide a Pagination block, so those count as "maybe".
	 *
	 * @param \WP_Block $loop The loop block.
	 */
	public static function may_paginate( $loop ): bool {
		return self::contains( $loop, array_merge( array( 'flexify-blocks/query-pagination' ), self::OPAQUE ) );
	}
}

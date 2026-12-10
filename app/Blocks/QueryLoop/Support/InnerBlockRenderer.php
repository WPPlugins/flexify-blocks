<?php
/**
 * Keeps manually-rendered child blocks in sync with filtered context and parsed data.
 *
 * @package FlexifyBlocks\Blocks\QueryLoop
 */

namespace FlexifyBlocks\Blocks\QueryLoop\Support;

defined( 'ABSPATH' ) || exit;

final class InnerBlockRenderer {

	/**
	 * Apply the same child-block filters and dependent refreshes used by WP_Block::render().
	 *
	 * The refresh methods are available in WordPress 6.8+. Older supported versions rebuild
	 * the child block with its filtered context so descendants still receive the update.
	 *
	 * @param \WP_Block $inner  Child block instance.
	 * @param \WP_Block $parent Parent block instance.
	 */
	public static function render( \WP_Block $inner, \WP_Block $parent ): string {
		$source_block   = $inner->parsed_block;
		$source_context = $inner->context;

		// WordPress core hook names are fixed and must match the names used by core.
		$inner->parsed_block = apply_filters( 'render_block_data', $inner->parsed_block, $source_block, $parent ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$inner->context      = apply_filters( 'render_block_context', $inner->context, $inner->parsed_block, $parent ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

		$context_changed = $inner->context !== $source_context;
		$block_changed   = $inner->parsed_block !== $source_block;

		if ( $context_changed && method_exists( $inner, 'refresh_context_dependents' ) ) {
			$inner->refresh_context_dependents();
		} elseif ( $block_changed && method_exists( $inner, 'refresh_parsed_block_dependents' ) ) {
			$inner->refresh_parsed_block_dependents();
		} elseif ( $context_changed || $block_changed ) {
			$inner = self::rebuild( $inner );
		}

		return $inner->render();
	}

	/**
	 * Recreate a child block on WordPress versions without WP_Block's dependent-refresh methods.
	 *
	 * `available_context` and `registry` are protected WP_Block properties. Reflection is
	 * used only for this compatibility path so the replacement retains custom block context
	 * and the same registry as the original instance.
	 */
	private static function rebuild( \WP_Block $inner ): \WP_Block {
		$available_context = self::protected_value( $inner, 'available_context' );
		$registry          = self::protected_value( $inner, 'registry' );
		$context           = (array) $inner->context;
		$block_type        = $registry->get_registered( $inner->parsed_block['blockName'] ?? '' );
		$uses_context      = $block_type ? (array) $block_type->uses_context : array();

		// Preserve context removals as well as changed and newly added values.
		foreach ( $uses_context as $context_name ) {
			if ( array_key_exists( $context_name, $context ) ) {
				$available_context[ $context_name ] = $context[ $context_name ];
			} else {
				unset( $available_context[ $context_name ] );
			}
		}

		$available_context = array_merge( (array) $available_context, $context );

		return new \WP_Block( $inner->parsed_block, $available_context, $registry );
	}

	/**
	 * Read one protected property from WP_Block for the pre-6.8 compatibility path.
	 *
	 * @param \WP_Block $block    Block instance.
	 * @param string    $property Property name.
	 * @return mixed
	 */
	private static function protected_value( \WP_Block $block, string $property ) {
		$reflection = new \ReflectionProperty( \WP_Block::class, $property );
		$reflection->setAccessible( true );

		return $reflection->getValue( $block );
	}
}

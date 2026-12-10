<?php
/**
 * Registers the Advanced Slider block family.
 *
 * BlockLoader calls this module on WordPress init for a complete, enabled
 * catalog entry. The module verifies the built block metadata and registers
 * the slider assets, then attaches the shared editor context and render filters.
 *
 * @package FlexifyBlocks\Blocks\Slider
 */

namespace FlexifyBlocks\Blocks\Slider;

use FlexifyBlocks\Blocks\Slider\Render\ControlBlocks;
use FlexifyBlocks\Blocks\Slider\Render\Slider;
use FlexifyBlocks\Blocks\Slider\Render\SliderWrapper;
use WP_Block_Type_Registry;
use FlexifyBlocks\Admin\BlockSettings;

defined( 'ABSPATH' ) || exit;

final class Module {
	public const BLOCK_NAME = 'flexify-blocks/slider';

	private const BLOCKS = array(
		'slider'           => array( Slider::class, 'render' ),
		'slider-wrapper'   => array( SliderWrapper::class, 'render' ),
		'slider-item'      => null,
		'slider-previous'  => array( ControlBlocks::class, 'arrow' ),
		'slider-next'      => array( ControlBlocks::class, 'arrow' ),
		'slider-dots'      => array( ControlBlocks::class, 'dots' ),
		'slider-counter'   => array( ControlBlocks::class, 'counter' ),
		'slider-progress'  => null,
		'slider-scrollbar' => null,
	);

	public static function register_blocks(): void {
		if ( WP_Block_Type_Registry::get_instance()->is_registered( self::BLOCK_NAME ) ) {
			return;
		}

		foreach ( array_keys( self::BLOCKS ) as $slug ) {
			if ( ! is_file( FLBL_BLOCKS_DIR . $slug . '/block.json' ) ) {
				return;
			}
		}
		if ( ! Assets::register() ) {
			return;
		}

		foreach ( self::BLOCKS as $slug => $render ) {
			$registered = register_block_type( FLBL_BLOCKS_DIR . $slug );
			if ( ! $registered ) {
				continue;
			}
			foreach ( $registered->editor_script_handles as $handle ) {
				if ( 'slider' === $slug ) {
					$active = BlockSettings::get_active_blocks();
					wp_localize_script( $handle, 'flblSliderModes', array(
						'slider'   => (bool) ( $active['slider'] ?? true ),
						'carousel' => (bool) ( $active['carousel'] ?? true ),
					) );
				}
				$script = wp_scripts()->query( $handle, 'registered' );
				if ( $script ) {
					$script->deps[] = Assets::EDITOR_CONTEXT;
				}
			}
			if ( $render ) {
				add_filter( 'render_block_' . $registered->name, $render, 10, 2 );
			}
		}
	}
}

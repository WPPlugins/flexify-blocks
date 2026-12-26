<?php
namespace FlexifyBlocks\Blocks\Marquee;

defined( 'ABSPATH' ) || exit;

final class Module {
	/** Advanced also needs the item when Simple is disabled in the dashboard. */
	public static function register_shared(): bool {
		foreach ( [ 'engine', 'editor' ] as $name ) {
			$handle = 'flexify-blocks-marquee-' . $name;
			if ( wp_script_is( $handle, 'registered' ) ) {
				continue;
			}
			$base = 'build/shared/marquee/' . $name;
			if ( ! is_readable( FLBL_DIR . $base . '.asset.php' ) || ! is_file( FLBL_DIR . $base . '.js' ) ) {
				return false;
			}
			$asset = require FLBL_DIR . $base . '.asset.php';
			wp_register_script( $handle, FLBL_URL . $base . '.js', $asset['dependencies'], $asset['version'], true );
		}

		return \WP_Block_Type_Registry::get_instance()->is_registered( 'flexify-blocks/marquee-item' )
			|| (bool) register_block_type( FLBL_BLOCKS_DIR . 'marquee-item' );
	}

	public static function register_blocks(): void {
		if ( self::register_shared() ) {
			register_block_type( FLBL_BLOCKS_DIR . 'marquee-simple' );
		}
	}
}

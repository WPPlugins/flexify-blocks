<?php
/**
 * Registers the Advanced Query Loop block family.
 *
 * BlockLoader calls this module on WordPress init for a complete, enabled
 * catalog entry. The module verifies the built block metadata, then sets up
 * the editor preview routes, AJAX pagination, and per-post child rendering.
 *
 * @package FlexifyBlocks\Blocks\QueryLoop
 */

namespace FlexifyBlocks\Blocks\QueryLoop;

use FlexifyBlocks\Blocks\QueryLoop\Query\Fragment;
use FlexifyBlocks\Blocks\QueryLoop\Rest\RestController;
use WP_Block_Type_Registry;

defined( 'ABSPATH' ) || exit;

final class Module {
	private const BLOCK_NAME = 'flexify-blocks/query-loop';

	const BLOCKS = array(
		'query-loop',
		'query-template',
		'query-no-results',
		'query-pagination',
		'query-pagination-previous',
		'query-pagination-numbers',
		'query-pagination-next',
		'query-pagination-load-more',
		'query-pagination-infinite',
	);

	public static function register_blocks(): void {
		if ( WP_Block_Type_Registry::get_instance()->is_registered( self::BLOCK_NAME ) ) {
			return;
		}

		foreach ( self::BLOCKS as $slug ) {
			if ( ! is_file( FLBL_BLOCKS_DIR . $slug . '/block.json' ) ) {
				return;
			}
		}

		add_action( 'rest_api_init', array( RestController::class, 'register_routes' ) );
		add_action( 'template_redirect', array( Fragment::class, 'start' ), 0 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'defer_view_script' ) );
		add_filter( 'block_type_metadata_settings', array( __CLASS__, 'filter_settings' ), 10, 2 );

		foreach ( self::BLOCKS as $slug ) {
			register_block_type( FLBL_BLOCKS_DIR . $slug );
		}
	}

	/** The front-end script is not needed to paint the page: load it with `defer` (WordPress 6.3+). */
	public static function defer_view_script(): void {
		if ( wp_script_is( 'flexify-blocks-query-loop-view-script', 'registered' ) ) {
			wp_script_add_data( 'flexify-blocks-query-loop-view-script', 'strategy', 'defer' );
		}
	}

	/**
	 * - skip_inner_blocks: the default WP_Block::render() would render the children BEFORE our callback,
	 *   i.e. without a post. (Same flag core uses for post-template / comment-template, WooCommerce for product-template.)
	 * - the front-end script is enqueued only when the loop really needs AJAX (see src/blocks/query-loop/render.php).
	 */
	public static function filter_settings( array $settings, array $metadata ): array {
		$name = $metadata['name'] ?? '';
		// These blocks render their inner blocks themselves (once per item / only when needed).
		if ( in_array( $name, array( self::BLOCK_NAME, 'flexify-blocks/query-template', 'flexify-blocks/query-no-results' ), true ) ) {
			$settings['skip_inner_blocks'] = true;
		}
		if ( self::BLOCK_NAME === $name ) {
			$settings['view_script_handles'] = array();
		}
		return $settings;
	}
}

<?php
/**
 * Module bootstrap: registers the blocks and wires the REST routes.
 *
 * @package FlexifyBlocks\QueryLoop
 */

namespace FlexifyBlocks\QueryLoop;

use FlexifyBlocks\Admin\BlockSettings;
use FlexifyBlocks\QueryLoop\Query\Fragment;
use FlexifyBlocks\QueryLoop\Rest\RestController;

defined( 'ABSPATH' ) || exit;

final class Module {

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

	private static $booted    = false;
	private static $build_dir = '';

	/**
	 * @param string $build_dir Folder that contains build/<block>/block.json (output of `npm run build`).
	 */
	public static function boot( string $build_dir ): void {
		if ( self::$booted || ! self::is_enabled() ) {
			return;
		}
		self::$booted    = true;
		self::$build_dir = untrailingslashit( $build_dir );

		add_action( 'init', array( __CLASS__, 'register_blocks' ) );
		add_action( 'rest_api_init', array( RestController::class, 'register_routes' ) );
		add_action( 'template_redirect', array( Fragment::class, 'start' ), 0 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'defer_view_script' ) );
		// Works no matter who calls register_block_type() (this loader or your own block loader).
		add_filter( 'block_type_metadata_settings', array( __CLASS__, 'filter_settings' ), 10, 2 );
	}

	/** Keep the feature toggle in sync with the main Flexify Blocks catalog. */
	private static function is_enabled(): bool {
		$active_blocks = BlockSettings::get_active_blocks();

		return ! is_array( $active_blocks ) || empty( $active_blocks ) || ! array_key_exists( 'query-loop', $active_blocks ) || ! empty( $active_blocks['query-loop'] );
	}

	/** The front-end script is not needed to paint the page: load it with `defer` (WordPress 6.3+). */
	public static function defer_view_script(): void {
		if ( wp_script_is( 'flexify-blocks-query-loop-view-script', 'registered' ) ) {
			wp_script_add_data( 'flexify-blocks-query-loop-view-script', 'strategy', 'defer' );
		}
	}

	public static function register_blocks(): void {
		foreach ( self::BLOCKS as $slug ) {
			$dir = self::$build_dir . '/' . $slug;
			if ( file_exists( $dir . '/block.json' ) ) {
				register_block_type( $dir );
			}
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
		if ( in_array( $name, array( 'flexify-blocks/query-loop', 'flexify-blocks/query-template', 'flexify-blocks/query-no-results' ), true ) ) {
			$settings['skip_inner_blocks'] = true;
		}
		if ( 'flexify-blocks/query-loop' === $name ) {
			$settings['view_script_handles'] = array();
		}
		return $settings;
	}
}

<?php 

namespace FlexifyBlocks\Core;
use FlexifyBlocks\Traits\Singleton;
use FlexifyBlocks\Config\BlockList;
use FlexifyBlocks\Blocks\DynamicContent\AuthorFieldAccess;
use FlexifyBlocks\Blocks\Forms\FormStyler;
use FlexifyBlocks\Admin\BlockSettings;
use FlexifyBlocks\Breakpoints\BreakPointsManager;
use FlexifyBlocks\Breakpoints\Module as BreakpointsModule;

defined( 'ABSPATH' ) || exit;

final class BlockLoader {

    use Singleton;

	/**
	 * Constructor.
	 *
	 * @since  1.0.0
	 */
	public function __construct() {
        AuthorFieldAccess::register();

        /** Register Block Categories*/
        if (version_compare(get_bloginfo('version'), '5.8', '>=')) {
            add_filter('block_categories_all', [$this, 'block_top_categories'], PHP_INT_MAX );
        } else {
            add_filter('block_categories', [$this, 'block_top_categories'], PHP_INT_MAX );
        }

        /**regidter block scripts*/
        add_action( 'enqueue_block_editor_assets', function(){
            wp_enqueue_script(
                'flexify-blocks-editor',
                FLBL_URL . 'build/editor.js',
                ['wp-blocks', 'wp-block-editor', 'wp-editor', 'wp-element', 'wp-data', 'wp-core-data', 'wp-dom-ready', 'wp-api-fetch'],
                filemtime( FLBL_DIR . 'build/editor.js' ),
                true // Load script in the footer.
            );
            wp_localize_script( 'flexify-blocks-editor', 'flexifyBlocksData', [
                'faIconsUrl' => FLBL_URL . 'assets/data/fa-icons.json',
                'fontPresets' => LocalFonts::options(),
                'canConfigureAuthorFields' => AuthorFieldAccess::can_configure(),
                'canEditCss' => BlockCssAccess::can_edit(),
                'dynamicImagePlaceholderUrl' => FLBL_URL . 'assets/images/placeholder.webp',
            ] );
            wp_enqueue_style(
                'flexify-blocks-editor',
                FLBL_URL . 'build/editor.css',
                array(), 
                FLBL_VERSION
            );
        } );

        add_action( 'init', function(){
            wp_enqueue_style(
                'flexify-blocks-style',
                FLBL_URL .('assets/css/style.css'),
                array(), 
                FLBL_VERSION
            ); 
        } );

        add_action( 'init', [$this, 'register_all_blocks']);
		add_filter( 'pre_render_block', [ $this, 'hide_navigation_demo' ], 10, 2 );

	}

	/** Keep editor previews out of rendered output and skip their inner block rendering. */
	public function hide_navigation_demo( $pre_render, array $block ) {
		if (
			'flexify-blocks/navigation' === ( $block['blockName'] ?? null )
			&& true === ( $block['attrs']['demoMenu'] ?? false )
		) {
			return '';
		}

		return $pre_render;
	}

	public function register_all_blocks() {
		$blocks_list   = BlockList::instance()->all();
		$active_blocks = BlockSettings::get_active_blocks();

		foreach ( $blocks_list as $slug => $block ) {
			if ( true !== ( $block['complete'] ?? false ) ) {
				continue;
			}
			if ( array_key_exists( $slug, $active_blocks ) && ! $active_blocks[ $slug ] ) {
				continue;
			}

			// The module registers the parent and its child blocks together.
			if ( isset( $block['module'] ) ) {
				$block['module']::register_blocks();
				continue;
			}

			$blocks_dir = FLBL_BLOCKS_DIR . $slug;
			if ( ! file_exists( $blocks_dir ) ) {
				continue;
			}

			$registered = register_block_type( $blocks_dir );
			if ( ! $registered ) {
				continue;
			}
			if ( in_array( $slug, [ 'contact-form-7', 'fluent-form' ], true ) && ! empty( $registered->editor_script_handles[0] ) ) {
				FormStyler::register_editor( $slug, $registered->editor_script_handles[0] );
			}
			if ( 'container' === $slug && ! empty( $registered->editor_script_handles[0] ) ) {
				$handle = $registered->editor_script_handles[0];
				add_action( 'enqueue_block_editor_assets', static function () use ( $handle ) {
					wp_localize_script( $handle, 'flblContainerDefaults', ContainerDefaults::values() );
				} );
			}
			if ( 'navigation' === $slug && ! empty( $registered->style_handles[0] ) ) {
				$handle = $registered->style_handles[0];
				add_action( 'wp_enqueue_scripts', static function () use ( $handle ) {
					$widths = BreakpointsModule::is_enabled()
						? array_column( BreakPointsManager::layout_devices(), 'maxWidth', 'id' )
						: array();
					wp_add_inline_style( $handle, sprintf(
						'@media (max-width: %dpx) { .flbl-navigation { --flbl-navigation-mobile-toggle: flex; --flbl-navigation-inline-menu: none; } }',
						$widths['mobile-portrait'] ?? 480
					) );
				} );
			}
		}
	}
    
    public function block_top_categories( $categories ) {
        $flbl_categories = array(
            array(
                'slug'  => 'flexify-blocks',
                'title' => __( 'Flexify Blocks', 'flexify-blocks' ),
            )
        );

        return array_merge( $flbl_categories, $categories );
    }

}

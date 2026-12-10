<?php
/**
 * Register slider assets and start fetching on pages containing a slider.
 *
 * @package FlexifyBlocks\Blocks\Slider
 */

namespace FlexifyBlocks\Blocks\Slider;

use FlexifyBlocks\Blocks\Slider\Render\Labels;

defined( 'ABSPATH' ) || exit;

final class Assets {
	private const HANDLE = 'flexify-blocks-slider';
	public const EDITOR_CONTEXT = self::HANDLE . '-editor-context';

	public static function register(): bool {
		$directory = FLBL_BLOCKS_DIR . 'slider/';
		if ( ! is_file( $directory . 'runtime.asset.php' ) || ! is_file( $directory . 'editor-context.asset.php' ) ) {
			return false;
		}

		$url     = FLBL_URL . 'build/blocks/slider/';
		$assets  = require $directory . 'runtime.asset.php';
		$context = require $directory . 'editor-context.asset.php';

		wp_register_script(
			self::EDITOR_CONTEXT,
			$url . 'editor-context.js',
			$context['dependencies'],
			$context['version'],
			true
		);
		wp_register_script(
			self::HANDLE . '-view',
			$url . 'view.js',
			array(),
			$assets['view'],
			array( 'strategy' => 'defer' )
		);
		foreach ( $assets['styles'] as $slug => $version ) {
			wp_register_style( self::HANDLE . '-' . $slug, $url . $slug . '.css', array(), $version );
		}

		// The toolbar, inspector and preview loader run in the editor shell.
		add_action( 'enqueue_block_editor_assets', static function () use ( $url, $assets ): void {
			wp_enqueue_style( self::HANDLE . '-inspector' );
			$config = array(
				'labels'     => Labels::all(),
				'previewUrl' => $url . $assets['preview'],
			);
			wp_add_inline_script( self::EDITOR_CONTEXT, 'window.flblSliderEditor = ' . wp_json_encode( $config ) . ';', 'before' );
		} );

		// Fetch the frontend assets in the head when the current post contains a slider.
		add_action( 'wp_enqueue_scripts', static function (): void {
			if ( is_singular() && has_block( Module::BLOCK_NAME, get_queried_object() ) ) {
				self::enqueueStyle();
				wp_enqueue_script( self::HANDLE . '-view' );
			}
		} );

		return true;
	}

	/** Share one breakpoint map and one first-paint stylesheet across all sliders on the page. */
	private static function enqueueStyle(): void {
		$handle = self::HANDLE . '-style';
		wp_enqueue_style( $handle );
		static $configured = false;
		if ( $configured ) {
			return;
		}
		$configured = true;
		$widths = Layout::managedWidths();
		if ( ! $widths ) {
			return;
		}
		wp_add_inline_script( self::HANDLE . '-view', 'window.flblSliderBreakpoints=' . wp_json_encode( $widths ) . ';', 'before' );

		$defaults = '';
		$rules = array();
		$wider = 'desktop';
		foreach ( $widths as $key => $min ) {
			$profile = '';
			foreach ( array( 'view', 'gap', 'height' ) as $field ) {
				$var = '--flbl-slider-' . $field;
				$profile .= "$var:var($var-$key);";
				if ( 'desktop' !== $key ) {
					// Define the fallback on each root so nested sliders inherit from their own wider profile.
					$defaults .= "$var-$key:var($var-$wider);";
				}
			}
			$rule = ".flbl-slider:not(.flbl-slider-edit-root,[data-flbl-slider-preview-device]){{$profile}}";
			$rules[] = $min ? "@media(min-width:{$min}px){{$rule}}" : $rule;
			$wider = $key;
		}
		wp_add_inline_style( $handle, ( $defaults ? ".flbl-slider{{$defaults}}" : '' ) . implode( '', array_reverse( $rules ) ) );
	}

	/** Cover the first slider rendered from a template part or synced pattern after wp_head. */
	public static function stylesForRender(): string {
		$handle = self::HANDLE . '-style';
		self::enqueueStyle();
		if ( ! did_action( 'wp_head' ) || wp_style_is( $handle, 'done' ) || is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return '';
		}
		ob_start();
		wp_styles()->do_items( array( $handle ) );
		return (string) ob_get_clean();
	}
}

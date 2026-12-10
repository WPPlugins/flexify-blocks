<?php
/**
 * Render the slider root and apply the first-paint control state.
 *
 * @package FlexifyBlocks\Blocks\Slider
 */

namespace FlexifyBlocks\Blocks\Slider\Render;

use FlexifyBlocks\Blocks\Slider\Assets;
use WP_HTML_Tag_Processor;

final class Slider {
	public static function render( string $content, array $block ): string {
		// Render-time enqueuing also covers sliders in templates and synced patterns.
		$styles   = Assets::stylesForRender();
		$labels   = Labels::all();
		$attrs    = $block['attrs'] ?? array();
		$controls = InitialControls::prepare( $content, $attrs, $labels );
		$html     = new WP_HTML_Tag_Processor( $controls['content'] );
		if ( $html->next_tag( array( 'class_name' => 'flbl-slider' ) ) ) {
			if ( true === ( $attrs['eager'] ?? false ) ) {
				$html->set_attribute( 'data-flbl-slider-eager', '' );
			}
			$html->set_attribute( 'aria-roledescription', $labels['carousel'] );
			if ( ! $html->get_attribute( 'aria-label' ) ) {
				$html->set_attribute( 'aria-label', $labels['gallery'] );
			}
			if ( $controls['dotProfiles'] ) {
				$html->set_attribute( 'data-flbl-slider-dot-profiles', wp_json_encode( $controls['dotProfiles'] ) );
			}
			if ( '' !== $controls['style'] ) {
				$style = rtrim( (string) $html->get_attribute( 'style' ), '; ' );
				$html->set_attribute( 'style', ltrim( $style . ';' . $controls['style'], ';' ) );
			}
		}
		return $styles . $html->get_updated_html();
	}
}

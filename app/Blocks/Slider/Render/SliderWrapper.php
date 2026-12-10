<?php
/**
 * Render the Slider Wrapper's focus target, lifecycle marker and no-script styles.
 *
 * @package FlexifyBlocks\Blocks\Slider
 */

namespace FlexifyBlocks\Blocks\Slider\Render;

use WP_HTML_Tag_Processor;

final class SliderWrapper {
	/** Enhance the Slider Wrapper in its own render hook, wherever the author placed it. */
	public static function render( string $content, array $block ): string {
		$html = new WP_HTML_Tag_Processor( $content );
		// Add focusability after post filtering for authors without unfiltered_html.
		if ( ! $html->next_tag( array( 'class_name' => 'flbl-slider-wrapper' ) ) ) {
			return $content;
		}
		$labels = Labels::all();
		$html->set_attribute( 'tabindex', '0' );
		$html->set_attribute( 'aria-label', $labels['sliderWrapper'] );
		$marker = '<flexify-slider-runtime class="flbl-slider-sr-only" data-labels="' . esc_attr( wp_json_encode( $labels ) ) . '"></flexify-slider-runtime>';
		$count = 0;
		foreach ( $block['innerBlocks'] as $item ) {
			if ( 'flexify-blocks/slider-item' === $item['blockName'] ) {
				++$count;
			}
		}
		// With scripting disabled, all slides remain reachable by native swiping or keyboard scrolling.
		$fallback = '<noscript><style>.flbl-slider .flbl-slider-wrapper:not(.swiper-initialized){overflow:var(--flbl-slider-native-overflow,auto hidden)}.flbl-slider :is(.flbl-slider-arrow,.flbl-slider-dots,.flbl-slider-counter,.flbl-slider-play,.flbl-slider-progress,.flbl-slider-scrollbar){display:none}</style></noscript>';
		return Slots::marker( 'items:' . $count ) . $html->get_updated_html() . $marker . $fallback;
	}
}

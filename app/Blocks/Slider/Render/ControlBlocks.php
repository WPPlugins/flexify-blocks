<?php
/**
 * Prepare individual navigation blocks during WordPress's child render hooks.
 *
 * @package FlexifyBlocks\Blocks\Slider
 */

namespace FlexifyBlocks\Blocks\Slider\Render;

use FlexifyBlocks\Core\SupportSvg;
use WP_HTML_Tag_Processor;

final class ControlBlocks {
	public static function arrow( string $content, array $block ): string {
		$html = new WP_HTML_Tag_Processor( $content );
		if ( ! $html->next_tag( 'BUTTON' ) ) {
			return $content;
		}

		$previous = 'flexify-blocks/slider-previous' === $block['blockName'];
		$html->set_attribute( 'aria-label', Labels::arrow( $previous ) );
		$html->set_attribute( $previous ? 'data-flbl-slider-first-prev' : 'data-flbl-slider-first-next', '' );
		$content = $html->get_updated_html();
		$svg     = SupportSvg::instance();
		return class_exists( '\DOMDocument' ) ? $svg->sanitizeBlockMarkup( $content ) : wp_kses_post( $content );
	}

	public static function counter( string $content ): string {
		return self::appendInside( $content, '</div>', Slots::marker( 'counter' ) );
	}

	public static function dots( string $content ): string {
		return self::appendInside( $content, '</div>', Slots::marker( 'dots' ) );
	}

	private static function appendInside( string $content, string $closingTag, string $inner ): string {
		$end = strpos( $content, $closingTag );
		return false === $end ? $content : substr_replace( $content, $inner, $end, 0 );
	}
}

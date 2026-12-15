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
		$content = SupportSvg::instance()->sanitizeBlockMarkup( $html->get_updated_html() );
		if ( ! class_exists( 'DOMDocument' ) ) {
			$content = wp_kses_post( $content );
		}
		if ( false !== stripos( $content, '<svg' ) ) {
			return $content;
		}

		// Match ArrowIcon's default chevrons and keep the RTL/vertical transform.
		$path  = $previous ? 'M15 5l-7 7 7 7' : 'M9 5l7 7-7 7';
		$arrow = '<span class="flbl-slider-arrow-icon is-default" aria-hidden="true">'
			. '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">'
			. '<path d="' . $path . '"/></svg></span>';
		return preg_replace( '~<span\b[^>]*\sclass="flbl-slider-arrow-icon(?: is-default)?"[^>]*>\s*</span>~', $arrow, $content, 1 ) ?? $content;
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

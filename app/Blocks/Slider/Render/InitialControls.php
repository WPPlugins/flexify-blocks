<?php
/**
 * Fill the owning slider's controls before the browser downloads JavaScript.
 *
 * @package FlexifyBlocks\Blocks\Slider
 */

namespace FlexifyBlocks\Blocks\Slider\Render;

use FlexifyBlocks\Blocks\Slider\Layout;

final class InitialControls {
	private const DOT_LIMIT = 7;

	/** Return the completed markup and the root's initial control styles. */
	public static function prepare( string $content, array $attrs, array $labels ): array {
		$count     = Slots::consumeSlideCount( $content );
		$dots_slot = Slots::marker( 'dots' );
		$has_dots  = false !== strpos( $content, $dots_slot );
		$layout    = Layout::initialPages( $count, $attrs, $has_dots ? self::DOT_LIMIT : 0 );
		$pages     = $layout['pages'];
		$style     = array();
		if ( false !== strpos( $content, 'data-flbl-slider-progress=' ) ) {
			$style[] = '--flbl-slider-initial-progress:' . ( $pages ? 1 / $pages : 0 );
		}
		$wrap    = in_array( $attrs['motion'] ?? 'loop', array( 'loop', 'rewind' ), true );
		$content = strtr( $content, array(
			Slots::marker( 'counter' ) => ( $count ? 1 : 0 ) . ' / ' . $count,
			$dots_slot                => self::dots( $layout['positions'], $pages, $labels['goPage'], ! empty( $layout['dotProfiles'] ) ),
			' data-flbl-slider-first-prev=""' => ! $wrap || $pages < 2 ? ' disabled' : '',
			' data-flbl-slider-first-next=""' => $pages < 2 ? ' disabled' : '',
		) );
		return array( 'content' => $content, 'style' => implode( ';', $style ), 'dotProfiles' => $layout['dotProfiles'] );
	}

	private static function dots( array $positions, int $pages, string $labelTemplate, bool $responsive ): string {
		$dots = '';
		foreach ( $positions as $page => $slide ) {
			$current = $page + 1;
			$label   = strtr( $labelTemplate, array( '{current}' => (string) $current, '{total}' => (string) $pages ) );
			$dots   .= '<button type="button" class="flbl-slider-dot" data-flbl-slider-page="' . $current . '" data-flbl-slider-slide="' . $slide . '" aria-label="' . esc_attr( $label ) . '"' .
				( $responsive ? ' data-flbl-slider-provisional-dot' : '' ) .
				( 1 === $current ? ' aria-current="true"' : '' ) . '></button>';
		}
		return $dots;
	}
}

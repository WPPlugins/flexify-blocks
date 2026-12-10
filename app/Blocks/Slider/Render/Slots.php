<?php
/**
 * Private markers passed from child render hooks to the owning slider.
 *
 * @package FlexifyBlocks\Blocks\Slider
 */

namespace FlexifyBlocks\Blocks\Slider\Render;

final class Slots {
	private static ?string $prefix = null;

	/** The prefix isolates these markers from authored HTML. Nested sliders consume theirs first. */
	public static function marker( string $name ): string {
		self::$prefix = self::$prefix ?? '<!--flbl-slider-' . wp_generate_uuid4() . ':';
		return self::$prefix . $name . '-->';
	}

	/** Consume every Slider Wrapper marker, taking the count from the first Slider Wrapper. */
	public static function consumeSlideCount( string &$content ): int {
		static $pattern;
		$pattern = $pattern ?? '/' . str_replace( 'COUNT', '(\d+)', preg_quote( self::marker( 'items:COUNT' ), '/' ) ) . '/';
		$count   = null;
		$content = preg_replace_callback(
			$pattern,
			static function ( array $match ) use ( &$count ): string {
				$count = $count ?? (int) $match[1];
				return '';
			},
			$content
		);
		return $count ?? 0;
	}
}

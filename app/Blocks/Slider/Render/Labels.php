<?php
/**
 * Localized labels shared by the frontend markup and editor preview.
 *
 * @package FlexifyBlocks\Blocks\Slider
 */

namespace FlexifyBlocks\Blocks\Slider\Render;

final class Labels {
	/** Localize at render time so switching the site language never changes saved HTML. */
	public static function all(): array {
		return array(
			'gallery'       => __( 'Featured slides', 'flexify-blocks' ),
			'carousel'      => __( 'carousel', 'flexify-blocks' ),
			'slide'         => __( 'slide', 'flexify-blocks' ),
			'sliderWrapper' => __( 'Slides', 'flexify-blocks' ),
			'previous'      => self::arrow( true ),
			'next'          => self::arrow( false ),
			'start'         => __( 'Start rotation', 'flexify-blocks' ),
			'pause'         => __( 'Stop rotation', 'flexify-blocks' ),
			/* translators: Preserve {current} and {total} as position placeholders. */
			'position'      => __( 'Slide {current} of {total}', 'flexify-blocks' ),
			/* translators: Preserve {current} and {total} as page placeholders. */
			'page'          => __( 'Page {current} of {total}', 'flexify-blocks' ),
			/* translators: Preserve {current} and {total} as page placeholders. */
			'goPage'        => __( 'Go to page {current} of {total}', 'flexify-blocks' ),
			'progress'      => __( 'Slider progress', 'flexify-blocks' ),
			'scroll'        => __( 'Choose a slide page', 'flexify-blocks' ),
		);
	}

	public static function arrow( bool $previous ): string {
		return $previous
			? __( 'Previous slide', 'flexify-blocks' )
			: __( 'Next slide', 'flexify-blocks' );
	}
}

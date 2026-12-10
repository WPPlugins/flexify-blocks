<?php
/**
 * Loop Pagination – the <nav> around the pagination parts.
 *
 * Its inner blocks (Previous / Numbers / Next / Load More / Infinite Scroll) are rendered first by
 * WordPress and arrive as $content. This file only adds the wrapper and the data attributes view.js reads.
 *
 * @var array    $attributes paginationArrow, showLabel, ajax, updateUrl, scrollToTop.
 * @var string   $content    Rendered inner blocks.
 * @var WP_Block $block      Block instance.
 *
 * @package FlexifyBlocks\Blocks\QueryLoop
 */

use FlexifyBlocks\Blocks\QueryLoop\Query\BlockTree;
use FlexifyBlocks\Blocks\QueryLoop\Query\QueryState;

defined( 'ABSPATH' ) || exit;

// Included in WP_Block render scope; these are template locals, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

// One page only, or every part hid itself (e.g. Load More on the last page): no empty <nav>.
$state = QueryState::current();
if ( ! $state || $state->max_pages < 2 || '' === trim( (string) $content ) ) {
	return;
}

$attributes = is_array( $attributes ) ? $attributes : array();
$ajax       = ! isset( $attributes['ajax'] ) || ! empty( $attributes['ajax'] );
$update_url = ! empty( $attributes['updateUrl'] );
$scroll     = ! isset( $attributes['scrollToTop'] ) || ! empty( $attributes['scrollToTop'] );
$current    = min( max( 1, (int) $state->page ), max( 1, (int) $state->max_pages ) );

// Load More / Infinite Scroll are always AJAX (view.js reads `data-flbl-append` on their link), so the
// toggle only governs Previous / Numbers / Next.
$has_append = BlockTree::contains( $block, array( 'flexify-blocks/query-pagination-load-more', 'flexify-blocks/query-pagination-infinite' ) );
if ( ( $ajax || $has_append ) && wp_script_is( 'flexify-blocks-query-loop-view-script', 'registered' ) ) {
	wp_enqueue_script( 'flexify-blocks-query-loop-view-script' );
}

$wrapper_classes = array( 'flbl-query__pagination' );
if ( ! empty( $attributes['blockID'] ) && is_string( $attributes['blockID'] ) ) {
	$wrapper_classes[] = sanitize_html_class( $attributes['blockID'] );
}
if ( ! empty( $attributes['cssClasses'] ) && is_string( $attributes['cssClasses'] ) ) {
	foreach ( preg_split( '/\s+/', trim( $attributes['cssClasses'] ) ) as $custom_class ) {
		$custom_class = sanitize_html_class( $custom_class );
		if ( '' !== $custom_class ) {
			$wrapper_classes[] = $custom_class;
		}
	}
}
foreach ( array( 'visiblityDesktop' => 'hide-in-desktop', 'visiblityTablet' => 'hide-in-tablet', 'visiblityMobile' => 'hide-in-mobile' ) as $attribute => $class_name ) {
	if ( ! empty( $attributes[ $attribute ] ) ) {
		$wrapper_classes[] = $class_name;
	}
}
if ( ! empty( $attributes['backgroundOverlay'] ) ) {
	$wrapper_classes[] = 'flbl-has-overlay';
}

$wrapper = array(
	'class'                => implode( ' ', array_unique( $wrapper_classes ) ),
	'aria-label'           => __( 'Pagination', 'flexify-blocks' ),
	'data-flbl-pagination' => '',
	'data-flbl-ajax'       => $ajax ? '1' : '0',
	'data-flbl-update-url' => $update_url ? '1' : '0',
	'data-flbl-scroll'     => $scroll ? '1' : '0',
	'data-flbl-page'       => (string) $current,
	'data-flbl-pages'      => (string) $state->max_pages,
);
if ( ! empty( $attributes['cssId'] ) && is_string( $attributes['cssId'] ) ) {
	$wrapper['id'] = sanitize_html_class( $attributes['cssId'] );
}

$wrapper_attributes = get_block_wrapper_attributes( $wrapper );

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $content is rendered block markup.
printf( '<nav %s>%s</nav>', $wrapper_attributes, $content );

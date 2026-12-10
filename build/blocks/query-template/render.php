<?php
/**
 * Query Template – prints the inner blocks once per post of the loop's query.
 *
 * It never queries: it walks the WP_Query the loop already ran (QueryState), so core's "one extra query
 * per template" does not happen. Registered with `skip_inner_blocks` (see app/Blocks/QueryLoop/Module.php), so the
 * inner blocks are rendered here, once per post.
 *
 * Sections: 1 state & settings · 2 items · 3 output
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Block content (unused).
 * @var WP_Block $block      Block instance.
 *
 * @package FlexifyBlocks\Blocks\QueryLoop
 */

use FlexifyBlocks\Blocks\QueryLoop\Query\QueryState;
use FlexifyBlocks\Blocks\QueryLoop\Support\BlockContext;

defined( 'ABSPATH' ) || exit;

// Included in WP_Block render scope; these are template locals, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

/* ---------------------------------------------------------------------------------------------------
 * 1. State & settings (the layout belongs to this block because it controls the repeated items)
 * ------------------------------------------------------------------------------------------------ */

$state = QueryState::current();
if ( ! $state || ! $state->query->have_posts() ) {
	return;
}

$type          = $attributes['layoutType'] ?? 'grid';
$type          = in_array( $type, array( 'grid', 'auto', 'list', 'masonry' ), true ) ? $type : 'grid';
$equal_height  = ! empty( $attributes['equalHeight'] );

// A Core or Flexify featured image anywhere inside the template -> prime all thumbnails in one query.
$needs_thumbnails = false;
$pending          = array( $block->inner_blocks );
while ( $pending && ! $needs_thumbnails ) {
	foreach ( array_pop( $pending ) as $inner ) {
		$dynamic_image = isset( $inner->attributes['dynamicImg'] ) && is_array( $inner->attributes['dynamicImg'] )
			? $inner->attributes['dynamicImg']
			: array();
		$uses_featured_image = 'core/post-featured-image' === $inner->name
			|| ( 'core/cover' === $inner->name && ! empty( $inner->attributes['useFeaturedImage'] ) )
			|| ( 'flexify-blocks/image' === $inner->name
				&& ! empty( $dynamic_image['enable'] )
				&& 'post_featured_image' === ( $dynamic_image['type'] ?? '' ) );

		if ( $uses_featured_image ) {
			$needs_thumbnails = true;
			break;
		}
		if ( $inner->inner_blocks ) {
			$pending[] = $inner->inner_blocks;
		}
	}
}
if ( $needs_thumbnails ) {
	update_post_thumbnail_cache( $state->query );
}

/* ---------------------------------------------------------------------------------------------------
 * 2. Items – one <li> per post
 *
 * The inner blocks are rendered like core's Post Template does it: an unregistered block name means
 * "render only the inner content" (no wrapper, no block supports) and `dynamic => false` skips any
 * render_callback. The per-item context is also forced through an early `render_block_context` filter
 * (see app/Blocks/QueryLoop/Support/BlockContext.php).
 * ------------------------------------------------------------------------------------------------ */

// The state is authoritative for "which loop am I in": block context can be polluted by an outer loop's filter.
$query_id   = (int) $state->query_id;
$items_html = '';
$index      = 0;

while ( $state->query->have_posts() ) {
	$state->query->the_post();

	$post_id  = (int) get_the_ID();
	$item_ctx = BlockContext::item( $post_id, (string) get_post_type(), $index, $query_id );

	$instance              = $block->parsed_block;
	$instance['blockName'] = 'core/null';

	$ctx_filter = BlockContext::filter( $item_ctx );
	add_filter( 'render_block_context', $ctx_filter, 1 );
	$item_html = ( new WP_Block( $instance, array_merge( (array) $block->context, $item_ctx ) ) )->render( array( 'dynamic' => false ) );
	remove_filter( 'render_block_context', $ctx_filter, 1 );

	$items_html .= '<li class="' . esc_attr( implode( ' ', get_post_class( 'flbl-query__item', $post_id ) ) ) . '">' . $item_html . '</li>';

	QueryState::mark_displayed( $post_id );
	++$index;
}

// Restore the template tags of the main query (we ran a secondary loop).
wp_reset_postdata();

/* ---------------------------------------------------------------------------------------------------
 * 3. Output (the list classes are mirrored in src/shared/query-loop/utils/styleVars.js)
 * ------------------------------------------------------------------------------------------------ */

$list_classes = 'flbl-query__items is-layout-' . $type . ( $equal_height ? ' is-equal-height' : '' );
if ( ! empty( $attributes['blockID'] ) && is_string( $attributes['blockID'] ) ) {
	$list_classes .= ' ' . sanitize_html_class( $attributes['blockID'] );
}
if ( ! empty( $attributes['cssClasses'] ) && is_string( $attributes['cssClasses'] ) ) {
	$custom_classes = preg_split( '/\s+/', trim( $attributes['cssClasses'] ) );
	foreach ( $custom_classes as $custom_class ) {
		$custom_class = sanitize_html_class( $custom_class );
		if ( '' !== $custom_class ) {
			$list_classes .= ' ' . $custom_class;
		}
	}
}
foreach ( array( 'visiblityDesktop' => 'hide-in-desktop', 'visiblityTablet' => 'hide-in-tablet', 'visiblityMobile' => 'hide-in-mobile' ) as $attribute => $class_name ) {
	if ( ! empty( $attributes[ $attribute ] ) ) {
		$list_classes .= ' ' . $class_name;
	}
}
if ( ! empty( $attributes['backgroundOverlay'] ) ) {
	$list_classes .= ' flbl-has-overlay';
}

$wrapper_attributes = array( 'class' => $list_classes );
if ( ! empty( $attributes['cssId'] ) && is_string( $attributes['cssId'] ) ) {
	$wrapper_attributes['id'] = sanitize_html_class( $attributes['cssId'] );
}

// The frontend style rules are generated for this Query Template's blockID by src/blocks/query-template/style.js.
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- items are escaped above or are rendered block markup.
printf( '<ul %s>%s</ul>', get_block_wrapper_attributes( $wrapper_attributes ), $items_html );

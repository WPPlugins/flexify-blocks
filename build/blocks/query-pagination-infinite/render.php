<?php
/**
 * Infinite Scroll – a "next page" link that view.js turns into an append, triggered automatically (`data-flbl-infinite`) when the link scrolls into view. The link stays for keyboard and no-JS visitors.
 *
 * Nothing is printed on the last page.
 *
 * @var array    $attributes label.
 * @var string   $content    Block content (unused).
 * @var WP_Block $block      Block instance.
 *
 * @package FlexifyBlocks\Blocks\QueryLoop
 */

use FlexifyBlocks\Blocks\QueryLoop\Query\QueryState;

defined( 'ABSPATH' ) || exit;

// Included in WP_Block render scope; these are template locals, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$state = QueryState::current();
if ( ! $state || $state->max_pages < 2 ) {
	return;
}

$current = min( max( 1, (int) $state->page ), max( 1, (int) $state->max_pages ) );
if ( $current >= $state->max_pages ) {
	return;
}

// Label: custom text (plain, markup stripped) or the default.
$label = is_array( $attributes ) && isset( $attributes['label'] ) ? trim( wp_strip_all_tags( (string) $attributes['label'] ) ) : '';
if ( '' === $label ) {
	$label = __( 'Loading', 'flexify-blocks' );
}

printf(
	'<a href="%1$s" %2$s data-flbl-append data-flbl-infinite data-flbl-url="%1$s">%3$s</a>',
	esc_url( $state->page_url( $current + 1 ) ),
	get_block_wrapper_attributes( array( 'class' => 'flbl-query__load-more is-infinite' ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core escapes the block wrapper attributes.
	esc_html( $label )
);

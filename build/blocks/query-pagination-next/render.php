<?php
/**
 * Next Page – one link to the neighbouring page: arrow + label.
 *
 * Like core: no Next on the last page.
 * The arrow style and the "show label" switch come from the Pagination block through block context.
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

// Arrow glyph ('' = none).
$arrow  = $block->context['flexify-blocks/paginationArrow'] ?? 'chevron';
$glyphs = array(
	'chevron' => array( '‹', '›' ),
	'arrow'   => array( '←', '→' ),
);
$glyph = is_string( $arrow ) && isset( $glyphs[ $arrow ] ) ? $glyphs[ $arrow ][ 1 ] : '';

// Label: custom text (plain, markup stripped) or the default.
$label = is_array( $attributes ) && isset( $attributes['label'] ) ? trim( wp_strip_all_tags( (string) $attributes['label'] ) ) : '';
if ( '' === $label ) {
	$label = __( 'Next Page', 'flexify-blocks' );
}

// Without an arrow the label is the only thing to click, so it can never be hidden; otherwise it stays
// in the markup for screen readers when "show label" is off.
$show_label = (bool) ( $block->context['flexify-blocks/showLabel'] ?? true ) || '' === $glyph;
$label_html = '<span class="flbl-query__label">' . ( $show_label ? esc_html( $label ) : '<span class="screen-reader-text">' . esc_html( $label ) . '</span>' ) . '</span>';
$arrow_html = '' !== $glyph ? '<span class="flbl-query__arrow" aria-hidden="true">' . esc_html( $glyph ) . '</span>' : '';

printf(
	'<a href="%1$s" rel="next" %2$s>%3$s</a>',
	esc_url( $state->page_url( $current + 1 ) ),
	get_block_wrapper_attributes( array( 'class' => 'flbl-query__next' ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core escapes the block wrapper attributes.
	wp_kses(
		$label_html . $arrow_html,
		array(
			'span' => array(
				'class'       => true,
				'aria-hidden' => true,
			),
		)
	)
);

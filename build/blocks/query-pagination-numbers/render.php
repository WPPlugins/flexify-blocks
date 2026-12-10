<?php
/**
 * Page Numbers – first, last and `midSize` pages around the current one, with "…" for the gaps.
 *
 * @var array    $attributes midSize.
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

$max     = (int) $state->max_pages;
$current = min( max( 1, (int) $state->page ), max( 1, $max ) );
$mid     = is_array( $attributes ) && isset( $attributes['midSize'] ) ? max( 0, min( 10, (int) $attributes['midSize'] ) ) : 1;

$start = max( 2, $current - $mid );
$end   = min( $max - 1, $current + $mid );
$pages = array( 1, $max );

if ( $start <= $end ) {
	$pages = array_merge( $pages, range( $start, $end ) );
}

$pages = array_values( array_unique( $pages ) );
sort( $pages, SORT_NUMERIC );

$numbers_html = '';
$last         = 0;

foreach ( $pages as $n ) {
	if ( $last && $n > $last + 1 ) {
		$numbers_html .= '<span class="flbl-query__dots" aria-hidden="true">…</span>';
	}
	if ( $n === $current ) {
		$numbers_html .= sprintf( '<span class="flbl-query__page is-current" aria-current="page">%d</span>', $n );
	} else {
		$numbers_html .= sprintf(
			'<a class="flbl-query__page" href="%1$s" aria-label="%2$s">%3$d</a>',
			esc_url( $state->page_url( $n ) ),
			/* translators: %d: page number. */
			esc_attr( sprintf( __( 'Page %d', 'flexify-blocks' ), $n ) ),
			$n
		);
	}
	$last = $n;
}

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part is escaped above.
printf( '<div %s>%s</div>', get_block_wrapper_attributes( array( 'class' => 'flbl-query__numbers' ) ), $numbers_html );

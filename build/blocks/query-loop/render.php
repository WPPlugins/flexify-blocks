<?php
/**
 * Advanced Query Loop – front-end render.
 *
 * Runs the ONE query, puts its state on the stack so the child blocks (template, pagination, no-results) can
 * read it, renders those children and prints the wrapper. Registered with `skip_inner_blocks`
 * (see app/Blocks/QueryLoop/Module.php), so the children are rendered here, by hand, while the state is on the stack.
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Block content (unused – the inner blocks are rendered below).
 * @var WP_Block $block      Block instance.
 *
 * @package FlexifyBlocks\Blocks\QueryLoop
 */

use FlexifyBlocks\Blocks\QueryLoop\Query\BlockTree;
use FlexifyBlocks\Blocks\QueryLoop\Query\Fragment;
use FlexifyBlocks\Blocks\QueryLoop\Query\QueryBuilder;
use FlexifyBlocks\Blocks\QueryLoop\Query\QueryRunner;
use FlexifyBlocks\Blocks\QueryLoop\Query\QueryState;
use FlexifyBlocks\Blocks\QueryLoop\Support\InnerBlockRenderer;

defined( 'ABSPATH' ) || exit;

// Included in WP_Block render scope; these are template locals, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// This template uses WordPress's core pre_render_block hook.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

// 1. Attributes ------------------------------------------------------------------------------------

$tag     = $attributes['tagName'] ?? 'div';
$tag     = in_array( $tag, array( 'div', 'section', 'aside' ), true ) ? $tag : 'div';

$loop = array(
	'queryId' => (int) ( $attributes['queryId'] ?? 0 ),
	'query'   => QueryBuilder::normalize( $attributes['query'] ?? array() ),
);

// 2. Query – one WP_Query for the whole loop ---------------------------------------------------------

// The Pagination block can sit at any depth (inside a Group, Columns…): only then are the pages counted.
$state = QueryRunner::run( $loop, $block, BlockTree::may_paginate( $block ) );

// 3. Children – rendered while the state is on the stack (nested loops push their own state) ---------
// Same filters WP_Block::render() runs, so visibility / bindings / other plugins keep working.

$children_html = '';

QueryState::push( $state );
try {
	foreach ( $block->inner_blocks as $inner ) {
		$pre = apply_filters( 'pre_render_block', null, $inner->parsed_block, $block );
		if ( null !== $pre ) {
			$children_html .= $pre;
			continue;
		}
		$children_html .= InnerBlockRenderer::render( $inner, $block );
	}
} finally {
	QueryState::pop();
}

// 4. Output ----------------------------------------------------------------------------------------

$wrapper_classes = array( 'flbl-query' );
if ( $state->found < 1 ) {
	$wrapper_classes[] = 'is-empty';
}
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
	'class'                  => implode( ' ', array_unique( $wrapper_classes ) ),
	'data-flbl-loop'         => '',
	'data-flbl-id'           => (string) $loop['queryId'],
	/* translators: 1: current page, 2: total pages (announced to screen readers after AJAX navigation). */
	'data-flbl-label-loaded' => __( 'Page %1$s of %2$s loaded', 'flexify-blocks' ),
);
if ( ! empty( $attributes['cssId'] ) && is_string( $attributes['cssId'] ) ) {
	$wrapper['id'] = sanitize_html_class( $attributes['cssId'] );
}

$wrapper_attributes = get_block_wrapper_attributes( $wrapper );

$html = sprintf(
	'<%1$s %2$s>%3$s<div class="flbl-query__status screen-reader-text" role="status" aria-live="polite"></div></%1$s>',
	$tag,
	$wrapper_attributes,
	$children_html
);

// Pagination requests (view.js) only need this loop, not the page around it: send just the loop and stop.
if ( Fragment::is_requested( $loop['queryId'] ) ) {
	Fragment::send( $html );
}

echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the wrapper attributes are escaped; the children are rendered blocks.

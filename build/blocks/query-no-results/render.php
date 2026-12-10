<?php
/**
 * Query No Results – its inner blocks, printed only when the loop's query is empty.
 *
 * Registered with `skip_inner_blocks` (see app/Blocks/QueryLoop/Module.php): the inner blocks are only rendered
 * here, when they are really needed.
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Block content (unused).
 * @var WP_Block $block      Block instance.
 *
 * @package FlexifyBlocks\Blocks\QueryLoop
 */

use FlexifyBlocks\Blocks\QueryLoop\Query\QueryState;
use FlexifyBlocks\Blocks\QueryLoop\Support\InnerBlockRenderer;

defined( 'ABSPATH' ) || exit;

// Included in WP_Block render scope; these are template locals, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// This template uses WordPress's core pre_render_block hook.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

$state = QueryState::current();
if ( ! $state || $state->query->post_count > 0 ) {
	return;
}

// Render the inner blocks, running the same filters WP_Block::render() would.
$inner_html = '';
foreach ( $block->inner_blocks as $inner ) {
	$pre = apply_filters( 'pre_render_block', null, $inner->parsed_block, $block );
	if ( null !== $pre ) {
		$inner_html .= $pre;
		continue;
	}
	$inner_html .= InnerBlockRenderer::render( $inner, $block );
}

if ( '' === trim( $inner_html ) ) {
	return;
}

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered block markup.
printf( '<div %s>%s</div>', get_block_wrapper_attributes( array( 'class' => 'flbl-query__no-results' ) ), $inner_html );

<?php

use FlexifyBlocks\Blocks\Forms\FormStyler;

defined( 'ABSPATH' ) || exit;

echo FormStyler::render( 'fluent-form', $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core wrapper and provider shortcode.

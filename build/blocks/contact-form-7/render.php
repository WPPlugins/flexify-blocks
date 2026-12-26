<?php

use FlexifyBlocks\Blocks\Forms\FormStyler;

defined( 'ABSPATH' ) || exit;

echo FormStyler::render( 'contact-form-7', $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core wrapper and provider shortcode.

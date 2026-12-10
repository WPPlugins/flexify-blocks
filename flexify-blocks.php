<?php
/**
 * Plugin Name: Flexify Blocks
 * Plugin URI:  
 * Description: Lightweight, SEO-friendly blocks, patterns, and templates for Gutenberg, bringing a faster, more powerful page-building experience to the WordPress block editor.
 * Author:      WpFlexify
 * Author URI:  https://wpflexify.com/
 * Version:     1.2.4
 * Requires at least: 6.3
 * Requires PHP: 7.4
 * Text Domain: flexify-blocks
 * License:     GPLv3
 */

defined( 'ABSPATH' ) || exit;

// Load Composer autoloader.
require_once __DIR__ . '/vendor/autoload.php';

register_activation_hook( __FILE__, [ FlexifyBlocks\Admin\Admin::class, 'redirect_on_activation' ] );

/**
 * Initialize plugin
 */
function flexify_blocks(){
	add_action( 'plugins_loaded', [ FlexifyBlocks\App::class, 'init' ] );
}

flexify_blocks();

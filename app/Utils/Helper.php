<?php

namespace FlexifyBlocks\Utils;

use FlexifyBlocks\Config\BlockList;
use FlexifyBlocks\Admin\BlockSettings;


defined( 'ABSPATH' ) || exit;

class Helper {    

    public static function get_completed_blocks() {
        // 1. Get the master list of all blocks (slug => data)
        $catalog = BlockList::instance();
        $allBlocks = $catalog->all();

        // 2. Get the saved active blocks (array of slugs that are enabled)
        $activeBlocks = BlockSettings::get_active_blocks();

        // 3. Build the final array in the required shape
        $output = [];

        foreach ($allBlocks + $catalog->previews() as $slug => $blockData) {
            $available = isset( $allBlocks[$slug] );

            // Default fields that are always present
            $item = [
                'slug' => $slug,
                'title' => $blockData['title'] ?? ucwords(str_replace('-', ' ', $slug)),
                'package' => $blockData['package'] ?? 'free',
                'category' => $blockData['category'] ?? 'content',
                'badge' => $blockData['badge'] ?? 'free',
                'available' => $available,
                'status' => $available && ( $activeBlocks[$slug] ?? $blockData['enabled'] ?? false ) ? '1' : '0',
                'icon' => $blockData['icon'] ?? FLBL_URL . "assets/icons/{$slug}.svg",
                'doc' => $blockData['doc'] ?? '#',
                'demo' => $blockData['demo'] ?? '#',
                'complete' => $blockData['complete'] ?? 'true',
                'child' => $blockData['child'] ?? 'false',
            ];

            // Optional: you can add extra safety checks here if some keys are missing
            $output[] = $item;
        }

        return $output;
    }

    public static function get_blocks_info() {
        return BlockSettings::get_active_blocks();
    }

    public static function system_status() {
        return [
            [
                'label' => __('PHP Version', 'flexify-blocks'),
                'value' => phpversion(),
                'status' => version_compare(phpversion(), '7.4', '>=') ? 'good' : 'error',
            ],
            [
                'label' => __('WordPress Version', 'flexify-blocks'),
                'value' => get_bloginfo('version'),
                'status' => version_compare(get_bloginfo('version'), '6.3', '>=') ? 'good' : 'warning',
            ],
            [
                'label' => __('Memory Limit', 'flexify-blocks'),
                'value' => ini_get('memory_limit'),
                'status' => (intval(ini_get('memory_limit')) >= 256) ? 'good' : 'warning',
            ],
            [
                'label' => __('Max Execution Time', 'flexify-blocks'),
                'value' => ini_get('max_execution_time') . 's',
                'status' => (ini_get('max_execution_time') >= 30) ? 'good' : 'warning',
            ],
            [
                'label' => __('Upload max filesize', 'flexify-blocks'),
                'value' => ini_get('upload_max_filesize'),
                'status' => (intval(ini_get('upload_max_filesize')) >= 256) ? 'good' : 'warning',
            ],
            [
                'label' => __('Post max size', 'flexify-blocks'),
                'value' => ini_get('post_max_size'),
                'status' => (intval(ini_get('post_max_size')) >= 256) ? 'good' : 'warning',
            ],
            [
                'label' => __('Max input vars', 'flexify-blocks'),
                'value' => ini_get('max_input_vars'),
                'status' => (intval(ini_get('max_input_vars')) >= 1000) ? 'good' : 'warning',
            ],
            [
                'label' => __('Server SSL', 'flexify-blocks'),
                'value' => is_ssl() ? __('Yes', 'flexify-blocks') : __('No', 'flexify-blocks'),
                'status' => is_ssl() ? 'good' : 'error',
            ],
            [
                'label' => __('WP Debug', 'flexify-blocks'),
                'value' => (defined('WP_DEBUG') && WP_DEBUG ? __('Enabled', 'flexify-blocks') : __('Disabled', 'flexify-blocks')),
                'status' => (defined('WP_DEBUG') && WP_DEBUG) ? 'warning' : 'good',
            ],
        ];
    }

    public static function recursive_sanitize_array( $data ) {
        foreach ( $data as $key => $value ) {

            if ( is_array( $value ) ) {
                $data[ sanitize_key( $key ) ] = self::recursive_sanitize_array( $value );
            } else {
                $data[ sanitize_key( $key ) ] = rest_sanitize_boolean( $value );
            }

            if ( sanitize_key( $key ) !== $key ) {
                unset( $data[ $key ] );
            }
        }

        return $data;
    }

    public static function is_plugin_exists($basename){
        if (!function_exists('get_plugins')) {
            include_once ABSPATH . '/wp-admin/includes/plugin.php';
        }

        $installed_plugins = get_plugins();

        return isset($installed_plugins[$basename]);
    }

    public static function get_plugin_status( $plugin_file ) {

        include_once ABSPATH . 'wp-admin/includes/plugin.php';

        if ( ! file_exists( WP_PLUGIN_DIR . '/' . $plugin_file ) ) {
            return 'not_installed';
        }

        if ( is_plugin_active( $plugin_file ) ) {
            return 'active';
        }

        return 'inactive';
    }

}

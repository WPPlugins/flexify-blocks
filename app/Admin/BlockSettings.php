<?php

namespace FlexifyBlocks\Admin;

if ( ! defined( 'ABSPATH' ) ) { exit; }


class BlockSettings {
    
    /**
     * Cached active blocks
     * @var array|null
     */
    private static $active_blocks = null;
    
    /**
     * Flag to distinguish null (not fetched) from empty array
     * @var bool
     */
    private static $cache_initialized = false;
    
    /**
     * Get active blocks with request-level caching
     * 
     * @return array Active blocks configuration
     */
    public static function get_active_blocks() {
        // Return cached data if already fetched
        if ( self::$cache_initialized ) {
            return self::$active_blocks;
        }
        
        // Fetch from database (WordPress handles its own caching)
        $blocks = get_option( 'flbl_active_blocks', [] );
        
        // Ensure it's an array
        if ( ! is_array( $blocks ) ) {
            $blocks = [];
        }
        
        // Cache for this request
        self::$active_blocks = $blocks;
        self::$cache_initialized = true;
        
        return $blocks;
    }
    
    /**
     * Update active blocks and clear cache
     * 
     * @param array $blocks New block configuration
     * @return bool True on success, false on failure
     */
    public static function update_active_blocks( $blocks ) {
        if ( ! is_array( $blocks ) ) {
            return false;
        }
        
        $result = update_option( 'flbl_active_blocks', $blocks );
        
        // Clear cache after update
        self::clear_cache();
        
        return $result;
    }
    
    /**
     * Check if a specific block is active
     * 
     * @param string $block_key Block identifier
     * @return bool True if block is active
     */
    public static function is_block_active( $block_key ) {
        $active_blocks = self::get_active_blocks();
        
        return isset( $active_blocks[ $block_key ] ) && 
               $active_blocks[ $block_key ] === true;
    }
    
    /**
     * Get count of active blocks
     * 
     * @return int Number of active blocks
     */
    public static function get_active_count() {
        $active_blocks = self::get_active_blocks();
        
        return count( array_filter( $active_blocks, function( $value ) {
            return $value === true;
        }));
    }
    
    /**
     * Clear the local cache
     * Call this after updating block settings
     * 
     * @return void
     */
    public static function clear_cache() {
        self::$active_blocks = null;
        self::$cache_initialized = false;
    }
    
    /**
     * Reset all block settings to default
     * 
     * @return bool True on success
     */
    public static function reset_to_defaults() {
        $result = delete_option( 'flbl_active_blocks' );
        self::clear_cache();
        return $result;
    }
}

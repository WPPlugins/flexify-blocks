<?php

namespace FlexifyBlocks\Config;


use FlexifyBlocks\Traits\Singleton;

defined( 'ABSPATH' ) || exit;

class BlockList {

    use Singleton;

    /**
     * All registered blocks.
     *
     * @var array
     */
    private array $blocks = [];

    public function __construct() {
        $this->register();
    }

    /**
     * Register all block definitions.
     */
    private function register(): void {

        $this->blocks = [

            'container' => [
                'title'    => 'Container',
                'category' => 'layout',
                'package'  => 'free',
                'icon'     => FLBL_URL . 'assets/icons/container.svg',
                'badge'    => 'free',
                'enabled'  => true,
                'complete' => true,
                'child'    => false,
                'docs'     => '',
                'demo'     => '',
            ],

            'text' => [
                'title'    => 'Text',
                'category' => 'content',
                'package'  => 'free',
                'icon'     => FLBL_URL . 'assets/icons/text.svg',
                'badge'    => 'free',
                'enabled'  => true,
                'complete' => true,
                'child'    => false,
                'docs'     => '',
                'demo'     => '',
            ],
            'heading' => [
                'title'    => 'Heading',
                'category' => 'content',
                'package'  => 'free',
                'icon'     => FLBL_URL . 'assets/icons/heading.svg',
                'badge'    => 'free',
                'enabled'  => true,
                'complete' => true,
                'child'    => false,
                'docs'     => '',
                'demo'     => '',
            ],

            'icons' => [
                'title'    => 'Icons',
                'category' => 'content',
                'package'  => 'free',
                'icon'     => FLBL_URL . 'assets/icons/icons.svg',
                'badge'    => 'free',
                'enabled'  => true,
                'complete' => true,
                'child'    => false,
                'docs'     => '',
                'demo'     => '',
            ],

            'icon' => [
                'title'    => 'Icon',
                'category' => 'content',
                'package'  => 'free',
                'icon'     => FLBL_URL . 'assets/icons/icons.svg',
                'badge'    => 'free',
                'enabled'  => true,
                'complete' => true,
                'child'    => true,
                'docs'     => '',
                'demo'     => '',
            ],
            
            'image' => [
                'title'    => 'Image',
                'category' => 'content',
                'package'  => 'free',
                'icon'     => FLBL_URL . 'assets/icons/image.svg',
                'badge'    => 'free',
                'enabled'  => true,
                'complete' => true,
                'child'    => false,
                'docs'     => '',
                'demo'     => '',
            ],
            'button' => [
                'title'    => 'Button',
                'category' => 'content',
                'package'  => 'free',
                'icon'     => FLBL_URL . 'assets/icons/button.svg',
                'badge'    => 'free',
                'enabled'  => true,
                'complete' => true,
                'child'    => false,
                'docs'     => '',
                'demo'     => '',
            ],

            'query-loop' => [
				'title'    => 'Advanced Query Loop',
                'category' => 'content',
                'package'  => 'free',
                'icon'     => FLBL_URL . 'assets/icons/query-loop.svg',
                'badge'    => 'free',
                'enabled'  => true,
				'complete' => true,
                'child'    => false,
                'docs'     => '',
                'demo'     => '',
            ],

            'navigation' => [
                'title'    => 'Navigation',
                'category' => 'navigation',
                'package'  => 'free',
                'icon'     => FLBL_URL . 'assets/icons/navigation.svg',
                'badge'    => 'free',
                'enabled'  => true,
                'complete' => true,
                'child'    => false,
                'docs'     => '',
                'demo'     => '',
            ],

            'offcanvas' => [
                'title'    => 'Offcanvas',
                'category' => 'navigation',
                'package'  => 'free',
                'icon'     => FLBL_URL . 'assets/icons/offcanvas.svg',
                'badge'    => 'free',
                'enabled'  => true,
                'complete' => true,
                'child'    => false,
                'docs'     => '',
                'demo'     => '',
            ],

        ];

        $this->blocks = apply_filters(
            'flexify_blocks/block_registry',
            $this->blocks
        );
    }

    /**
     * Return all blocks.
     */
    public function all(): array {
        return $this->blocks;
    }

    /**
     * Return one block.
     */
    public function get( string $slug ): ?array {
        return $this->blocks[ $slug ] ?? null;
    }

    /**
     * Check if block exists.
     */
    public function has( string $slug ): bool {
        return isset( $this->blocks[ $slug ] );
    }

    /**
     * Return only enabled blocks.
     */
    public function enabled(): array {

        return array_filter(
            $this->blocks,
            static fn( $block ) => ! empty( $block['enabled'] )
        );
    }

}

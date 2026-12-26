<?php

namespace FlexifyBlocks\Config;

use FlexifyBlocks\Blocks\QueryLoop\Module as QueryLoopModule;
use FlexifyBlocks\Blocks\Slider\Module as SliderModule;
use FlexifyBlocks\Blocks\Marquee\Module as MarqueeModule;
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
                'module'   => QueryLoopModule::class,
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
            'slider' => [
                'title'    => 'Advanced Slider',
                'category' => 'content',
                'package'  => 'free',
                'icon'     => FLBL_URL . 'assets/icons/slider.svg',
                'badge'    => 'free',
                'enabled'  => true,
                'complete' => true,
                'module'   => SliderModule::class,
                'child'    => false,
                'docs'     => '',
                'demo'     => '',
            ],
            'carousel' => [
                'title'    => 'Advanced Carousel',
                'category' => 'content',
                'package'  => 'free',
                'icon'     => FLBL_URL . 'assets/icons/carousel.svg',
                'badge'    => 'free',
                'enabled'  => true,
                'complete' => true,
                'module'   => SliderModule::class,
                'child'    => false,
                'docs'     => '',
                'demo'     => '',
            ],
            'marquee-simple' => [
                'title'    => 'Marquee',
                'category' => 'content',
                'package'  => 'free',
                'icon'     => FLBL_URL . 'assets/icons/marquee.svg',
                'badge'    => 'free',
                'enabled'  => true,
                'complete' => true,
                'module'   => MarqueeModule::class,
                'child'    => false,
                'docs'     => '',
                'demo'     => '',
            ],
            'contact-form-7' => [
                'title'    => 'Contact Form 7 Styler',
                'category' => 'form',
                'package'  => 'free',
                'icon'     => FLBL_URL . 'assets/icons/contact-form-7.svg',
                'badge'    => 'free',
                'enabled'  => true,
                'complete' => true,
                'child'    => false,
                'docs'     => '',
                'demo'     => '',
            ],
            'fluent-form' => [
                'title'    => 'Fluent Forms Styler',
                'category' => 'form',
                'package'  => 'free',
                'icon'     => FLBL_URL . 'assets/icons/fluent-form.svg',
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
     * Dashboard previews for blocks supplied by an optional add-on.
     */
    public function previews(): array {
        return [
            'advanced-grid' => [
                'title'    => __( 'Advanced Grid', 'flexify-blocks' ),
                'category' => 'layout',
                'package'  => 'pro',
                'badge'    => 'pro',
                'icon'     => FLBL_URL . 'assets/icons/advanced-grid.svg',
                'complete' => true,
            ],
            'mega-menu' => [
                'title'    => __( 'Mega Menu', 'flexify-blocks' ),
                'category' => 'navigation',
                'package'  => 'pro',
                'badge'    => 'pro',
                'icon'     => FLBL_URL . 'assets/icons/mega-menu.svg',
                'complete' => true,
            ],
            'marquee' => [
                'title'    => __( 'Advanced Marquee', 'flexify-blocks' ),
                'category' => 'content',
                'package'  => 'pro',
                'badge'    => 'pro',
                'icon'     => FLBL_URL . 'assets/icons/advanced-marquee.svg',
                'complete' => true,
            ],
            'hotspot' => [
                'title'    => __( 'Image Hotspot', 'flexify-blocks' ),
                'category' => 'content',
                'package'  => 'pro',
                'badge'    => 'pro',
                'icon'     => FLBL_URL . 'assets/icons/hotspot.svg',
                'complete' => true,
            ],
        ];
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

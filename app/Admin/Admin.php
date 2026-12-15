<?php


namespace FlexifyBlocks\Admin;

use FlexifyBlocks\Utils\Helper;
use FlexifyBlocks\Config\BlockList;
use FlexifyBlocks\Admin\BlockSettings;
use FlexifyBlocks\Core\LocalFonts;
use FlexifyBlocks\Core\BlockCssAccess;
use FlexifyBlocks\Traits\Singleton;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Admin {

    use Singleton;

	private const PAGE_SLUG = 'flexify-blocks';
    
    /**
     * Page slug
     *
     * @var string
     */
    private $page_slug = self::PAGE_SLUG;

	/** Send the person who activated Flexify to its dashboard after core succeeds. */
	public static function redirect_on_activation( $network_wide ): void {
		if (
			$network_wide || is_network_admin() || wp_doing_ajax()
			|| 'plugins.php' !== ( $GLOBALS['pagenow'] ?? '' )
			|| 'activate' !== ( $_GET['action'] ?? '' )
			|| ! current_user_can( 'manage_options' )
		) {
			return;
		}

		// Core sends its success redirect after updating the active plugins list.
		// Leave activation errors and any other redirects to core.
		add_filter( 'wp_redirect', static function ( $location ) {
			if ( wp_parse_url( admin_url( 'plugins.php' ), PHP_URL_PATH ) !== wp_parse_url( $location, PHP_URL_PATH ) ) {
				return $location;
			}

			parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $query );
			if ( 'true' === ( $query['activate'] ?? '' ) && ! isset( $query['error'] ) ) {
				return admin_url( 'admin.php?page=' . self::PAGE_SLUG );
			}
			return $location;
		} );
	}
    
    /**
     * Constructor
     */
    public function __construct() {
        // Only load in admin
        if ( ! is_admin() ) {
            return;
        }
        $this->initial_activated_blocks();
        add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'plugin_action_links', [$this, 'menu_action_links'], 10, 2);

        add_action( 'rest_api_init', [ $this, 'register_settings' ] );
        add_action( 'wp_ajax_flbl_save_blocks', [ $this, 'flbl_save_blocks' ] );
        add_action( 'wp_ajax_flbl_save_breakpoints_manager', [ $this, 'save_breakpoints_manager_setting' ] );
        add_action( 'wp_ajax_flbl_save_local_fonts', [ LocalFonts::class, 'save' ] );
        add_action( 'wp_ajax_flbl_save_custom_css_access', [ BlockCssAccess::class, 'save_access' ] );
        add_action( 'wp_ajax_flbl_save_container_default', [ \FlexifyBlocks\Core\ContainerDefaults::class, 'save' ] );
        add_action( 'wp_ajax_flbl_get_plugin_changelog', [ $this, 'get_plugin_changelog' ] );
        add_filter( 'wp_redirect', function ( $location ) {
            if (
                isset( $_GET['from_flbl'], $_GET['flbl_nonce'] ) &&
                wp_verify_nonce(
                    sanitize_text_field( wp_unslash( $_GET['flbl_nonce'] ) ),
                    'flbl_redirect'
                ) &&
                current_user_can( 'activate_plugins' )
            ) {
                return admin_url( 'admin.php?page=flexify-blocks' );
            }

            return $location;
        } );

    }
    
    /**
     * Add admin menu page
     */
    public function add_admin_menu() {
        $hook = add_menu_page(
            __( 'Flexify Blocks', 'flexify-blocks' ),
            __( 'Flexify Blocks', 'flexify-blocks' ),
            'manage_options',
            $this->page_slug,
            [ $this, 'render_admin_page' ],
            FLBL_URL . 'assets/images/bg-white-logo.svg',
            30
        );

        $tabs = [
            'dashboard' => __( 'Dashboard', 'flexify-blocks' ),
            'blocks'    => __( 'Blocks', 'flexify-blocks' ),
            'settings'  => __( 'Settings', 'flexify-blocks' ),
        ];
        $submenu_slugs = [];

        foreach ( $tabs as $tab => $label ) {
            $submenu_slugs[ $tab ] = 'dashboard' === $tab
                ? $this->page_slug
                : add_query_arg( [ 'page' => $this->page_slug, 'tab' => $tab ], 'admin.php' );

            // The top-level page renders the React app for every tab.
            add_submenu_page( $this->page_slug, $label, $label, 'manage_options', $submenu_slugs[ $tab ] );
        }

        $local_patterns = __( 'Local Patterns', 'flexify-blocks' );
        add_submenu_page(
            $this->page_slug,
            $local_patterns,
            $local_patterns,
            'manage_options',
            'edit.php?post_type=wp_block'
        );

        add_filter( 'submenu_file', function ( $submenu_file, $parent_file ) use ( $submenu_slugs ) {
            if ( $this->page_slug !== $parent_file ) {
                return $submenu_file;
            }

            $tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] )
                ? sanitize_text_field( wp_unslash( $_GET['tab'] ) )
                : 'dashboard';

            return $submenu_slugs[ $tab ] ?? $submenu_file;
        }, 10, 2 );

        add_action( "load-$hook", [ $this, 'flbl_admin_hooks' ] );
    }

    function flbl_admin_hooks() {
        add_filter( 'update_footer', [ $this, 'flexify_blocks_footer_version' ], 11 );
        add_filter( 'admin_footer_text', [ $this, 'flexify_blocks_admin_footer' ] );

        // Remove admin notices on Flexify Blocks page.
        remove_all_actions( 'admin_notices' );
        remove_all_actions( 'all_admin_notices' );
    }

    function flexify_blocks_admin_footer( $footer_text ) {
        return ''; // Return empty string to hide version
    }

    function flexify_blocks_footer_version( $footer_text ) {
        return ''; // Return empty string to hide version
    }

    
    /**
     * Render admin page (React mount point)
     */
    public function render_admin_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        
        ?>
        <div class="flexify-blocks-admin" id="flexify-blocks-admin">
            <div
                class="flbl-admin-skeleton flexify-blocks-admin-tab-panel"
                role="status"
                aria-label="<?php esc_attr_e( 'Loading Flexify Blocks', 'flexify-blocks' ); ?>"
            >
                <span class="screen-reader-text">
                    <?php esc_html_e( 'Loading Flexify Blocks admin area…', 'flexify-blocks' ); ?>
                </span>

                <div class="flexify-blocks-admin-tab-panel-header" aria-hidden="true">
                    <div class="flexify-blocks-admin-tab-panel-header-left">
                        <div class="flexify-blocks-admin-tab-panel-logo">
                            <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__logo"></span>
                            <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__brand-name"></span>
                        </div>
                        <div class="flexify-blocks-admin-tab-list">
                            <button type="button" class="flexify-blocks-admin-tab-btn flexify-blocks-admin-active-tab" disabled>
                                <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__tab-icon"></span>
                                <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__tab-label flbl-admin-skeleton__tab-label--dashboard"></span>
                            </button>
                            <button type="button" class="flexify-blocks-admin-tab-btn" disabled>
                                <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__tab-icon"></span>
                                <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__tab-label flbl-admin-skeleton__tab-label--blocks"></span>
                            </button>
                        </div>
                    </div>
                    <div class="flexify-blocks-admin-tab-panel-header-right">
                        <div class="flexify-blocks-admin-version">
                            <div><span class="flbl-admin-skeleton__shape flbl-admin-skeleton__version-label"></span></div>
                            <span class="flexify-blocks-version flbl-admin-skeleton__shape flbl-admin-skeleton__version-number"></span>
                        </div>
                        <div class="flexify-blocks-admin-upgrade-to-pro">
                            <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__upgrade"></span>
                        </div>
                        <div class="flexify-blocks-admin-changelog">
                            <div class="flbl-admin-skeleton__shape flbl-admin-skeleton__notification-icon"></div>
                            <span></span>
                        </div>
                    </div>
                </div>

                <div class="flexify-blocks-admin-tab-content" aria-hidden="true">
                    <div class="flexify-blocks-admin-tab-content-dashboard">
                        <div class="flexify">
                            <div class="flexify-wrap">
                                <div class="flexify-grid">
                                    <main class="flexify-col">
                                        <section class="flexify-welcome">
                                            <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__welcome-title"></span>
                                            <span class="flexify-intro flbl-admin-skeleton__shape flbl-admin-skeleton__welcome-copy"></span>
                                            <div class="flexify-actions">
                                                <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__button flbl-admin-skeleton__button--primary"></span>
                                                <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__button flbl-admin-skeleton__button--secondary"></span>
                                            </div>
                                        </section>

                                        <section class="flexify-card">
                                            <div class="flexify-card-header">
                                                <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__getting-started-title"></span>
                                                <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__quick-steps"></span>
                                            </div>
                                            <div class="flexify-steps">
                                                <div class="flexify-step">
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__step-number"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__step-title"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__step-copy"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__step-copy flbl-admin-skeleton__step-copy--short"></span>
                                                </div>
                                                <div class="flexify-step">
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__step-number"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__step-title"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__step-copy"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__step-copy flbl-admin-skeleton__step-copy--short"></span>
                                                </div>
                                                <div class="flexify-step">
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__step-number"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__step-title"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__step-copy"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__step-copy flbl-admin-skeleton__step-copy--short"></span>
                                                </div>
                                            </div>
                                        </section>

                                        <section class="flexify-resources">
                                            <div class="flexify-section-heading">
                                                <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__resources-title"></span>
                                                <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__resources-copy"></span>
                                            </div>
                                            <div class="flexify-resource-grid">
                                                <div class="flexify-card flexify-resource-card">
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__resource-icon"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__resource-title"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__resource-copy"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__resource-copy flbl-admin-skeleton__resource-copy--short"></span>
                                                    <div class="flexify-resource-arrow"><span class="flbl-admin-skeleton__shape"></span></div>
                                                </div>
                                                <div class="flexify-card flexify-resource-card">
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__resource-icon"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__resource-title"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__resource-copy"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__resource-copy flbl-admin-skeleton__resource-copy--short"></span>
                                                    <div class="flexify-resource-arrow"><span class="flbl-admin-skeleton__shape"></span></div>
                                                </div>
                                                <div class="flexify-card flexify-resource-card">
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__resource-icon"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__resource-title"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__resource-copy"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__resource-copy flbl-admin-skeleton__resource-copy--short"></span>
                                                    <div class="flexify-resource-arrow"><span class="flbl-admin-skeleton__shape"></span></div>
                                                </div>
                                                <div class="flexify-card flexify-resource-card">
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__resource-icon"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__resource-title"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__resource-copy"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__resource-copy flbl-admin-skeleton__resource-copy--short"></span>
                                                    <div class="flexify-resource-arrow"><span class="flbl-admin-skeleton__shape"></span></div>
                                                </div>
                                            </div>
                                        </section>
                                    </main>

                                    <aside class="flexify-col flexify-sidebar">
                                        <section class="flexify-card flexify-blocks-card">
                                            <div class="flexify-card-header">
                                                <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__sidebar-title"></span>
                                                <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__manage-link"></span>
                                            </div>
                                            <div class="flexify-blocks-body">
                                                <div class="flexify-blocks-total">
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__blocks-number"></span>
                                                    <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__blocks-caption"></span>
                                                </div>
                                                <div class="flexify-progress-track"></div>
                                                <div class="flexify-block-stats">
                                                    <div class="flexify-mini-stat">
                                                        <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__stat-number"></span>
                                                        <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__stat-label"></span>
                                                    </div>
                                                    <div class="flexify-mini-stat">
                                                        <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__stat-number"></span>
                                                        <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__stat-label"></span>
                                                    </div>
                                                </div>
                                            </div>
                                        </section>

                                        <section class="flexify-card flexify-system-card">
                                            <div class="flexify-card-header">
                                                <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__sidebar-title"></span>
                                                <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__notice"></span>
                                            </div>
                                            <div class="flexify-status-list">
                                                <div class="flexify-status-row"><span class="flbl-admin-skeleton__shape flbl-admin-skeleton__status-label"></span><span class="flexify-pill flbl-admin-skeleton__shape flbl-admin-skeleton__status-pill"></span></div>
                                                <div class="flexify-status-row"><span class="flbl-admin-skeleton__shape flbl-admin-skeleton__status-label"></span><span class="flexify-pill flbl-admin-skeleton__shape flbl-admin-skeleton__status-pill"></span></div>
                                                <div class="flexify-status-row"><span class="flbl-admin-skeleton__shape flbl-admin-skeleton__status-label"></span><span class="flexify-pill flbl-admin-skeleton__shape flbl-admin-skeleton__status-pill"></span></div>
                                                <div class="flexify-status-row"><span class="flbl-admin-skeleton__shape flbl-admin-skeleton__status-label"></span><span class="flexify-pill flbl-admin-skeleton__shape flbl-admin-skeleton__status-pill"></span></div>
                                            </div>
                                        </section>
                                    </aside>
                                </div>
                            </div>
                            <footer class="flexify-footer">
                                <span class="flbl-admin-skeleton__shape flbl-admin-skeleton__footer-text"></span>
                            </footer>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Enqueue admin assets
     *
     * @param string $hook_suffix The current admin page.
     */
    public function enqueue_assets( $hook_suffix ) {
        ?>
        <style>
            #adminmenu .toplevel_page_flexify-blocks img {
                padding: 7px !important;
                opacity: 1 !important;
                font-size: 20px;
                height: 20px;
                width: 20px;
            }
        </style>
        <?php
        
        // Only load on our admin page
        if ( 'toplevel_page_' . $this->page_slug !== $hook_suffix ) {
            return;
        }

        
		$blocks = BlockList::instance()->all();
		$wp_version = get_bloginfo( 'version' );
		$localizeArray = array(
			'blocks' => $blocks,
            'completedBlocks' => Helper::get_completed_blocks(),
			'blocksInfo' => Helper::get_blocks_info(),
			'nonce' => wp_create_nonce('flbl_settings_nonce'),
			'changelogNonce' => wp_create_nonce('flbl_get_plugin_changelog'),
			'adminUrl' => admin_url(),
			'ajaxUrl' => admin_url('admin-ajax.php'),
			'restUrl' => get_rest_url(),
			'pluginUrl' => FLBL_URL,
			'version' => FLBL_VERSION,
			'pro_url' => FLBL_PRO_URL,
			'isProActive' => FLBL_PRO_ACTIVE ? true : false,
			'logo' => FLBL_URL . 'assets/images/logo.svg',
			'system_status' => Helper::system_status(),
			'breakpointsManagerEnabled' => \FlexifyBlocks\Breakpoints\Module::is_enabled(),
			'localFontsSupported' => LocalFonts::supported(),
			'localFontsEnabled' => LocalFonts::enabled(),
			'customCssAccess' => BlockCssAccess::access(),
			'fontLibrary' => LocalFonts::management_screen(),
			'localFontsMinimumVersion' => LocalFonts::MINIMUM_WP_VERSION,
			'classicThemeFontLibraryMinimumVersion' => ! wp_is_block_theme() && version_compare( $wp_version, LocalFonts::CLASSIC_THEME_LIBRARY_WP_VERSION, '<' )
				? LocalFonts::CLASSIC_THEME_LIBRARY_WP_VERSION : '',
			'wordpressVersion' => $wp_version,
			'wordpressUpdatesUrl' => current_user_can( 'update_core' ) ? network_admin_url( 'update-core.php' ) : '',
			'containerDefaults' => \FlexifyBlocks\Core\ContainerDefaults::values(),
			'layoutDevices' => \FlexifyBlocks\Breakpoints\BreakPointsManager::layout_devices(),
		);
        
        $asset_file = FLBL_DIR . 'build/admin.asset.php';
        
        if ( ! file_exists( $asset_file ) ) {
            return;
        }
        
        $asset = include $asset_file;
        
        // Enqueue JavaScript
        wp_enqueue_script(
            'flexify-blocks-admin',
            FLBL_URL . 'build/admin.js',
            $asset['dependencies'],
            $asset['version'],
            true
        );
        
        // Enqueue CSS
        if ( file_exists( FLBL_DIR . 'build/admin.css' ) ) {
            wp_register_style(
                'flexify-blocks-admin-fonts',
                FLBL_URL . 'assets/fonts/admin/fonts.css',
                array(),
                $asset['version']
            );
            wp_enqueue_style(
                'flexify-blocks-admin',
                FLBL_URL . 'build/admin.css',
                array( 'wp-components', 'flexify-blocks-admin-fonts' ),
                $asset['version']
            );
        }
        
        // Pass data to JavaScript
        wp_localize_script(
            'flexify-blocks-admin',
            'FlexifyBlocksAdmin',
            $localizeArray
        );
    }
    
    public function menu_action_links($links, $file){
        if ($file === FLBL_PLUGIN_BASENAME) {
            $settings_links = sprintf(
                '<a href="%1$s">Settings</a>',
                admin_url('admin.php?page=flexify-blocks')
            );
            array_unshift($links, $settings_links);
        }

        return $links;
    }
    
    /**
     * Register settings for REST API
     */
    public function register_settings() {
        $default = array(
            'enable_feature' => true,
            'api_key'        => '',
            'block_options' => array(),
        );
        
        $schema = array(
            'type'       => 'object',
            'properties' => array(
                'enable_feature' => array(
                    'type' => 'boolean',
                ),
                'api_key' => array(
                    'type' => 'string',
                ),
                'block_options' => array(
                    'type' => 'object',
                ),
            ),
        );
        
        register_setting(
            'options',
            'flexify_blocks_settings',
            array(
                'type'              => 'object',
                'default'           => $default,
                'show_in_rest'      => array(
                    'schema' => $schema,
                ),
                'sanitize_callback' => array( $this, 'sanitize_settings' ),
            )
        );
    }
    
    /**
     * Sanitize settings
     *
     * @param array $input Settings input.
     * @return array Sanitized settings.
     */
    public function sanitize_settings( $input ) {
        $sanitized = array();
        
        if ( isset( $input['enable_feature'] ) ) {
            $sanitized['enable_feature'] = (bool) $input['enable_feature'];
        }
        
        if ( isset( $input['api_key'] ) ) {
            $sanitized['api_key'] = sanitize_text_field( $input['api_key'] );
        }
        
        if ( isset( $input['block_options'] ) && is_array( $input['block_options'] ) ) {
            $sanitized['block_options'] = $input['block_options'];
        }
        
        return $sanitized;
    }

    public function initial_activated_blocks() {
        $blocks = BlockList::instance()->all();
        
        if ( empty( $blocks ) || ! is_array( $blocks ) ) {
            return; // No blocks to activate
        }
        
        $already_activated_blocks = BlockSettings::get_active_blocks();
        
        if ( ! empty( $already_activated_blocks ) ) {
            return; // Already configured, don't override
        }
        
        $initial_active_blocks = [];
        foreach ( $blocks as $key => $block ) {
            $initial_active_blocks[ $key ] = true;
        }
        
        // ✅ Use BlockSettings to update (auto-clears cache)
        BlockSettings::update_active_blocks( $initial_active_blocks );
    }
    

	// Save Block State On/Off
    public function flbl_save_blocks() {
		if (!check_ajax_referer('flbl_settings_nonce', 'security', false)) {
			wp_send_json_error(['message' => 'Invalid nonce'], 400);
			return;
		}

		if (!current_user_can('manage_options')) {
			wp_send_json_error(['message' => 'Insufficient permissions'], 403);
			return;
		}

		$blocks = [];

        if ( isset( $_POST['blocks'] ) ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $decoded = json_decode( wp_unslash( $_POST['blocks'] ), true );
            if ( is_array( $decoded ) ) {
                $blocks = Helper::recursive_sanitize_array( $decoded );
            }
        }

		$catalog = BlockList::instance()->all();
		$changes = array_filter( array_intersect_key( $blocks, $catalog ), 'is_bool' );
		$active_blocks = BlockSettings::get_active_blocks();
		$settings = array_replace( $active_blocks, $changes );
		$updated = $settings === $active_blocks || BlockSettings::update_active_blocks( $settings );

		if ($updated) {
			wp_send_json_success(['message' => 'Blocks updated successfully']);
		} else {
			wp_send_json_error(['message' => 'Failed to update Blocks']);
		}
	}

	/** Save the Editor Toolkit Breakpoints Manager module setting. */
	public function save_breakpoints_manager_setting() {
		if ( ! check_ajax_referer( 'flbl_settings_nonce', 'security', false ) ) {
			wp_send_json_error( array( 'message' => 'Invalid nonce' ), 400 );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Insufficient permissions' ), 403 );
		}

		$enabled = isset( $_POST['enabled'] ) && wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST['enabled'] ) ) );
		$option_name = \FlexifyBlocks\Breakpoints\Module::OPTION_NAME;
		// A missing option reads as false inside update_option(). Store Off explicitly on the first save.
		update_option( $option_name, $enabled ? '1' : '0', false );

		$stored = get_option( $option_name, null );
		if ( null === $stored || (bool) $stored !== $enabled ) {
			wp_send_json_error( array( 'message' => __( 'Could not save the Breakpoints Manager setting.', 'flexify-blocks' ) ), 500 );
		}

		wp_send_json_success( array( 'enabled' => (bool) $stored ) );
	}
    
	public function get_plugin_changelog()
	{
		if ( ! check_ajax_referer( 'flbl_get_plugin_changelog', 'security', false ) ) {
			wp_send_json_error( array( 'message' => 'Invalid nonce' ), 400 );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Insufficient permissions' ), 403 );
		}

		$plugin_slug = 'flexify-blocks';
		if ( isset( $_POST['plugin_slug'] ) ) {
			if ( ! is_string( $_POST['plugin_slug'] ) ) {
				wp_send_json_error( array( 'message' => 'Invalid plugin slug' ), 400 );
			}

			$plugin_slug = sanitize_key( wp_unslash( $_POST['plugin_slug'] ) );
		}

		if (empty($plugin_slug)) {
			wp_send_json_error(['message' => 'Plugin slug is required']);
		}

		$cache_key = 'flbl_changelog_' . $plugin_slug;
		$cached = get_transient($cache_key);

		if ($cached !== false) {
			wp_send_json_success([
				'changelog' => $this->sanitize_changelog( $cached ),
				'source' => 'cache',
				'version' => get_option('flbl_plugin_version', 'N/A'),
				'last_updated' => get_option('flbl_last_updated', 'N/A'),
			]);
		}

		$response = wp_remote_get("https://api.wordpress.org/plugins/info/1.0/{$plugin_slug}.json", [
			'timeout' => 15,
		]);

		if (is_wp_error($response)) {
			wp_send_json_error(['message' => 'Failed to fetch: ' . $response->get_error_message()]);
		}

		$body = wp_remote_retrieve_body($response);
		$data = json_decode($body, true);

		if ( empty( $data['sections']['changelog'] ) || ! is_string( $data['sections']['changelog'] ) ) {
			wp_send_json_error(['message' => 'Changelog not found.']);
		}

		$changelog = $this->sanitize_changelog( $this->format_changelog( $data['sections']['changelog'] ) );

		// Save extra info
		update_option('flbl_plugin_version', $data['version'] ?? 'N/A');
		update_option('flbl_last_updated', $data['last_updated'] ?? 'N/A');

		// Cache for 12 hours
		set_transient($cache_key, $changelog, 12 * HOUR_IN_SECONDS);

		wp_send_json_success([
			'changelog' => $changelog,
			'source' => 'api',
			'version' => $data['version'] ?? 'N/A',
			'last_updated' => $data['last_updated'] ?? 'N/A',
		]);
	}

	/** Allow only the markup displayed by the changelog dialog, including older cached entries. */
	private function sanitize_changelog( $html ) {
		$allowed = array(
			'div'    => array( 'class' => true ),
			'ul'     => array( 'class' => true ),
			'ol'     => array(),
			'li'     => array(),
			'p'      => array(),
			'br'     => array(),
			'h3'     => array(),
			'h4'     => array(),
			'strong' => array(),
			'em'     => array(),
			'code'   => array(),
			'pre'    => array(),
			'a'      => array( 'href' => true, 'title' => true ),
		);

		return is_string( $html ) ? wp_kses( $html, $allowed, array( 'http', 'https' ) ) : '';
	}

	private function format_changelog($changelog)
	{
		$changelog = preg_replace_callback(
			'/<h[3-4][^>]*>([^<]+)<\/h[3-4]>/i',
			function ($m) {
				return '<div class="changelog-version"><strong>' . trim( wp_strip_all_tags( $m[1] ) ) . '</strong></div>';
			},
			$changelog
		);

		$changelog = preg_replace('/<ul>/', '<ul class="changelog-list">', $changelog);
		$changelog = preg_replace('/<p[^>]*>\s*<\/p>|<br\s*\/?>/i', '', $changelog);

		return '<div class="plugin-changelog">' . trim($changelog) . '</div>';
	}
}

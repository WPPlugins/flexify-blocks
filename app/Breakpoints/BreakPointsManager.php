<?php
/**
 * Breakpoint settings, REST endpoints, and editor asset registration.
 *
 * @package FlexifyBlocks\Breakpoints
 */

namespace FlexifyBlocks\Breakpoints;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages the plugin's WordPress integration.
 *
 * The class name and file path intentionally follow the requested PSR-4 name:
 * FlexifyBlocks\Breakpoints\BreakPointsManager => includes/BreakPointsManager.php.
 */
final class BreakPointsManager {
	private const CORE_DEVICE_IDS = array( 'desktop', 'tablet-portrait', 'mobile-portrait' );

	/** Register WordPress hooks for this manager. */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
	}

	/** Return the default breakpoint definitions before adding their media queries. */
	private static function breakpoint_definitions() {
		return array(
			array( 'id' => 'desktop', 'maxWidth' => null, 'enabled' => true ),
			array( 'id' => 'laptop', 'maxWidth' => 1366, 'enabled' => true ),
			array( 'id' => 'tablet_landscape', 'maxWidth' => 1200, 'enabled' => true ),
			array( 'id' => 'tablet-portrait', 'maxWidth' => 1024, 'enabled' => true ),
			array( 'id' => 'mobile_landscape', 'maxWidth' => 767, 'enabled' => true ),
			array( 'id' => 'mobile-portrait', 'maxWidth' => 480, 'enabled' => true ),
		);
	}

	/** Return default settings in the same format used by the REST API. */
	private static function default_settings() {
		return array( 'breakpoints' => self::with_media_queries( self::breakpoint_definitions() ) );
	}

	/** Add a CSS media query matching each breakpoint's current range. */
	private static function with_media_queries( $breakpoints ) {
		foreach ( $breakpoints as $index => $breakpoint ) {
			$breakpoints[ $index ]['mediaQuery'] = self::media_query_for( $breakpoint, $breakpoints );
		}

		return $breakpoints;
	}

	/** Build a non-overlapping media query from the enabled width thresholds. */
	private static function media_query_for( $item, $breakpoints ) {
		$max_width = isset( $item['maxWidth'] ) && null !== $item['maxWidth'] ? (int) $item['maxWidth'] : null;
		$smaller_widths = array();

		foreach ( $breakpoints as $candidate ) {
			$candidate_width = isset( $candidate['maxWidth'] ) ? $candidate['maxWidth'] : null;
			if ( empty( $candidate['enabled'] ) || null === $candidate_width || '' === $candidate_width ) {
				continue;
			}
			if ( null !== $max_width && $candidate_width >= $max_width ) {
				continue;
			}
			$smaller_widths[] = (int) $candidate_width;
		}

		$min_width = empty( $smaller_widths ) ? 0 : max( $smaller_widths ) + 1;
		if ( 'desktop' === $item['id'] ) {
			return $min_width > 0 ? sprintf( '@media (min-width: %dpx)', $min_width ) : '@media all';
		}
		if ( null === $max_width ) {
			return '';
		}

		$conditions = array();
		if ( $min_width > 0 ) {
			$conditions[] = sprintf( '(min-width: %dpx)', $min_width );
		}
		$conditions[] = sprintf( '(max-width: %dpx)', $max_width );

		return '@media ' . implode( ' and ', $conditions );
	}

	/**
	 * Read saved settings, or return defaults for a new installation.
	 * Saved settings are validated against the current breakpoint definitions.
	 *
	 * @return array<string, mixed>
	 */
	private static function settings() {
		$stored = get_option( 'flbl_breakpoints' );
		if ( ! is_array( $stored ) || empty( $stored['breakpoints'] ) ) {
			return self::default_settings();
		}

		$settings = self::validate_settings( $stored );
		if ( is_wp_error( $settings ) ) {
			return self::default_settings();
		}
		return $settings;
	}

	/** Enabled devices for layout defaults, in desktop-first CSS cascade order. */
	public static function layout_devices(): array {
		$list = array_filter( self::settings()['breakpoints'], static function ( $device ) {
			return $device['enabled'];
		} );
		usort( $list, static function ( $a, $b ) {
			return ( $b['maxWidth'] ?? PHP_INT_MAX ) <=> ( $a['maxWidth'] ?? PHP_INT_MAX );
		} );
		return $list;
	}

	public static function device_ids(): array {
		return array_column( self::breakpoint_definitions(), 'id' );
	}

	/** Convert one submitted width into a validated integer. */
	private static function parse_width( $value, $field ) {
		$width = filter_var( $value, FILTER_VALIDATE_INT );
		if ( false === $width || $width < 1 || $width > 10000 ) {
			return new \WP_Error( 'flexify_bp_invalid_width', sprintf( '%s must be a whole number between 1 and 10,000 pixels.', $field ) );
		}

		return $width;
	}

	/** Sanitize one breakpoint entry. */
	private static function sanitize_item( $item, $id ) {
		if ( ! is_array( $item ) ) {
			return new \WP_Error( 'flexify_bp_invalid_item', 'A breakpoint entry is invalid.' );
		}

		$max_width = null;
		if ( 'desktop' !== $id ) {
			$max_width = self::parse_width( isset( $item['maxWidth'] ) ? $item['maxWidth'] : null, 'Breakpoint width' );
			if ( is_wp_error( $max_width ) ) {
				return $max_width;
			}
		}

		$enabled = in_array( $id, self::CORE_DEVICE_IDS, true ) || ! empty( $item['enabled'] );

		return array(
			'id'       => $id,
			'maxWidth' => $max_width,
			'enabled'  => $enabled,
		);
	}

	/** Validate and clean the settings received by the REST endpoint. */
	private static function validate_settings( $input ) {
		if ( ! is_array( $input ) || ! isset( $input['breakpoints'] ) || ! is_array( $input['breakpoints'] ) ) {
			return new \WP_Error( 'flexify_bp_invalid_settings', 'Breakpoint settings are malformed.' );
		}

		$definitions = self::breakpoint_definitions();
		$submitted   = array();
		foreach ( $input['breakpoints'] as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['id'] ) || ! is_string( $item['id'] ) ) {
				continue;
			}
			$submitted[ sanitize_key( $item['id'] ) ] = $item;
		}

		$breakpoints = array();
		foreach ( $definitions as $definition ) {
			$item  = isset( $submitted[ $definition['id'] ] ) ? $submitted[ $definition['id'] ] : $definition;
			$clean = self::sanitize_item( $item, $definition['id'] );
			if ( is_wp_error( $clean ) ) {
				return $clean;
			}
			$breakpoints[] = $clean;
		}

		$enabled_widths = array();
		foreach ( $breakpoints as $breakpoint ) {
			if ( ! $breakpoint['enabled'] || null === $breakpoint['maxWidth'] ) {
				continue;
			}

			$width = $breakpoint['maxWidth'];
			if ( isset( $enabled_widths[ $width ] ) ) {
				return new \WP_Error( 'flexify_bp_duplicate_width', 'Enabled breakpoints must use different widths.' );
			}
			$enabled_widths[ $width ] = true;
		}

		return array( 'breakpoints' => self::with_media_queries( $breakpoints ) );
	}

	/** Return saved settings from the read endpoint. */
	public function rest_get() {
		return rest_ensure_response( self::settings() );
	}

	/** Validate and save settings from the write endpoint. */
	public function rest_update( \WP_REST_Request $request ) {
		$settings = self::validate_settings( $request->get_json_params() );
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}
		update_option( 'flbl_breakpoints', $settings, false );
		if ( self::settings() !== $settings ) {
			return new \WP_Error( 'flexify_bp_save_failed', __( 'Could not save the breakpoints.', 'flexify-blocks' ), array( 'status' => 500 ) );
		}
		return rest_ensure_response( $settings );
	}

	/** Register the breakpoint REST API. */
	public function register_rest_routes() {
		register_rest_route(
			'flexify-blocks/v1',
			'/breakpoints',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'rest_get' ),
					'permission_callback' => static function () {
						return current_user_can( 'edit_posts' );
					},
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'rest_update' ),
					'permission_callback' => static function () {
						return current_user_can( 'manage_options' );
					},
					'args'                => array( 'breakpoints' => array( 'required' => true ) ),
				),
			)
		);
	}

	/**
	 * Minimal breakpoint data for the editor's JavaScript.
	 *
	 * Printed once as `window.flblBreakpoints` so blocks and responsive controls
	 * can read the saved breakpoints synchronously instead of fetching them. The
	 * global exists only while this module is enabled; when it is missing the
	 * JavaScript falls back to Gutenberg's Desktop / Tablet / Mobile behaviour.
	 *
	 * @return array<string, mixed>
	 */
	private function editor_payload() {
		$settings    = self::settings();
		$breakpoints = array();

		foreach ( $settings['breakpoints'] as $breakpoint ) {
			$breakpoints[] = array(
				'id'       => $breakpoint['id'],
				'maxWidth' => $breakpoint['maxWidth'],
				'enabled'  => ! empty( $breakpoint['enabled'] ),
			);
		}

		return array(
			'enabled'     => true,
			'canManage'   => current_user_can( 'manage_options' ),
			'breakpoints' => $breakpoints,
		);
	}

	/** Load the compiled Gutenberg editor assets. */
	public function enqueue_editor_assets() {
		// Attached to `wp-data`: every Flexify bundle that reads breakpoints depends
		// on it, so the data is guaranteed to exist before any of them runs.
		wp_add_inline_script(
			'wp-data',
			'window.flblBreakpoints = ' . wp_json_encode( $this->editor_payload() ) . ';',
			'after'
		);

		$asset_file = FLBL_DIR . 'build/breakpoints/index.asset.php';
		$asset      = file_exists( $asset_file )
			? include $asset_file
			: array(
				'dependencies' => array( 'react', 'wp-api-fetch', 'wp-components', 'wp-data', 'wp-element', 'wp-plugins', 'wp-primitives' ),
				'version'      => FLBL_VERSION,
			);

		wp_enqueue_style( 'flexify-blocks-bp-editor', FLBL_URL . 'build/breakpoints/index.css', array( 'wp-components' ), $asset['version'] );
		wp_enqueue_script(
			'flexify-blocks-bp-editor',
			FLBL_URL . 'build/breakpoints/index.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);
		wp_set_script_translations( 'flexify-blocks-bp-editor', 'flexify-blocks' );
	}
}

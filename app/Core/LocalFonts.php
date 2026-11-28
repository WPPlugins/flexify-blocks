<?php

namespace FlexifyBlocks\Core;

defined( 'ABSPATH' ) || exit;

final class LocalFonts {

	public const MINIMUM_WP_VERSION = '6.5';
	public const CLASSIC_THEME_LIBRARY_WP_VERSION = '7.0';

	private const OPTION = 'flbl_load_local_fonts';

	public static function supported(): bool {
		return version_compare( get_bloginfo( 'version' ), self::MINIMUM_WP_VERSION, '>=' )
			&& function_exists( 'wp_get_font_dir' );
	}

	public static function enabled(): bool {
		return self::supported() && (bool) get_option( self::OPTION, false );
	}

	/** Find the closest native font management screen available to the current user. */
	public static function management_screen(): ?array {
		if ( ! self::supported() || ! current_user_can( 'edit_theme_options' ) ) {
			return null;
		}

		$version = get_bloginfo( 'version' );
		if ( version_compare( $version, self::CLASSIC_THEME_LIBRARY_WP_VERSION, '>=' ) ) {
			return array( 'url' => admin_url( 'font-library.php' ), 'screen' => 'library' );
		}

		if ( ! wp_is_block_theme() ) {
			return null;
		}

		if ( version_compare( $version, '6.8', '>=' ) ) {
			return array(
				'url'    => add_query_arg( array( 'p' => '/styles', 'section' => '/typography' ), admin_url( 'site-editor.php' ) ),
				'screen' => 'typography',
			);
		}

		return array(
			'url'    => add_query_arg( 'path', '/wp_global_styles', admin_url( 'site-editor.php' ) ),
			'screen' => 'styles',
		);
	}

	public static function save() {
		check_ajax_referer( 'flbl_settings_nonce', 'security' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'flexify-blocks' ) ), 403 );
		}

		if ( ! self::supported() ) {
			wp_send_json_error(
				array(
					/* translators: %s: Minimum WordPress version. */
					'message' => sprintf( __( 'Local fonts require WordPress %s or later.', 'flexify-blocks' ), self::MINIMUM_WP_VERSION ),
				),
				400
			);
		}

		$value = $_POST['enabled'] ?? null;
		if ( ! in_array( $value, array( '0', '1' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid local font setting.', 'flexify-blocks' ) ), 400 );
		}

		update_option( self::OPTION, $value, false );
		if ( self::enabled() !== ( '1' === $value ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not save the local font setting.', 'flexify-blocks' ) ), 500 );
		}
		wp_send_json_success( array( 'enabled' => self::enabled() ) );
	}

	/** The editor stores a preset reference. Core owns its font stack and @font-face rules. */
	public static function options(): array {
		if ( ! self::enabled() ) {
			return array();
		}

		$origins = wp_get_global_settings( array( 'typography', 'fontFamilies' ) );
		$options = array();
		$font_dir = wp_get_font_dir();
		$local_hosts = array_filter( array(
			wp_parse_url( home_url(), PHP_URL_HOST ),
			wp_parse_url( site_url(), PHP_URL_HOST ),
			wp_parse_url( $font_dir['baseurl'], PHP_URL_HOST ),
		) );
		foreach ( array( 'default', 'blocks', 'theme', 'custom' ) as $origin ) {
			foreach ( $origins[ $origin ] ?? array() as $preset ) {
				if ( empty( $preset['slug'] ) || empty( $preset['fontFamily'] ) ) {
					continue;
				}
				// Use the same canonical slug as the property emitted by WP_Theme_JSON.
				$slug = _wp_to_kebab_case( $preset['slug'] );
				if ( ! preg_match( '/^[\p{L}\p{N}-]+$/uD', $slug ) ) {
					continue;
				}
				$name = $preset['name'] ?? $preset['fontFamily'];
				$local = self::has_local_faces( $preset['fontFace'] ?? array(), $local_hosts );
				$options[ $slug ] = array(
					'value' => 'var(--wp--preset--font-family--' . $slug . ', inherit)',
					/* translators: %s: font family name. */
					'label' => $local ? sprintf( __( '%s (Local)', 'flexify-blocks' ), $name )
						: sprintf( __( '%s (Theme)', 'flexify-blocks' ), $name ),
				);
			}
		}
		return array_values( $options );
	}

	private static function has_local_faces( array $faces, array $local_hosts ): bool {
		$has_source = false;
		foreach ( $faces as $face ) {
			foreach ( (array) ( $face['src'] ?? array() ) as $src ) {
				if ( ! is_string( $src ) || '' === $src ) {
					continue;
				}
				$host = wp_parse_url( $src, PHP_URL_HOST );
				if ( $host && ! in_array( $host, $local_hosts, true ) ) {
					return false;
				}
				$has_source = true;
			}
		}
		return $has_source;
	}
}

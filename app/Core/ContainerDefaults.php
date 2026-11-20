<?php
namespace FlexifyBlocks\Core;

use FlexifyBlocks\Breakpoints\BreakPointsManager;

defined( 'ABSPATH' ) || exit;

/** Responsive starting values for the Container block and its admin settings. */
final class ContainerDefaults {
	private const BASE = array(
		'default_content_width' => array( 'desktop' => 1200, 'tablet-portrait' => 1024, 'mobile-portrait' => 767 ),
		'container_column_gap'  => array( 'desktop' => 0 ),
		'container_row_gap'     => array( 'desktop' => 0 ),
		'container_padding'     => array( 'desktop' => 10 ),
	);
	private const LEGACY_KEYS = array( 'desktop' => 'Desktop', 'tablet-portrait' => 'Tablet', 'mobile-portrait' => 'Mobile' );

	// Each field/device pair is an independent edit. Concurrent saves to different cells cannot overwrite each other.
	private static function option_name( $field, $device ) {
		return 'flbl_layout_' . $field . '_' . $device;
	}

	private static function valid_px( $value ): bool {
		return ( is_int( $value ) || is_string( $value ) ) && preg_match( '/^[0-9]{1,4}$/D', (string) $value ) && (int) $value <= 2000;
	}

	/** Batch even on WordPress 6.3, which predates get_options(). */
	private static function read_options( array $names ): array {
		if ( function_exists( 'get_options' ) ) {
			return get_options( $names );
		}
		global $wpdb;
		$placeholders = implode( ',', array_fill( 0, count( $names ), '%s' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM $wpdb->options WHERE option_name IN ($placeholders)", $names ) );
		$options = array();
		foreach ( $rows as $row ) {
			$options[ $row->option_name ] = maybe_unserialize( $row->option_value );
		}
		return $options;
	}

	public static function values(): array {
		$fields = array_keys( self::BASE );
		$ids    = BreakPointsManager::device_ids();
		$names  = array();
		foreach ( $fields as $field ) {
			$names[] = 'flbl_' . $field;
			foreach ( $ids as $id ) {
				$names[] = self::option_name( $field, $id );
			}
		}
		$options = self::read_options( $names );

		$values = self::BASE;
		foreach ( $fields as $field ) {
			$legacy = $options[ 'flbl_' . $field ] ?? null;
			if ( is_string( $legacy ) ) {
				$legacy = json_decode( $legacy, true );
			}
			foreach ( $ids as $id ) {
				$old   = self::LEGACY_KEYS[ $id ] ?? $id;
				$value = $options[ self::option_name( $field, $id ) ] ?? false;
				if ( false === $value && is_array( $legacy ) ) {
					$value = $legacy[ $old ] ?? $legacy[ $id ] ?? null;
				}
				if ( self::valid_px( $value ) ) {
					$values[ $field ][ $id ] = (int) $value;
				} elseif ( '' === $value && 'desktop' !== $id ) {
					unset( $values[ $field ][ $id ] );
				}
			}
		}
		return $values;
	}

	public static function save() {
		check_ajax_referer( 'flbl_settings_nonce', 'security' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot change site defaults.', 'flexify-blocks' ) ), 403 );
		}

		$field  = $_POST['field'] ?? null;
		$device = $_POST['device'] ?? null;
		$value  = $_POST['value'] ?? null;
		if ( ! is_string( $field ) || ! isset( self::BASE[ $field ] ) ||
			! in_array( $device, BreakPointsManager::device_ids(), true ) ||
			( '' !== $value && ! self::valid_px( $value ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose a valid setting and a whole number from 0 to 2000 px.', 'flexify-blocks' ) ), 400 );
		}
		if ( '' === $value && 'desktop' === $device ) {
			$value = self::BASE[ $field ]['desktop'];
		}
		$value = '' === $value ? '' : (string) (int) $value;
		$name  = self::option_name( $field, $device );
		update_option( $name, $value, false );
		if ( get_option( $name, null ) !== $value ) {
			wp_send_json_error( array( 'message' => __( 'Could not save this container default.', 'flexify-blocks' ) ), 500 );
		}
		wp_send_json_success( array( 'value' => '' === $value ? '' : (int) $value ) );
	}
}

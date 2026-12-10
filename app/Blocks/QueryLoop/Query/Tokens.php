<?php
/**
 * Dynamic value tokens usable in meta / date query values, e.g. {{today}} or {{get:color}}.
 *
 * @package FlexifyBlocks\Blocks\QueryLoop
 */

namespace FlexifyBlocks\Blocks\QueryLoop\Query;

defined( 'ABSPATH' ) || exit;

final class Tokens {

	/** Token names exposed to the editor UI (name => label). */
	public static function catalog(): array {
		return array(
			'today'               => 'Today (Y-m-d)',
			'now'                 => 'Now (Y-m-d H:i:s)',
			'timestamp'           => 'Unix timestamp',
			'post_id'             => 'Current post ID',
			'author_id'           => 'Current post author ID',
			'user_id'             => 'Logged-in user ID',
			'post_meta:KEY'       => 'Meta value of current post',
			'get:KEY'             => 'URL parameter (?KEY=…)',
			'term_ids:TAXONOMY'   => 'Term IDs of current post',
		);
	}

	/**
	 * Replace every {{token}} inside $value.
	 *
	 * @param string $value Raw string.
	 * @param array  $ctx   Query context (post_id, author_id, get).
	 */
	public static function resolve( string $value, array $ctx ): string {
		if ( false === strpos( $value, '{{' ) ) {
			return $value;
		}
		return (string) preg_replace_callback(
			'/\{\{\s*([a-z_]+)(?::([^}\s]+))?\s*\}\}/i',
			static function ( $m ) use ( $ctx ) {
				$name = strtolower( $m[1] );
				$arg  = isset( $m[2] ) ? $m[2] : '';
				switch ( $name ) {
					case 'today':
						return wp_date( 'Y-m-d' );
					case 'now':
						return wp_date( 'Y-m-d H:i:s' );
					case 'timestamp':
						return (string) time();
					case 'post_id':
						return (string) (int) ( $ctx['post_id'] ?? 0 );
					case 'author_id':
						return (string) (int) ( $ctx['author_id'] ?? 0 );
					case 'user_id':
						return (string) get_current_user_id();
					case 'post_meta':
						$post_id = (int) ( $ctx['post_id'] ?? 0 );
						if ( ! $post_id || '' === $arg || is_protected_meta( $arg, 'post' ) ) {
							return '';
						}
						$v = get_post_meta( $post_id, $arg, true );
						return is_scalar( $v ) ? (string) $v : '';
					case 'get':
						$get = $ctx['get'] ?? array();
						if ( '' === $arg || ! isset( $get[ $arg ] ) ) {
							return '';
						}
						$v = $get[ $arg ];
						if ( is_array( $v ) ) {
							$v = implode( ',', array_map( 'strval', array_filter( $v, 'is_scalar' ) ) );
						}
						return sanitize_text_field( (string) $v );
					case 'term_ids':
						$post_id = (int) ( $ctx['post_id'] ?? 0 );
						if ( ! $post_id || '' === $arg || ! taxonomy_exists( $arg ) ) {
							return '';
						}
						$ids = wp_get_object_terms( $post_id, $arg, array( 'fields' => 'ids' ) );
						return is_wp_error( $ids ) ? '' : implode( ',', array_map( 'intval', $ids ) );
				}
				return $m[0];
			},
			$value
		);
	}
}

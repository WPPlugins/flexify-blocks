<?php

namespace FlexifyBlocks\Blocks\DynamicContent;

defined( 'ABSPATH' ) || exit;

/** Authorize sensitive field configuration at save time, independently of public rendering. */
final class AuthorFieldAccess {
	public static function register(): void {
		add_filter( 'wp_insert_post_empty_content', array( self::class, 'reject_save' ), 10, 2 );
		add_action( 'rest_api_init', array( self::class, 'register_rest_checks' ) );
		add_filter( 'rest_dispatch_request', array( self::class, 'check_autosave' ), 10, 4 );
	}

	public static function register_rest_checks(): void {
		foreach ( get_post_types( array( 'show_in_rest' => true ) ) as $type ) {
			add_filter( "rest_pre_insert_{$type}", array( self::class, 'check_rest_save' ) );
		}
	}

	public static function can_configure(): bool {
		return current_user_can( 'list_users' );
	}

	public static function restricted( array $config ): bool {
		return 'author_info_n_meta' === ( $config['type'] ?? null )
			&& in_array( $config['authorMetaType'] ?? '', array( 'email', 'meta_key' ), true );
	}

	/** Core's autosave controller can discard a rest_pre_insert error. Check after route permissions. */
	public static function check_autosave( $result, $request, $route, $handler ) {
		$callback = $handler['callback'] ?? null;
		if ( null !== $result || ! is_array( $callback ) || ! ( $callback[0] instanceof \WP_REST_Autosaves_Controller )
			|| 'create_item' !== $callback[1] || ! isset( $request['content'] ) ) {
			return $result;
		}
		$content = $request['content'];
		$checked = self::check_rest_save( (object) array(
			'ID'           => $request['id'],
			'post_author'  => $request['author'] ?? 0,
			'post_content' => is_array( $content ) ? ( $content['raw'] ?? '' ) : $content,
		) );
		return is_wp_error( $checked ) ? $checked : $result;
	}

	/** Give the editor an actionable message before the common insert guard runs. */
	public static function check_rest_save( $post ) {
		if ( isset( $post->post_content ) && ! self::allowed( $post->post_content, $post->ID ?? 0, $post->post_author ?? 0 ) ) {
			return new \WP_Error(
				'flbl_restricted_author_field',
				__( 'You cannot add or change author email or custom author fields. Choose a public author field or ask an administrator.', 'flexify-blocks' ),
				array( 'status' => 403 )
			);
		}
		return $post;
	}

	/** Abort the whole write for classic saves, revisions and autosaves instead of rewriting content. */
	public static function reject_save( $reject, $post ): bool {
		$id = $post['ID'] ?? 0;
		$author = $post['post_author'] ?? 0;
		if ( 'revision' === ( $post['post_type'] ?? '' ) ) {
			$id = $post['post_parent'] ?? 0;
			$author = 0;
		}
		return $reject || ! self::allowed( wp_unslash( $post['post_content'] ?? '' ), $id, $author );
	}

	private static function allowed( $content, $id, $author ): bool {
		if ( ! is_string( $content ) || false === strpos( $content, 'wp:flexify-blocks/' ) || self::can_configure() ) {
			return true;
		}
		$new = self::references( parse_blocks( $content ) );
		if ( ! $new ) {
			return true;
		}
		$old = $id ? get_post( $id ) : null;
		if ( ! $old || ( $author && (int) $author !== (int) $old->post_author ) ) {
			return false;
		}
		$existing = array_count_values( self::references( parse_blocks( $old->post_content ) ) );
		foreach ( $new as $key ) {
			if ( empty( $existing[ $key ] ) ) {
				return false;
			}
			--$existing[ $key ];
		}
		return true;
	}

	/** Preserve existing uses only in their original block and ancestor context. */
	private static function references( array $blocks, string $context = '' ): array {
		$keys = array();
		foreach ( $blocks as $block ) {
			$name = $block['blockName'] ?? '';
			$attrs = $block['attrs'] ?? array();
			$config = $attrs['dynamicContent'] ?? null;
			if ( in_array( $name, array( 'flexify-blocks/text', 'flexify-blocks/heading', 'flexify-blocks/button' ), true )
				&& is_array( $config ) && true === ( $config['enable'] ?? false ) && self::restricted( $config ) ) {
				$keys[] = $context . wp_json_encode( array( $name, $attrs['blockID'] ?? '', $config ) );
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				// Layout controls do not select the author. Keep source and query
				// identity, and retain all attributes for unknown context providers.
				if ( in_array( $name, array(
					'flexify-blocks/container', 'flexify-blocks/query-loop', 'flexify-blocks/query-template',
					'flexify-blocks/slider', 'flexify-blocks/offcanvas', 'flexify-blocks/marquee',
					'core/group', 'core/columns', 'core/column', 'core/post-template',
				), true ) ) {
					$attrs = array_intersect_key( $attrs, array_flip( array( 'blockID', 'queryId', 'query', 'postId', 'postType', 'author', 'ref' ) ) );
				}
				$parent = hash( 'sha256', $context . wp_json_encode( array( $name, $attrs ) ) );
				foreach ( self::references( $block['innerBlocks'], $parent ) as $key ) {
					$keys[] = $key;
				}
			}
		}
		return $keys;
	}
}

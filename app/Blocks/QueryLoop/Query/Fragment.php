<?php
/**
 * "Fragment" responses: when view.js sends an `X-FLBL-Fragment` header, the loop prints ONLY its own markup and
 * stops – no header, footer, sidebars or the blocks after the loop. Pagination clicks then download a few KB instead
 * of the whole page, and the browser has nothing big to parse.
 *
 * The fragment id stays out of the URL. Fragment responses are marked no-store so they cannot replace a full-page
 * cache entry. Without JS nothing changes: normal pagination links do not send the header.
 *
 * @package FlexifyBlocks\Blocks\QueryLoop
 */

namespace FlexifyBlocks\Blocks\QueryLoop\Query;

defined( 'ABSPATH' ) || exit;

final class Fragment {

	private static $buffer_active = false;
	private static $fragment_html = null;

	/** The requested loop id (0 = a normal page view). Read-only, public data: no nonce needed. */
	private static function requested_id(): int {
		$header = isset( $_SERVER['HTTP_X_FLBL_FRAGMENT'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FLBL_FRAGMENT'] ) )
			: '';
		return preg_match( '/^[0-9]+$/D', $header ) ? (int) $header : 0;
	}

	/** Is this request asking for the fragment of the loop with this id? Only ever true on the front end. */
	public static function is_requested( int $query_id ): bool {
		return $query_id > 0 && self::requested_id() === $query_id && ! is_admin() && ! wp_doing_ajax() && ! defined( 'REST_REQUEST' );
	}

	/**
	 * `template_redirect`: buffer the page, so what a classic theme prints before the loop (the header) can be thrown
	 * away. If the loop is never found the buffer is simply flushed at the end and the script falls back to the page.
	 */
	public static function start(): void {
		if ( ! self::requested_id() || self::$buffer_active || headers_sent() ) {
			return;
		}

		// Bytes already held by another buffer cannot be discarded by this one.
		foreach ( ob_get_status( true ) as $buffer ) {
			if ( ! empty( $buffer['buffer_used'] ) ) {
				return;
			}
		}

		self::$buffer_active = ob_start( static function ( $output, $phase ) {
			// If this buffer is flushed or closed early, continue serving the normal page.
			self::$buffer_active = false;
			if ( null !== self::$fragment_html ) {
				return ( $phase & PHP_OUTPUT_HANDLER_FINAL ) ? self::$fragment_html : '';
			}
			return $output;
		} );
	}

	/** Send the loop markup as the whole response and end the request. */
	public static function send( string $html ): void {
		if ( ! self::$buffer_active || headers_sent() ) {
			return; // The caller outputs the normal block and the rest of the page.
		}
		self::$fragment_html = $html;
		status_header( 200 );
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		header( 'X-Robots-Tag: noindex' ); // it is not a page: keep it out of search results
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Vary: X-FLBL-Fragment' );
		// Normal shutdown flushes nested block buffers, then our handler returns just this loop.
		exit;
	}
}

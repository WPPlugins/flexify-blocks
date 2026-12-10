<?php
/**
 * Request-scoped state of a rendering query loop.
 *
 * The parent block builds ONE WP_Query, pushes a QueryState, renders its children (template,
 * no-results …) which read the state, then pops it. Nested loops work because each loop pushes
 * its own state and the innermost one is always `current()`. Core's Query Loop instead re-runs a
 * WP_Query in the template block and again in every pagination block.
 *
 * @package FlexifyBlocks\Blocks\QueryLoop
 */

namespace FlexifyBlocks\Blocks\QueryLoop\Query;

defined( 'ABSPATH' ) || exit;

final class QueryState {

	/** @var \WP_Query */
	public $query;
	/** @var array Normalised `query` attribute. */
	public $q = array();
	/** @var array Normalised block attributes (layout / item / pagination …). */
	public $attrs = array();
	public $page       = 1;
	public $per_page   = 0;
	public $found      = 0;
	public $max_pages  = 1;
	public $page_key   = 'flbl-query-page';
	public $query_id   = 0;
	public $is_inherit = false;

	/** @var self[] */
	private static $stack = array();
	/** @var int[] Post IDs printed by every Flexify loop in this request (for "avoid duplicates"). */
	private static $displayed = array();

	/**
	 * URL of page $n of this loop (what the pagination blocks link to).
	 * Other query-string params (filters, search …) are preserved because add_query_arg() starts from REQUEST_URI.
	 */
	public function page_url( int $n ): string {
		if ( $this->is_inherit ) {
			return (string) get_pagenum_link( $n );
		}
		$url = remove_query_arg( $this->page_key );
		return $n > 1 ? add_query_arg( $this->page_key, $n, $url ) : $url;
	}

	public static function push( self $state ): void {
		self::$stack[] = $state;
	}

	public static function pop(): ?self {
		return array_pop( self::$stack );
	}

	public static function current(): ?self {
		return self::$stack ? self::$stack[ count( self::$stack ) - 1 ] : null;
	}

	public static function mark_displayed( int $post_id ): void {
		self::$displayed[ $post_id ] = $post_id;
	}

	/** @return int[] */
	public static function displayed(): array {
		return array_values( self::$displayed );
	}

	/** For tests. */
	public static function reset(): void {
		self::$stack     = array();
		self::$displayed = array();
	}
}

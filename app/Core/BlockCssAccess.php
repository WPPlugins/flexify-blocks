<?php
/**
 * Authorization for saved block styles.
 *
 * @package FlexifyBlocks
 */

namespace FlexifyBlocks\Core;

defined( 'ABSPATH' ) || exit;

/** Check the editor's supported CSS subset without rewriting the stylesheet. */
final class BlockCssAccess {
	private const OPTION = 'flbl_custom_css_access';

	/** Missing settings preserve the WordPress default on both installs and upgrades. */
	public static function access(): string {
		return 'wordpress' === get_option( self::OPTION, 'wordpress' ) ? 'wordpress' : 'admin';
	}

	/** Flexify can restrict WordPress permissions, never grant them. */
	public static function can_edit(): bool {
		return current_user_can( 'edit_css' ) && ( 'wordpress' === self::access() || current_user_can( 'manage_options' ) );
	}

	/** Save the Editor Toolkit access policy. */
	public static function save_access(): void {
		check_ajax_referer( 'flbl_settings_nonce', 'security' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot change Custom CSS access.', 'flexify-blocks' ) ), 403 );
		}

		if ( ! isset( $_POST['access'] ) || ! in_array( $_POST['access'], array( 'wordpress', 'admin' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid Custom CSS access setting.', 'flexify-blocks' ) ), 400 );
		}

		$access = sanitize_key( wp_unslash( $_POST['access'] ) );
		update_option( self::OPTION, $access, false );
		if ( get_option( self::OPTION ) !== $access ) {
			wp_send_json_error( array( 'message' => __( 'Could not save Custom CSS access.', 'flexify-blocks' ) ), 500 );
		}
		wp_send_json_success( array( 'access' => $access ) );
	}

	/**
	 * Walk nested Flexify blocks in document order.
	 *
	 * @param array $blocks Parsed WordPress blocks.
	 */
	private static function blocks( array $blocks ) {
		foreach ( $blocks as $block ) {
			if ( 0 === strpos( $block['blockName'] ?? '', 'flexify-blocks/' ) ) {
				yield $block['attrs'] ?? array();
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				yield from self::blocks( $block['innerBlocks'] );
			}
		}
	}

	/**
	 * Restore approved CSS while allowing other post edits, including autosaves.
	 *
	 * @param array $data Slashed fields about to be written.
	 * @param array $post Post details including the ID on updates.
	 */
	public static function protect_custom_css( $data, $post ) {
		$content = $data['post_content'] ?? '';
		if ( false === strpos( $content, 'wp:flexify-blocks/' ) || self::can_edit() ) {
			return $data;
		}

		$id    = 'revision' === ( $data['post_type'] ?? '' ) ? ( $data['post_parent'] ?? 0 ) : ( $post['ID'] ?? 0 );
		$old   = $id ? get_post( $id ) : null;
		$saved = array();
		if ( $old && false !== strpos( $old->post_content, 'customCSS' ) ) {
			foreach ( self::blocks( parse_blocks( $old->post_content ) ) as $attrs ) {
				if ( ! empty( $attrs['blockID'] ) && is_string( $attrs['blockID'] ) && is_string( $attrs['customCSS'] ?? null ) ) {
					$saved[ $attrs['blockID'] ] = $attrs['customCSS'];
				}
			}
		}

		$blocks = parse_blocks( wp_unslash( $content ) );
		if ( self::restore_css( $blocks, $saved ) ) {
			$data['post_content'] = wp_slash( serialize_blocks( $blocks ) );
		}
		return $data;
	}

	/**
	 * Restore each original block's CSS once. A duplicate cannot inherit privileges.
	 *
	 * @param array $blocks Incoming blocks.
	 * @param array $saved  Original custom rules keyed by block ID.
	 */
	private static function restore_css( array &$blocks, array &$saved ): bool {
		$changed = false;
		foreach ( $blocks as &$block ) {
			if ( 0 === strpos( $block['blockName'] ?? '', 'flexify-blocks/' ) ) {
				$id       = $block['attrs']['blockID'] ?? '';
				$id       = is_string( $id ) ? $id : '';
				$original = $saved[ $id ] ?? '';
				unset( $saved[ $id ] );
				if ( ( $block['attrs']['customCSS'] ?? '' ) !== $original ) {
					if ( '' === $original ) {
						unset( $block['attrs']['customCSS'] );
					} else {
						$block['attrs']['customCSS'] = $original;
					}
					$changed = true;
				}
			}
			if ( ! empty( $block['innerBlocks'] ) && self::restore_css( $block['innerBlocks'], $saved ) ) {
				$changed = true;
			}
		}
		return $changed;
	}

	/**
	 * Recognize legacy files generated before custom rules had boundaries.
	 *
	 * @param string $css Saved custom CSS.
	 * @param string $id  Saved block ID.
	 */
	private static function custom_fragment( $css, $id ) {
		$css = trim(
			preg_replace(
				array(
					'~/\*.*?\*/~s',
					'~@import\b[^;]*;?~i',
					'~expression\s*\(|javascript\s*:|vbscript\s*:|behaviou?r\s*:|-moz-binding\s*:~i',
					'~<(?![= \t\r\n\f0-9.+(-]|[a-z-]+[ \t\r\n\f]*[<()])~i',
				),
				'',
				$css
			)
		);
		if ( '' === $css ) {
			return '';
		}
		if ( false === strpos( $css, '{' ) ) {
			$css = '.' . $id . '{' . $css . '}';
		} else {
			$css = preg_replace( '~"(?:\\\\.|[^"\\\\])*"(*SKIP)(*F)|\'(?:\\\\.|[^\'\\\\])*\'(*SKIP)(*F)|(?<![\w.#-])selector(?![\w-])~', '.' . $id, $css );
		}
		return $css;
	}

	/**
	 * Match the saved rule in current or previously minified stylesheets.
	 *
	 * @param string $previous Published stylesheet.
	 * @param string $fragment Scoped custom rule.
	 */
	private static function has_fragment( string $previous, string $fragment ): bool {
		return '' !== $fragment && ( false !== strpos( $previous, $fragment )
			|| false !== strpos( $previous, BlockStyleManager::minify_css( $fragment ) ) );
	}

	/**
	 * Check submitted CSS before metadata or files change.
	 *
	 * @param \WP_Post $post     Saved document.
	 * @param string   $css      Proposed stylesheet.
	 * @param string   $previous Previous stylesheet.
	 */
	public static function allows( $post, string $css, string $previous ): bool {
		$ids           = array();
		$custom        = array();
		$fonts         = array();
		$images        = array();
		$has_resources = false !== strpos( $css, 'url(' );
		foreach ( self::blocks( parse_blocks( $post->post_content ) ) as $attrs ) {
			$id = $attrs['blockID'] ?? '';
			// useBlockId.js generates an entity hash followed by eight base32 characters.
			if ( ! is_string( $id ) || ! preg_match( '/^flbl-(?:[a-z-]+-)?[a-z0-9]{1,11}-[a-z2-7]{8}$/D', $id ) ) {
				if ( ! empty( $attrs['customCSS'] ) ) {
					return false;
				}
				continue;
			}
			$ids[ $id ] = true;
			if ( $has_resources ) {
				array_walk_recursive(
					$attrs,
					static function ( $value, $key ) use ( &$images, &$fonts ) {
						if ( is_string( $value ) && ( 'url' === $key || 'source_url' === $key ) ) {
							$images[ $value ] = true;
						} elseif ( is_string( $value ) && 'value' === $key ) {
							$fonts[ $value ] = true;
						}
					}
				);
			}
			if ( ! empty( $attrs['customCSS'] ) && is_string( $attrs['customCSS'] ) ) {
				// Only reuse CSS previously approved for this block. Browser validation
				// can omit a broken draft entirely, even though the attribute is saved.
				$start = '/*flbl-css:' . $id . '*/';
				$end   = '/*flbl-css:end*/';
				$from  = strpos( $previous, $start );
				if ( false !== $from ) {
					$to = strpos( $previous, $end, $from + strlen( $start ) );
					if ( false === $to ) {
						return false;
					}
					$custom[] = substr( $previous, $from, $to + strlen( $end ) - $from );
					continue;
				}
				$fragment = self::custom_fragment( $attrs['customCSS'], $id );
				if ( '' !== $fragment ) {
					if ( ! self::has_fragment( $previous, $fragment ) ) {
						// Older editor bundles stripped every less-than sign from saved ranges.
						$legacy = str_replace( '<', '', $fragment );
						if ( $legacy === $fragment || ! self::has_fragment( $previous, $legacy ) ) {
							// No approved custom rule. Ordinary controls still go through
							// the full selector and declaration checks below.
							if ( false !== strpos( $css, $start ) ) {
								return false;
							}
							continue;
						}
					}
					$custom[] = false !== strpos( $css, $start ) ? $start . $fragment . $end : $fragment;
				}
			}
		}

		// Read whole rules at the current offset. No unmatched text or generic at-rules.
		$offset = 0;
		$depth  = 0;
		$next   = 0;
		$length = strlen( $css );
		while ( $offset < $length ) {
			$offset += strspn( $css, " \t\r\n\f", $offset );
			if ( $offset === $length ) {
				break;
			}
			if ( ! $depth && isset( $custom[ $next ] ) && 0 === substr_compare( $css, $custom[ $next ], $offset, strlen( $custom[ $next ] ) ) ) {
				$offset += strlen( $custom[ $next++ ] );
				continue;
			}
			if ( 0 === substr_compare( $css, '/*flbl-css:', $offset, 11 ) ) {
				return false;
			}
			if ( 0 === substr_compare( $css, '/*', $offset, 2 ) ) {
				$end = strpos( $css, '*/', $offset + 2 );
				if ( false === $end ) {
					return false;
				}
				$offset = $end + 2;
				continue;
			}
			if ( '}' === $css[ $offset ] && $depth ) {
				--$depth;
				++$offset;
				continue;
			}
			if ( preg_match( '~\G@media (?:\((?:hover: hover|(?:min|max)-width: \d+px)\)|(?:screen|all) and \((?:min|max)-width: \d+px\)(?: and \(min-width: \d+px\))?)\s*\{~', $css, $match, 0, $offset ) ) {
				++$depth;
			} elseif ( ! $depth && $ids && preg_match( "~\G@import url\('https://fonts\.googleapis\.com/css\?family=([a-zA-Z0-9+%._-]+)(?::[0-9a-z,]+)?(?:&display=swap)?'\);~", $css, $match, 0, $offset ) ) {
				// The typography control hoists imports for selected font families.
				if ( ! isset( $fonts[ urldecode( $match[1] ) ] ) ) {
					return false;
				}
			} elseif ( ! preg_match( '~\G([^{};@]+)\{([^{}]*)\}~', $css, $match, 0, $offset )
				|| ! self::scoped( $match[1], $ids ) || ! self::declarations( $match[2], $images ) ) {
				return false;
			}
			$offset += strlen( $match[0] );
		}
		return 0 === $depth && count( $custom ) === $next;
	}

	/**
	 * Check every selector against the saved block classes.
	 *
	 * @param string $selectors Selector list.
	 * @param array  $ids       Block IDs in this document.
	 */
	private static function scoped( string $selectors, array $ids ): bool {
		// Remove known attribute selectors and nested pseudo-classes before splitting lists.
		$selectors = preg_replace( '/\[(?:aria-label|aria-current="(?:page|true)"|data-flbl-[\w-]+)\]/', ':attr', $selectors );
		for ( $i = 0; $i < 8; ++$i ) {
			if ( false === strpos( $selectors, '(' ) ) {
				break;
			}
			$selectors = preg_replace( '/:(?:is|not|where|has)\([\w. :,>*+-]+\)/', ':state', $selectors );
		}
		foreach ( explode( ',', $selectors ) as $selector ) {
			$selector = trim( $selector );
			if ( ! preg_match( '/^(?:\[class\*="wp-block-"\]|\.wp-block|\.flbl-(?:container|slider|slider-dots|navigation)|\.flbl-icons )?\.(flbl-[\w-]+)[\w. :>*-]*$/D', $selector, $match )
				|| ! isset( $ids[ $match[1] ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check the properties, functions and background images emitted by block controls.
	 *
	 * @param string $body   Rule contents.
	 * @param array  $images Image URLs saved on the document.
	 */
	private static function declarations( string $body, array $images ): bool {
		// Let core choose supported properties. Keep Flexify layout controls on older WordPress versions.
		static $properties = array(
			'break-inside'      => true,
			'background-repeat' => true,
			'transform'         => true,
			'word-spacing'      => true,
			'list-style'        => true,
		);
		foreach ( explode( ';', $body ) as $rule ) {
			$rule = trim( $rule );
			if ( '' === $rule ) {
				continue;
			}
			$parts    = explode( ':', $rule, 2 );
			$property = trim( $parts[0] );
			if ( 2 !== count( $parts ) || ! preg_match( '/^(?:--flbl-)?[a-z][a-z-]*$/D', $property ) ) {
				return false;
			}
			// Core's allowlist varies by version. Accept only the values that
			// Flexify generates for visibility, layout and overlays.
			$value = trim( $parts[1] );
			if ( 'display' === $property ) {
				if ( ! in_array( $value, array( 'block', 'none', 'flex', 'grid' ), true ) ) {
					return false;
				}
				continue;
			}
			if ( 'opacity' === $property ) {
				if ( ! preg_match( '/^(?:0|1|0?\.[0-9]+|1\.0+)$/D', $value ) ) {
					return false;
				}
				continue;
			}
			// Check names once per request. Values and resource references are validated separately below.
			if ( ! isset( $properties[ $property ] ) ) {
				$properties[ $property ] = '' !== safecss_filter_attr( $property . ':initial' );
			}
			if ( ! $properties[ $property ] ) {
				return false;
			}
			if ( 'background-image' === $property && preg_match( '~^url\("((?:https?://|/)[^"\\\\\s<>]+)"\)$~D', $value, $url ) ) {
				if ( ! isset( $images[ $url[1] ] ) ) {
					return false;
				}
				continue;
			}
			if ( 'font-family' === $property ) {
				$value = preg_replace( '/"[\p{L}\p{N} -]+"/u', 'font', $value );
			}
			if ( false !== strpos( $value, '/*' ) ) {
				return false;
			}
			for ( $i = 0; $i < 8; ++$i ) {
				if ( false === strpos( $value, '(' ) ) {
					break;
				}
				$value = preg_replace( '~(?<![\w-])(?:rgba?|hsla?|var|calc|min|max|clamp|minmax|repeat|rotate|linear-gradient|radial-gradient)\([\p{L}\p{N}_ .,#%*+/\-]*\)~iu', '0', $value );
			}
			if ( ! preg_match( '~^[\p{L}\p{N}_ .,#%!*+/\-]*$~uD', $value ) ) {
				return false;
			}
		}
		return true;
	}
}

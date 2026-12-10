<?php
/**
 * Initial equal-width slide geometry, shared by the server-rendered controls.
 *
 * @package FlexifyBlocks\Blocks\Slider
 */

namespace FlexifyBlocks\Blocks\Slider;

use FlexifyBlocks\Breakpoints\BreakPointsManager;
use FlexifyBlocks\Breakpoints\Module as BreakpointsModule;

final class Layout {
	private const DEFAULT_DEVICES = array( 'desktop', 'tablet', 'mobile' );

	/** Active profile keys and their Swiper minimum widths, widest first. */
	public static function managedWidths(): array {
		static $widths;
		if ( null !== $widths ) {
			return $widths;
		}
		$widths = array();
		if ( BreakpointsModule::is_enabled() ) {
			$devices = BreakPointsManager::layout_devices();
			$aliases = array( 'tablet-portrait' => 'tablet', 'mobile-portrait' => 'mobile' );
			foreach ( $devices as $index => $device ) {
				$key = $aliases[ $device['id'] ] ?? $device['id'];
				$widths[ $key ] = isset( $devices[ $index + 1 ] ) ? $devices[ $index + 1 ]['maxWidth'] + 1 : 0;
			}
		}
		return $widths;
	}

	/** The same sparse, desktop-first view/group cascade used by the JS model. */
	private static function profiles( array $attrs ): array {
		$keys = array_keys( self::managedWidths() ) ?: self::DEFAULT_DEVICES;
		$profiles = array();
		$wider = array( 1, 1 );
		foreach ( $keys as $key ) {
			$wider = self::profile( $attrs, $key, $wider );
			$profiles[ $key ] = $wider;
		}
		return $profiles;
	}

	private static function size( $value, int $fallback ): int {
		return ( is_int( $value ) || is_float( $value ) ) && is_finite( $value )
			? (int) max( 1, min( 8, round( $value ) ) )
			: $fallback;
	}

	private static function singleSlide( array $attrs ): bool {
		return in_array( $attrs['effect'] ?? 'slide', array( 'fade', 'cube', 'flip', 'creative', 'cards' ), true );
	}

	private static function centered( array $attrs ): bool {
		return 'cards' === ( $attrs['effect'] ?? 'slide' ) || ( true === ( $attrs['centered'] ?? false ) && ! self::singleSlide( $attrs ) );
	}

	private static function profile( array $attrs, string $device, array $fallback ): array {
		if ( self::singleSlide( $attrs ) ) {
			return array( 1, 1 );
		}
		$profile = $attrs['layout'][ $device ] ?? array();
		$raw = $profile['view'] ?? null;
		$view = ( is_int( $raw ) || is_float( $raw ) ) && is_finite( $raw ) ? max( 1, min( 8, round( $raw * 10 ) / 10 ) ) : $fallback[0];
		return array( $view, self::size( $profile['group'] ?? null, $fallback[1] ) );
	}

	/** Matches canLoop() in the shared JS model. Verify both against the layout fixtures. */
	public static function canLoop( int $count, array $attrs, ?array $profiles = null ): bool {
		$centered = self::centered( $attrs );
		foreach ( $profiles ?? self::profiles( $attrs ) as list( $view, $group ) ) {
			$rounded = (int) ceil( $view );
			$visible = $centered && 0 === $rounded % 2 ? $rounded + 1 : $rounded;
			$buffer  = $centered ? (int) ceil( max( $group, ceil( $visible / 2 ) ) / $group ) * $group : $group;
			$required = 'cards' === ( $attrs['effect'] ?? 'slide' )
				? $visible + 2 * ( $buffer + ( false === ( $attrs['cardsRotate'] ?? true ) ? 2 : 3 ) )
				: max( $visible + $buffer, $view + $group + (int) $centered );
			if ( 0 !== $count % $group || $count < $required ) {
				return false;
			}
		}
		return true;
	}

	/** Centered and looped layouts can snap all the way to the end of the track. */
	private static function snapsToEnd( int $count, array $attrs, array $profiles ): bool {
		return $count > 0 && (
			self::centered( $attrs ) ||
			( 'loop' === ( $attrs['motion'] ?? 'loop' ) && self::canLoop( $count, $attrs, $profiles ) )
		);
	}

	private static function grid( int $count, array $profile, bool $snapsToEnd ): array {
		if ( $count < 1 ) {
			return array( 1, 0, 0 );
		}
		list( $view, $group ) = $profile;
		$last = $snapsToEnd ? $count - 1 : max( 0, round( ( $count - $view ) * 10 ) / 10 );
		if ( floor( $last ) == $last ) {
			$last = (int) $last;
		}
		$pages = $snapsToEnd ? floor( $last / $group ) : ceil( $last / $group );
		return array( $group, $last, (int) $pages + 1 );
	}

	/** Keep the narrowest grid as a fallback and supply responsive dot grids when needed. */
	public static function initialPages( int $count, array $attrs, int $dotLimit ): array {
		$profiles    = self::profiles( $attrs );
		$snapsToEnd  = self::snapsToEnd( $count, $attrs, $profiles );
		$grid        = self::grid( $count, end( $profiles ), $snapsToEnd );
		$initial     = array(
			'pages'     => $grid[2],
			'positions' => self::gridPositions( $grid, $dotLimit ),
		);
		$dotProfiles = array();
		$responsive  = false;
		if ( $dotLimit > 0 ) {
			foreach ( $profiles as $device => $profile ) {
				$deviceGrid = self::grid( $count, $profile, $snapsToEnd );
				$dotProfiles[ $device ] = array(
					'pages'     => $deviceGrid[2],
					'positions' => self::gridPositions( $deviceGrid, $dotLimit ),
				);
				$responsive = $responsive || $dotProfiles[ $device ] !== $initial;
			}
		}
		return $initial + array( 'dotProfiles' => $responsive ? $dotProfiles : array() );
	}

	/** Authored indices of the initial snaps, including a short final group. */
	private static function gridPositions( array $grid, int $limit ): array {
		list( $group, $last, $pages ) = $grid;
		$pages = min( $pages, $limit );
		$snaps = array();
		for ( $i = 0; $i < $pages; ++$i ) {
			$snaps[] = min( $i * $group, $last );
		}
		return $snaps;
	}
}

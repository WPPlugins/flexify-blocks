<?php
/**
 * Breakpoints Manager module for Flexify Blocks.
 *
 * @package FlexifyBlocks\Breakpoints
 */

namespace FlexifyBlocks\Breakpoints;

defined( 'ABSPATH' ) || exit;

/** Boots Breakpoints Manager only when the Editor Toolkit setting is enabled. */
final class Module {
	const OPTION_NAME = 'flbl_breakpoints_manager_enabled';

	/** Check whether the module is enabled. New installations keep the existing feature on. */
	public static function is_enabled(): bool {
		return (bool) get_option( self::OPTION_NAME, true );
	}

	/** Register the module's editor and REST integrations when enabled. */
	public static function boot(): void {
		if ( self::is_enabled() ) {
			new BreakPointsManager();
		}
	}
}

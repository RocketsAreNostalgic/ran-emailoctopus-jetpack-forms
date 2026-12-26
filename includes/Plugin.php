<?php
/**
 * RAN EmailOctopus for Jetpack Forms plugin coordinator.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

namespace RAN\EmailOctopusJetpackForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Starts each part of the plugin.
 */
final class Plugin {
	/**
	 * Save an empty set of profiles on first activation, and leave any existing settings alone.
	 *
	 * @return void
	 */
	public static function activate(): void {
		Settings::initialize_store();
	}

	/**
	 * Add every WordPress hook this plugin uses, for the pattern, the forms and the settings page.
	 *
	 * @return void
	 */
	public static function register(): void {
		Patterns::register();
		JetpackForms::register();
		Admin::register();
	}
}

<?php
/**
 * Constants that PHPStan needs but that are normally defined at runtime.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

define( 'RAN_EMAILOCTOPUS_JETPACK_FORMS_PLUGIN_DIR', dirname( __DIR__, 2 ) . '/' );
define( 'RAN_EMAILOCTOPUS_JETPACK_FORMS_PLUGIN_URL', 'https://example.invalid/emailoctopus/' );
define( 'MINUTE_IN_SECONDS', 60 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress defines this constant.

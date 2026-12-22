<?php
/** Analysis-only plugin paths and WordPress duration constant. */

define( 'RAN_EMAILOCTOPUS_JETPACK_FORMS_PLUGIN_DIR', dirname( __DIR__, 2 ) . '/' );
define( 'RAN_EMAILOCTOPUS_JETPACK_FORMS_PLUGIN_URL', 'https://example.invalid/emailoctopus/' );
define( 'MINUTE_IN_SECONDS', 60 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress defines this constant.

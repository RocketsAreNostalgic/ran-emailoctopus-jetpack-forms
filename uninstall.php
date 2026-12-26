<?php
/**
 * Remove everything this plugin saved, on every site of a network.
 *
 * WordPress runs this once when the plugin is deleted, so a network needs every
 * site cleared here. The EmailOctopus API key belongs to the official
 * EmailOctopus plugin and stays in place. Transients are left to expire, which
 * takes 30 minutes at most.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove the profiles, the write lock, the saved EmailOctopus names and the
 * results kept on form submissions from the current site.
 *
 * @return void
 */
$ran_emailoctopus_jetpack_forms_clear_site = static function (): void {
	delete_option( 'ran_emailoctopus_jetpack_forms_settings' );
	delete_option( 'ran_emailoctopus_jetpack_forms_settings_lock' );
	delete_option( 'ran_emailoctopus_jetpack_forms_emailoctopus_names' );
	delete_post_meta_by_key( '_ran_emailoctopus_subscription_status' );
	delete_post_meta_by_key( '_ran_emailoctopus_subscription_error' );
};

if ( is_multisite() ) {
	$ran_emailoctopus_jetpack_forms_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $ran_emailoctopus_jetpack_forms_site_ids as $ran_emailoctopus_jetpack_forms_site_id ) {
		switch_to_blog( $ran_emailoctopus_jetpack_forms_site_id );
		$ran_emailoctopus_jetpack_forms_clear_site();
		restore_current_blog();
	}
} else {
	$ran_emailoctopus_jetpack_forms_clear_site();
}

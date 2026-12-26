<?php
/**
 * Integration coverage for removing saved data when the plugin is deleted.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

use RAN\EmailOctopusJetpackForms\EmailOctopusApi;
use RAN\EmailOctopusJetpackForms\OptionMutex;
use RAN\EmailOctopusJetpackForms\Settings;

/**
 * Verify that uninstalling clears this plugin's data and nothing else.
 */
class RAN_EmailOctopus_Jetpack_Forms_Uninstall_Test extends WP_UnitTestCase {
	/**
	 * The current site loses this plugin's data but keeps the EmailOctopus key and the submission.
	 *
	 * @return void
	 */
	public function test_uninstall_removes_only_this_plugins_data() {
		$post_id = $this->save_site_data();
		update_post_meta( $post_id, 'unrelated', 'kept' );

		$this->run_uninstall();

		$this->assert_site_is_clear( $post_id );
		$this->assertSame( 'kept', get_post_meta( $post_id, 'unrelated', true ) );
	}

	/**
	 * Every site on a network is cleared.
	 *
	 * @return void
	 */
	public function test_uninstall_clears_every_site() {
		$this->skipWithoutMultisite();

		$original_site_id = get_current_blog_id();
		$post_ids         = array();

		foreach ( array( $original_site_id, self::factory()->blog->create(), self::factory()->blog->create() ) as $site_id ) {
			switch_to_blog( $site_id );
			$post_ids[ $site_id ] = $this->save_site_data();
			restore_current_blog();
		}

		$this->run_uninstall();
		$this->assertSame( $original_site_id, get_current_blog_id() );

		foreach ( $post_ids as $site_id => $post_id ) {
			switch_to_blog( $site_id );
			$this->assert_site_is_clear( $post_id );
			restore_current_blog();
		}
	}

	/**
	 * Save everything the plugin keeps on the current site, plus the key it only reads.
	 *
	 * @return int Submission post ID.
	 */
	private function save_site_data() {
		$post_id = self::factory()->post->create();

		Settings::initialize_store();
		$this->assertIsString( ( new OptionMutex( Settings::LOCK_OPTION_NAME ) )->acquire() );
		update_post_meta( $post_id, '_ran_emailoctopus_subscription_status', 'failed' );
		update_post_meta( $post_id, '_ran_emailoctopus_subscription_error', array( 'code' => 'example' ) );
		update_option( EmailOctopusApi::NAMES_OPTION, array( 'form-one' => 'Website signup' ) );
		update_option( 'emailoctopus_api_key', 'example-key' );

		return $post_id;
	}

	/**
	 * Check that only the EmailOctopus key and the submission are left on the current site.
	 *
	 * @param int $post_id Submission post ID.
	 * @return void
	 */
	private function assert_site_is_clear( $post_id ) {
		$this->assertFalse( get_option( Settings::OPTION_NAME ) );
		$this->assertFalse( get_option( Settings::LOCK_OPTION_NAME ) );
		$this->assertFalse( get_option( EmailOctopusApi::NAMES_OPTION ) );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_ran_emailoctopus_subscription_status' ) );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_ran_emailoctopus_subscription_error' ) );
		$this->assertSame( 'example-key', get_option( 'emailoctopus_api_key' ) );
		$this->assertNotNull( get_post( $post_id ) );
	}

	/**
	 * Load the uninstall file the way WordPress does.
	 *
	 * @return void
	 */
	private function run_uninstall() {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'ran-emailoctopus-jetpack-forms/ran-emailoctopus-jetpack-forms.php' );
		}

		include dirname( __DIR__ ) . '/uninstall.php';
	}
}

<?php
/**
 * Profile administration workflow coverage.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

use RAN\EmailOctopusJetpackForms\Admin;
use RAN\EmailOctopusJetpackForms\EmailOctopusApi;
use RAN\EmailOctopusJetpackForms\Settings;

/**
 * Prove server-rendered profile edits remain isolated and conflict safe.
 */
class RAN_EmailOctopus_Jetpack_Forms_Profile_Admin_Workflows_Test extends WP_UnitTestCase {
	/**
	 * Administrator who makes each change.
	 *
	 * @var int
	 */
	private $admin_id;

	/**
	 * Addresses the page tried to redirect to.
	 *
	 * @var array<int,string>
	 */
	private $redirects = array();

	/**
	 * Reset settings, request and user state.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		wp_dequeue_style( Admin::SHELL_STYLE_HANDLE );
		wp_deregister_style( Admin::SHELL_STYLE_HANDLE );
		wp_dequeue_style( Admin::ADMIN_STYLE_HANDLE );
		wp_deregister_style( Admin::ADMIN_STYLE_HANDLE );
		delete_option( Settings::OPTION_NAME );
		delete_option( Settings::LOCK_OPTION_NAME );
		delete_option( 'emailoctopus_api_key' );
		delete_option( EmailOctopusApi::NAMES_OPTION );
		Settings::set_uuid_factory();
		$_GET            = array();
		$_POST           = array();
		$_REQUEST        = array();
		$this->redirects = array();
		$this->admin_id  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin_id );
		add_filter( 'wp_redirect', array( $this, 'capture_redirect' ) );
	}

	/**
	 * Reset globals and filters.
	 *
	 * @return void
	 */
	public function tear_down() {
		wp_dequeue_style( Admin::SHELL_STYLE_HANDLE );
		wp_deregister_style( Admin::SHELL_STYLE_HANDLE );
		wp_dequeue_style( Admin::ADMIN_STYLE_HANDLE );
		wp_deregister_style( Admin::ADMIN_STYLE_HANDLE );
		remove_filter( 'wp_redirect', array( $this, 'capture_redirect' ) );
		Settings::set_uuid_factory();
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	/**
	 * Capture redirects without following them.
	 *
	 * @param string $location Redirect address.
	 * @return bool Always false, which stops the redirect.
	 */
	public function capture_redirect( $location ) {
		$this->redirects[] = $location;
		return false;
	}

	/**
	 * A create POST establishes only the submitted stage-one values.
	 *
	 * @return void
	 */
	public function test_create_handler_builds_one_incomplete_profile() {
		$form_id = $this->create_saved_form();
		$this->use_uuid_sequence( array( '10000000-0000-4000-8000-000000000001' ) );
		$_POST    = array(
			'_wpnonce' => wp_create_nonce( 'ran_emailoctopus_jetpack_forms_create_profile' ),
			'profile'  => array(
				'label'             => 'Newsletter',
				'form_ids'          => array( $form_id ),
				'destination_value' => 'list:list-one',
			),
		);
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Test request mirrors the nonce-protected POST.

		Admin::create_profile();

		$profile = Settings::get_profile( '10000000-0000-4000-8000-000000000001' );
		$this->assertSame( 'Newsletter', $profile['label'] );
		$this->assertSame( array( $form_id ), $profile['form_ids'] );
		$this->assertSame(
			array(
				'type' => 'list',
				'id'   => 'list-one',
			),
			$profile['destination']
		);
		$this->assertSame( '', $profile['email_source'] );
		$this->assertStringContainsString( 'notice=created', end( $this->redirects ) );
	}

	/**
	 * Stage one preserves every behaviour value already saved in the profile.
	 *
	 * @return void
	 */
	public function test_identity_handler_preserves_behaviour_section() {
		$form_id    = $this->create_saved_form();
		$success_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
		$profile_id = $this->create_profile( 'Original', array( $form_id ) );
		$revision   = Settings::update_profile_stage_two(
			$profile_id,
			1,
			array(
				'email_source'    => 'email',
				'consent_source'  => 'consent',
				'field_map'       => array(
					'FirstName' => array(
						'source'    => 'name',
						'transform' => 'first_word',
					),
				),
				'success_page_id' => $success_id,
				'messages'        => $this->messages( 'kept' ),
			)
		);
		$_POST      = array(
			'_wpnonce'         => wp_create_nonce( 'ran_emailoctopus_jetpack_forms_save_identity_' . $profile_id ),
			'profile_id'       => $profile_id,
			'profile_revision' => $revision,
			'profile'          => array(
				'label'             => 'Renamed',
				'form_ids'          => array( $form_id ),
				'destination_value' => 'form:form-two',
			),
		);
		$_REQUEST   = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Test request mirrors the nonce-protected POST.

		Admin::save_profile_identity();
		$profile = Settings::get_profile( $profile_id );

		$this->assertSame( 'Renamed', $profile['label'] );
		$this->assertSame( 'email', $profile['email_source'] );
		$this->assertSame(
			array(
				'FirstName' => array(
					'source'    => 'name',
					'transform' => 'first_word',
				),
			),
			$profile['field_map']
		);
		$this->assertSame( $success_id, $profile['success_page_id'] );
		$this->assertSame( $this->messages( 'kept' ), $profile['messages'] );
	}

	/**
	 * A stale same-profile tab writes nothing and preserves submitted editor values.
	 *
	 * @return void
	 */
	public function test_stale_identity_handler_rejects_entire_save_and_retains_input() {
		$form_id    = $this->create_saved_form();
		$profile_id = $this->create_profile( 'Current', array( $form_id ) );
		Settings::update_profile_stage_one(
			$profile_id,
			1,
			array(
				'label'       => 'Newer',
				'form_ids'    => array( $form_id ),
				'destination' => array(
					'type' => 'list',
					'id'   => 'newer',
				),
			)
		);
		$_POST    = array(
			'_wpnonce'         => wp_create_nonce( 'ran_emailoctopus_jetpack_forms_save_identity_' . $profile_id ),
			'profile_id'       => $profile_id,
			'profile_revision' => 1,
			'profile'          => array(
				'label'             => 'Stale typed value',
				'form_ids'          => array( $form_id ),
				'destination_value' => 'list:stale',
			),
		);
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Test request mirrors the nonce-protected POST.

		Admin::save_profile_identity();
		$this->assertSame( 'Newer', Settings::get_profile( $profile_id )['label'] );
		$redirect = end( $this->redirects );
		$this->assertStringContainsString( 'notice=error', $redirect );
		parse_str( (string) wp_parse_url( $redirect, PHP_URL_QUERY ), $query );
		$_GET = $query;
		ob_start();
		Admin::render_page();
		$markup = ob_get_clean();
		$this->assertStringContainsString( 'value="Stale typed value"', $markup );
		$this->assertArrayNotHasKey( 'message', $query );
		$this->assertStringContainsString( 'This profile changed after the editor was opened.', $markup );
	}

	/**
	 * Duplicate assignments are rejected without mutating either profile.
	 *
	 * @return void
	 */
	public function test_duplicate_form_assignment_is_rejected_without_mutation() {
		$form_id  = $this->create_saved_form();
		$first    = $this->create_profile( 'First', array( $form_id ) );
		$second   = $this->create_profile( 'Second', array() );
		$before   = Settings::get_store();
		$_POST    = array(
			'_wpnonce'         => wp_create_nonce( 'ran_emailoctopus_jetpack_forms_save_identity_' . $second ),
			'profile_id'       => $second,
			'profile_revision' => 1,
			'profile'          => array(
				'label'             => 'Second',
				'form_ids'          => array( $form_id ),
				'destination_value' => '',
			),
		);
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Test request mirrors the nonce-protected POST.

		Admin::save_profile_identity();
		$this->assertSame( $before, Settings::get_store() );
		$this->assertSame( array( $form_id ), Settings::get_profile( $first )['form_ids'] );
		$this->assertStringContainsString(
			sprintf( 'Saved form #%d is already assigned to “First”.', $form_id ),
			$this->render_redirect( end( $this->redirects ) )
		);
	}

	/**
	 * Text added to the address never appears in the error notice.
	 *
	 * @return void
	 */
	public function test_error_notice_ignores_text_in_the_address() {
		$address = array(
			'page'    => Admin::PAGE_SLUG,
			'tab'     => 'settings',
			'notice'  => 'error',
			'message' => 'Call this number now',
		);

		foreach ( array( '', 'not-a-token', str_repeat( 'a', 32 ) ) as $state ) {
			$markup = $this->render_redirect( add_query_arg( array_merge( $address, array( 'state' => $state ) ), admin_url( 'options-general.php' ) ) );
			$this->assertStringNotContainsString( 'Call this number now', $markup );
			$this->assertStringContainsString( '<div class="notice notice-error inline"><p>The change was not saved.', $markup, 'WordPress moves notices without the inline class above the header.' );
		}
	}

	/**
	 * Success messages stay below the header with the page they belong to.
	 *
	 * @return void
	 */
	public function test_success_notice_is_inline() {
		$markup = $this->render_view( array( 'notice' => 'deleted' ) );
		$this->assertStringContainsString( '<div class="notice notice-success is-dismissible inline"><p>Profile deleted.', $markup );
	}

	/**
	 * One administrator's saved error message is not shown to another.
	 *
	 * @return void
	 */
	public function test_error_message_belongs_to_the_user_who_caused_it() {
		$_POST    = array(
			'_wpnonce' => wp_create_nonce( 'ran_emailoctopus_jetpack_forms_create_profile' ),
			'profile'  => array( 'label' => '' ),
		);
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Test request mirrors the nonce-protected POST.
		Admin::create_profile();
		$redirect = end( $this->redirects );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertStringNotContainsString( 'Enter a profile name before saving.', $this->render_redirect( $redirect ) );

		wp_set_current_user( $this->admin_id );
		$this->assertStringContainsString( 'Enter a profile name before saving.', $this->render_redirect( $redirect ) );
	}

	/**
	 * The index is local-only and never requests EmailOctopus resources.
	 *
	 * @return void
	 */
	public function test_index_performs_no_remote_calls_and_uses_admin_post_forms() {
		$this->create_profile( 'Index profile', array( $this->create_saved_form() ) );
		$request_count = 0;
		$http_mock     = static function () use ( &$request_count ) {
			++$request_count;
			return new WP_Error( 'unexpected', 'The index must not call HTTP.' );
		};
		add_filter( 'pre_http_request', $http_mock );
		$_GET = array(
			'page' => Admin::PAGE_SLUG,
			'tab'  => 'settings',
		);
		ob_start();
		Admin::render_page();
		$markup = ob_get_clean();
		remove_filter( 'pre_http_request', $http_mock );

		$this->assertSame( 0, $request_count );
		$this->assertStringContainsString( 'Index profile', $markup );
		$this->assertStringContainsString( 'admin-post.php', $markup );
		$this->assertStringNotContainsString( 'action="options.php"', $markup );
	}

	/**
	 * The index names forms and destinations, using names seen when a profile was opened.
	 *
	 * @return void
	 */
	public function test_index_shows_names_learned_from_earlier_responses() {
		$form_id  = $this->create_saved_form( 'Newsletter signup' );
		$gone_id  = $this->create_saved_form( 'Old signup' );
		$trash_id = $this->create_saved_form( 'Trashed signup' );
		$id       = $this->create_profile( 'Form profile', array( $form_id, $gone_id, $trash_id ), 'form', 'form-one' );
		$this->create_profile( 'List profile', array(), 'list', 'list-one' );
		wp_delete_post( $gone_id, true );
		wp_trash_post( $trash_id );

		$markup = $this->render_view( array() );
		$this->assertStringContainsString( 'Newsletter signup (#' . $form_id . '), Unavailable form (#' . $gone_id . '), Unavailable form (#' . $trash_id . ')</td>', $markup );
		$this->assertStringContainsString( '<td>Form: form-one</td>', $markup );
		$this->assertStringContainsString( '<td>List: list-one</td>', $markup );

		update_option( 'emailoctopus_api_key', 'test-api-key' );
		$names     = array(
			'form' => 'Website signup',
			'list' => 'Weekly <b>news</b>',
		);
		$http_mock = static function ( $preempt, $args, $url ) use ( &$names ) {
			unset( $preempt, $args );
			$form = array(
				'id'      => 'form-one',
				'name'    => $names['form'],
				'list_id' => 'list-one',
			);
			$list = array(
				'id'     => 'list-one',
				'name'   => $names['list'],
				'fields' => array(),
			);
			$body = false !== strpos( $url, '/lists/' ) ? $list : ( false !== strpos( $url, '/forms/' ) ? $form : array( 'data' => array( $form ) ) );

			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( $body ),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
			);
		};
		add_filter( 'pre_http_request', $http_mock, 10, 3 );
		$this->render_view(
			array(
				'view'       => 'edit',
				'profile_id' => $id,
			)
		);
		remove_filter( 'pre_http_request', $http_mock, 10 );

		$markup = $this->render_view( array() );
		$this->assertStringContainsString( '<td>Form: Website signup</td>', $markup );
		$this->assertStringContainsString( '<td>List: Weekly news</td>', $markup );

		$names['form'] = '';
		$names['list'] = 'Monthly news';
		add_filter( 'pre_http_request', $http_mock, 10, 3 );
		$this->clear_response_cache();
		EmailOctopusApi::get_form( 'form-one' );
		EmailOctopusApi::get_list( 'list-one' );
		remove_filter( 'pre_http_request', $http_mock, 10 );

		$markup = $this->render_view( array() );
		$this->assertStringContainsString( '<td>Form: form-one</td>', $markup );
		$this->assertStringContainsString( '<td>List: Monthly news</td>', $markup );
	}

	/**
	 * Every existing server-routed view remains inside the Settings shell tab.
	 *
	 * @return void
	 */
	public function test_settings_views_render_one_shared_shell_heading() {
		$profile_id = $this->create_profile( 'Shell profile', array() );
		$views      = array(
			array(),
			array( 'view' => 'create' ),
			array(
				'view'       => 'edit',
				'profile_id' => $profile_id,
			),
			array(
				'view'       => 'delete',
				'profile_id' => $profile_id,
			),
			array(
				'view'       => 'health',
				'profile_id' => $profile_id,
			),
		);

		foreach ( $views as $view ) {
			$_GET = array_merge(
				array(
					'page' => Admin::PAGE_SLUG,
					'tab'  => 'settings',
				),
				$view
			);
			ob_start();
			Admin::render_page();
			$markup = (string) ob_get_clean();

			$this->assertSame( 1, substr_count( $markup, '<h1 ' ) );
			$this->assertSame( 1, substr_count( $markup, 'aria-current="page"' ) );
			$this->assertStringContainsString( 'RAN EmailOctopus for Jetpack Forms', $markup );
			$this->assertStringContainsString( 'ran-admin-shell--inverse', $markup );
			$this->assertSame( 1, substr_count( $markup, 'wp-header-end' ) );
			$this->assertLessThan( strpos( $markup, 'class="ran-admin-shell ' ), strpos( $markup, 'wp-header-end' ) );
			$this->assertStringContainsString( 'assets/ran-emailoctopus-mark.svg', $markup );
			$this->assertStringContainsString( '>Settings</a>', $markup );
			$this->assertStringContainsString( '>Overview</a>', $markup );
			$overview_position = strpos( $markup, '>Overview</a>' );
			$settings_position = strpos( $markup, '>Settings</a>' );
			$this->assertNotFalse( $overview_position );
			$this->assertNotFalse( $settings_position );
			$this->assertLessThan( $settings_position, $overview_position );
			$this->assertStringContainsString( 'Copyright © ' . wp_date( 'Y' ), $markup );
			$this->assertStringContainsString( 'href="https://github.com/RocketsAreNostalgic"', $markup );
			$this->assertStringContainsString( '>Rockets Are Nostalgic</a>', $markup );
			$this->assertStringNotContainsString( 'ran-admin-shell__background', $markup );
			$this->assertStringNotContainsString( 'ran-admin-shell__actions', $markup );
			$this->assertStringNotContainsString( '<style>', $markup );
			$this->assertLessThan( strpos( $markup, '<div class="wrap' ), strpos( $markup, 'class="ran-admin-shell' ) );
		}
	}

	/**
	 * Overview is the local, read-only landing page and owns product documentation links.
	 *
	 * @return void
	 */
	public function test_overview_is_the_default_landing_page_and_omits_profile_controls() {
		$request_count = 0;
		$http_mock     = static function () use ( &$request_count ) {
			++$request_count;
			return new WP_Error( 'unexpected', 'The overview must not call HTTP.' );
		};
		add_filter( 'pre_http_request', $http_mock );
		$_GET = array( 'page' => Admin::PAGE_SLUG );

		ob_start();
		Admin::render_page();
		$markup = (string) ob_get_clean();
		remove_filter( 'pre_http_request', $http_mock );

		$this->assertSame( 0, $request_count );
		$this->assertSame( 1, substr_count( $markup, '<h1 ' ) );
		$this->assertSame( 1, substr_count( $markup, 'aria-current="page"' ) );
		$this->assertStringContainsString( 'EmailOctopus subscriptions for Jetpack Forms', $markup );
		$this->assertStringContainsString( 'assets/emailoctopus-logo.svg', $markup );
		$this->assertStringContainsString( 'assets/jetpack-logo.svg', $markup );
		$this->assertStringContainsString( '>EmailOctopus</span>', $markup );
		$this->assertStringContainsString( 'https://jetpack.com/forms/', $markup );
		$this->assertStringContainsString( 'https://help.emailoctopus.com/article/92-integrating-with-wordpress', $markup );
		$this->assertStringContainsString( 'https://github.com/RocketsAreNostalgic/ran-emailoctopus-jetpack-forms/issues', $markup );
		$this->assertStringNotContainsString( 'ran_emailoctopus_jetpack_forms_create_profile', $markup );
		$this->assertStringNotContainsString( 'ran_emailoctopus_jetpack_forms_run_health_check', $markup );
	}

	/**
	 * The plugin-list Settings action opens the Settings tab, not the Overview landing page.
	 *
	 * @return void
	 */
	public function test_plugin_list_settings_action_opens_settings_tab() {
		$links = Admin::plugin_action_links( array() );

		$this->assertCount( 1, $links );
		$this->assertStringContainsString( 'tab=settings', $links[0] );
		$this->assertStringContainsString( '>Settings</a>', $links[0] );
	}

	/**
	 * Shell and consumer CSS enqueue together only on the exact plugin screen.
	 *
	 * @return void
	 */
	public function test_admin_styles_enqueue_only_on_exact_settings_screen() {
		Admin::enqueue_assets( 'dashboard' );
		$this->assertFalse( wp_style_is( Admin::SHELL_STYLE_HANDLE, 'enqueued' ) );
		$this->assertFalse( wp_style_is( Admin::ADMIN_STYLE_HANDLE, 'enqueued' ) );

		Admin::enqueue_assets( 'settings_page_' . Admin::PAGE_SLUG );
		$this->assertTrue( wp_style_is( Admin::SHELL_STYLE_HANDLE, 'enqueued' ) );
		$this->assertTrue( wp_style_is( Admin::ADMIN_STYLE_HANDLE, 'enqueued' ) );

		$styles = wp_styles();
		$this->assertSame( array( Admin::SHELL_STYLE_HANDLE ), $styles->registered[ Admin::ADMIN_STYLE_HANDLE ]->deps );
	}

	/**
	 * Unknown tabs normalize to the Overview landing tab.
	 *
	 * @return void
	 */
	public function test_unknown_tab_falls_back_to_overview() {
		$_GET = array(
			'page' => Admin::PAGE_SLUG,
			'tab'  => 'unknown',
			'view' => 'create',
		);

		ob_start();
		Admin::render_page();
		$markup = (string) ob_get_clean();

		$this->assertStringNotContainsString( 'Create integration profile', $markup );
		$this->assertStringContainsString( 'EmailOctopus subscriptions for Jetpack Forms', $markup );
		$this->assertSame( 1, substr_count( $markup, 'aria-current="page"' ) );
	}

	/**
	 * Legacy server-side settings views remain routable when their tab parameter is absent.
	 *
	 * @return void
	 */
	public function test_legacy_settings_views_without_tab_remain_in_settings() {
		$profile_id = $this->create_profile( 'Legacy route profile', array() );
		$views      = array(
			array( 'view' => 'create' ),
			array(
				'view'       => 'edit',
				'profile_id' => $profile_id,
			),
			array(
				'view'       => 'delete',
				'profile_id' => $profile_id,
			),
			array(
				'view'       => 'health',
				'profile_id' => $profile_id,
			),
		);

		foreach ( $views as $view ) {
			$_GET = array_merge( array( 'page' => Admin::PAGE_SLUG ), $view );
			ob_start();
			Admin::render_page();
			$markup = (string) ob_get_clean();

			$this->assertStringNotContainsString( 'EmailOctopus subscriptions for Jetpack Forms', $markup );
			$this->assertStringContainsString( 'aria-current="page">Settings</a>', $markup );
		}
	}

	/**
	 * A missing tab only maps recognized legacy settings views away from Overview.
	 *
	 * @return void
	 */
	public function test_bare_and_unknown_views_without_tab_land_on_overview() {
		foreach ( array( array(), array( 'view' => 'unknown' ) ) as $view ) {
			$_GET = array_merge( array( 'page' => Admin::PAGE_SLUG ), $view );
			ob_start();
			Admin::render_page();
			$markup = (string) ob_get_clean();

			$this->assertStringContainsString( 'EmailOctopus subscriptions for Jetpack Forms', $markup );
			$this->assertStringContainsString( 'aria-current="page">Overview</a>', $markup );
		}
	}

	/**
	 * An explicit Overview tab remains the landing page even with a legacy settings view.
	 *
	 * @return void
	 */
	public function test_explicit_overview_tab_overrides_legacy_settings_view() {
		$_GET = array(
			'page' => Admin::PAGE_SLUG,
			'tab'  => 'overview',
			'view' => 'create',
		);
		ob_start();
		Admin::render_page();
		$markup = (string) ob_get_clean();

		$this->assertStringContainsString( 'EmailOctopus subscriptions for Jetpack Forms', $markup );
		$this->assertStringContainsString( 'aria-current="page">Overview</a>', $markup );
		$this->assertStringNotContainsString( 'Create integration profile', $markup );
	}

	/**
	 * Create and edit views provide a route back to the integrations index.
	 *
	 * @return void
	 */
	public function test_identity_editor_links_back_to_integrations_index() {
		$profile_id = $this->create_profile( 'Existing profile', array() );
		$expected   = esc_url(
			add_query_arg(
				array(
					'page' => Admin::PAGE_SLUG,
					'tab'  => 'settings',
				),
				admin_url( 'options-general.php' )
			)
		);
		$views      = array(
			array( 'view' => 'create' ),
			array(
				'view'       => 'edit',
				'profile_id' => $profile_id,
			),
		);

		foreach ( $views as $view ) {
			$_GET = array_merge(
				array(
					'page' => Admin::PAGE_SLUG,
					'tab'  => 'settings',
				),
				$view
			);
			ob_start();
			Admin::render_page();
			$markup = ob_get_clean();

			$this->assertStringContainsString( '<a href="' . $expected . '">Back to integrations</a>', $markup );
			$this->assertSame( 1, substr_count( $markup, '>Back to integrations</a>' ) );
		}
	}

	/**
	 * The delete confirmation renders from the current profile configuration.
	 *
	 * @return void
	 */
	public function test_delete_confirmation_renders_profile_summary() {
		$form_id = $this->create_saved_form();
		$id      = $this->create_profile( 'Delete me', array( $form_id ), 'form', 'form-to-delete' );
		$_GET    = array(
			'page'       => Admin::PAGE_SLUG,
			'tab'        => 'settings',
			'view'       => 'delete',
			'profile_id' => $id,
		);
		ob_start();
		Admin::render_page();
		$markup = ob_get_clean();

		$this->assertStringContainsString( 'Delete integration profile', $markup );
		$this->assertStringContainsString( 'Delete me', $markup );
		$this->assertStringContainsString( 'Saved form (#' . $form_id . ')', $markup );
		$this->assertStringContainsString( 'Form: form-to-delete', $markup );
		$this->assertStringContainsString( 'ran_emailoctopus_jetpack_forms_delete_profile', $markup );
	}

	/**
	 * Assigned and unavailable form rows remain explicit and removable.
	 *
	 * @return void
	 */
	public function test_identity_editor_disables_foreign_forms_and_shows_unavailable_selection() {
		$owned_form = $this->create_saved_form( 'Owned form' );
		$this->create_profile( 'Owner', array( $owned_form ) );
		$editing = $this->create_profile( 'Editing', array( 999999 ) );
		$_GET    = array(
			'page'       => Admin::PAGE_SLUG,
			'tab'        => 'settings',
			'view'       => 'edit',
			'profile_id' => $editing,
		);
		ob_start();
		Admin::render_page();
		$markup = ob_get_clean();

		$this->assertMatchesRegularExpression( '/value="' . $owned_form . '"[^>]*disabled/', $markup );
		$this->assertStringContainsString( 'assigned to Owner', $markup );
		$this->assertStringContainsString( 'Unavailable selected form #999999', $markup );
	}

	/**
	 * Saved-form choices identify the current page and draft post placements.
	 *
	 * @return void
	 */
	public function test_identity_editor_shows_saved_form_placement_context() {
		$form_id        = $this->create_saved_form( 'Contact form' );
		$unused_form_id = $this->create_saved_form( 'Unused form' );
		$reference      = '<!-- wp:group --><div><!-- wp:jetpack/contact-form {"ref":' . $form_id . '} /--></div><!-- /wp:group -->';
		self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Contact Us',
				'post_content' => $reference,
			)
		);
		self::factory()->post->create(
			array(
				'post_type'    => 'post',
				'post_status'  => 'draft',
				'post_title'   => 'Newsletter draft',
				'post_content' => '[contact-form ref="' . $form_id . '"]',
			)
		);
		$_GET = array(
			'page' => Admin::PAGE_SLUG,
			'tab'  => 'settings',
			'view' => 'create',
		);

		ob_start();
		Admin::render_page();
		$markup = ob_get_clean();

		$this->assertStringContainsString( 'Used on:', $markup );
		$this->assertStringContainsString( 'Contact Us (Page, Published)', $markup );
		$this->assertStringContainsString( 'Newsletter draft (Post, Draft)', $markup );
		$this->assertStringContainsString( 'value="' . $unused_form_id . '"', $markup );
		$this->assertStringContainsString( 'not currently used in published, scheduled, private, pending, or draft content.', $markup );
	}

	/**
	 * Step-two source choices use only the persisted common field intersection.
	 *
	 * @return void
	 */
	public function test_behaviour_editor_uses_persisted_common_fields() {
		$first  = $this->create_saved_form( 'First', true );
		$second = $this->create_saved_form( 'Second', false );
		$id     = $this->create_profile( 'Shared', array( $first, $second ) );
		Settings::update_profile_stage_two(
			$id,
			1,
			array(
				'field_map' => array(
					'FirstName' => array(
						'source'    => 'name',
						'transform' => 'as_is',
					),
				),
				'messages'  => $this->messages( 'shared' ),
			)
		);
		$_GET = array(
			'page'       => Admin::PAGE_SLUG,
			'tab'        => 'settings',
			'view'       => 'edit',
			'profile_id' => $id,
		);
		ob_start();
		Admin::render_page();
		$markup = ob_get_clean();

		$this->assertStringContainsString( 'value="email"', $markup );
		$this->assertStringContainsString( 'value="consent"', $markup );
		$this->assertStringContainsString( 'value="name"', $markup );
		$this->assertStringNotContainsString( 'value="extra"', $markup );
	}

	/**
	 * A form or list without a name in EmailOctopus is still labelled.
	 *
	 * @return void
	 */
	public function test_unnamed_destinations_are_labelled_untitled() {
		$id = $this->create_profile( 'Unnamed destination', array( $this->create_saved_form() ) );
		update_option( 'emailoctopus_api_key', 'test-api-key' );
		$http_mock = static function ( $preempt, $args, $url ) {
			unset( $preempt, $args );
			$body = false !== strpos( $url, '/lists/' )
				? array( 'name' => '' )
				: array(
					'data' => array(
						array(
							'id'      => 'form-one',
							'name'    => '',
							'list_id' => 'list-one',
						),
					),
				);

			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( $body ),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
			);
		};
		add_filter( 'pre_http_request', $http_mock, 10, 3 );
		$_GET = array(
			'page'       => Admin::PAGE_SLUG,
			'tab'        => 'settings',
			'view'       => 'edit',
			'profile_id' => $id,
		);
		ob_start();
		Admin::render_page();
		$markup = ob_get_clean();
		remove_filter( 'pre_http_request', $http_mock, 10 );

		$this->assertStringContainsString( 'Form: Untitled (form-one)', $markup );
		$this->assertStringContainsString( 'List: Untitled (list-one)', $markup );
	}

	/**
	 * Provider failure keeps stored destination and mapping controls visible.
	 *
	 * @return void
	 */
	public function test_remote_failure_preserves_stored_destination_and_mapping_markup() {
		$form_id = $this->create_saved_form();
		$id      = $this->create_profile( 'Remote failure', array( $form_id ), 'form', 'stored-form' );
		Settings::update_profile_stage_two(
			$id,
			1,
			array(
				'email_source'    => 'email',
				'consent_source'  => 'consent',
				'field_map'       => array(
					'FirstName' => array(
						'source'    => 'name',
						'transform' => 'first_word',
					),
				),
				'success_page_id' => 0,
				'messages'        => $this->messages( 'message' ),
			)
		);
		$_GET = array(
			'page'       => Admin::PAGE_SLUG,
			'tab'        => 'settings',
			'view'       => 'edit',
			'profile_id' => $id,
		);
		ob_start();
		Admin::render_page();
		$markup = ob_get_clean();

		$this->assertMatchesRegularExpression( '/<option[^>]*value="form:stored-form"[^>]*selected|<option[^>]*selected[^>]*value="form:stored-form"/', $markup );
		$this->assertStringContainsString( 'profile[field_map][FirstName][source]', $markup );
		$this->assertMatchesRegularExpression( '/<option[^>]*value="name"[^>]*selected|<option[^>]*selected[^>]*value="name"/', $markup );
	}

	/**
	 * Delete requires the exact current profile revision.
	 *
	 * @return void
	 */
	public function test_stale_delete_writes_nothing() {
		$id = $this->create_profile( 'Delete me', array() );
		Settings::update_profile_stage_one(
			$id,
			1,
			array(
				'label'       => 'Updated',
				'form_ids'    => array(),
				'destination' => array(
					'type' => '',
					'id'   => '',
				),
			)
		);
		$_POST    = array(
			'_wpnonce'         => wp_create_nonce( 'ran_emailoctopus_jetpack_forms_delete_profile_' . $id ),
			'profile_id'       => $id,
			'profile_revision' => 1,
		);
		$_REQUEST = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Test request mirrors the nonce-protected POST.
		Admin::delete_profile();
		$this->assertNotNull( Settings::get_profile( $id ) );
		$this->assertStringContainsString( 'notice=error', end( $this->redirects ) );
		$this->assertStringContainsString( 'This profile changed after the editor was opened.', $this->render_redirect( end( $this->redirects ) ) );
	}

	/**
	 * Non-administrators cannot render the integration editor.
	 *
	 * @return void
	 */
	public function test_page_requires_manage_options() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->expectException( WPDieException::class );
		Admin::render_page();
	}

	/**
	 * Render the settings page at a redirected address.
	 *
	 * @param string $redirect Redirect address.
	 * @return string Page markup.
	 */
	private function render_redirect( $redirect ) {
		parse_str( (string) wp_parse_url( $redirect, PHP_URL_QUERY ), $query );
		$_GET = $query;
		ob_start();
		Admin::render_page();
		return ob_get_clean();
	}

	/**
	 * Render one Settings view.
	 *
	 * @param array<string,string> $query Query arguments, such as the view.
	 * @return string Page markup.
	 */
	private function render_view( $query ) {
		$_GET = array_merge(
			array(
				'page' => Admin::PAGE_SLUG,
				'tab'  => 'settings',
			),
			$query
		);
		ob_start();
		Admin::render_page();
		return (string) ob_get_clean();
	}

	/**
	 * Expire the one-minute EmailOctopus response cache.
	 *
	 * @return void
	 */
	private function clear_response_cache() {
		foreach ( array( '/forms/form-one', '/lists/list-one' ) as $path ) {
			delete_transient( 'ran_emailoctopus_jetpack_forms_emailoctopus_' . md5( add_query_arg( array( 'api_key' => 'test-api-key' ), EmailOctopusApi::API_BASE . $path ) ) );
		}
	}

	/**
	 * Create one profile with a deterministic UUID.
	 *
	 * @param string         $label Profile name.
	 * @param array<int,int> $forms Saved form IDs.
	 * @param string         $type Destination type.
	 * @param string         $destination_id Destination ID.
	 * @return string|\WP_Error Profile UUID, or why it was refused.
	 */
	private function create_profile( $label, $forms, $type = 'list', $destination_id = 'list-id' ) {
		$uuid = sprintf( '%08d-0000-4000-8000-%012d', count( Settings::get_profiles() ) + 1, count( Settings::get_profiles() ) + 1 );
		$this->use_uuid_sequence( array( $uuid ) );
		$result = Settings::create_profile(
			array(
				'label'       => $label,
				'form_ids'    => $forms,
				'destination' => array(
					'type' => $type,
					'id'   => $destination_id,
				),
			)
		);
		Settings::set_uuid_factory();
		return $result;
	}

	/**
	 * Make new profiles use these UUIDs, in order.
	 *
	 * @param array<int,string> $uuids UUIDs.
	 * @return void
	 */
	private function use_uuid_sequence( $uuids ) {
		Settings::set_uuid_factory(
			static function () use ( &$uuids ) {
				return array_shift( $uuids );
			}
		);
	}

	/**
	 * Create one saved Jetpack form.
	 *
	 * @param string $title Form title.
	 * @param bool   $extra Whether to add a text field that other forms lack.
	 * @return int Form ID.
	 */
	private function create_saved_form( $title = 'Saved form', $extra = false ) {
		$extra_block = $extra ? '<!-- wp:jetpack/field-text --><div><!-- wp:jetpack/label {"label":"Extra"} /--></div><!-- /wp:jetpack/field-text -->' : '';
		$fields      = '<!-- wp:jetpack/field-email --><div><!-- wp:jetpack/label {"label":"Email"} /--></div><!-- /wp:jetpack/field-email -->'
			. '<!-- wp:jetpack/field-checkbox --><div><!-- wp:jetpack/label {"label":"Consent"} /--></div><!-- /wp:jetpack/field-checkbox -->'
			. '<!-- wp:jetpack/field-name --><div><!-- wp:jetpack/label {"label":"Name"} /--></div><!-- /wp:jetpack/field-name -->';
		return self::factory()->post->create(
			array(
				'post_type'    => 'jetpack_form',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => '<!-- wp:jetpack/contact-form --><div class="wp-block-jetpack-contact-form">' . $fields . $extra_block . '</div><!-- /wp:jetpack/contact-form -->',
			)
		);
	}

	/**
	 * Build a message for each signup result.
	 *
	 * @param string $prefix Text to start each message with.
	 * @return array<string,string> Messages keyed by result.
	 */
	private function messages( $prefix ) {
		return array(
			'pending'    => $prefix . ' pending',
			'subscribed' => $prefix . ' subscribed',
			'existing'   => $prefix . ' existing',
			'failed'     => $prefix . ' failed',
		);
	}
}

<?php
/**
 * Profile field mapping and provider destination coverage.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

use RAN\EmailOctopusJetpackForms\EmailOctopusFieldMapper;
use RAN\EmailOctopusJetpackForms\EmailOctopusSubscriber;
use RAN\EmailOctopusJetpackForms\IntegrationResolver;
use RAN\EmailOctopusJetpackForms\Settings;

/**
 * Prove mappings and provider resolution remain profile-local.
 */
class RAN_EmailOctopus_Jetpack_Forms_Profile_Field_Mapping_Test extends WP_UnitTestCase {
	/**
	 * Immutable test profile UUID.
	 */
	const PROFILE_ID = '77777777-7777-4777-8777-777777777777';

	/**
	 * Reset provider and profile state.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION_NAME );
		delete_option( 'emailoctopus_api_key' );
	}

	/**
	 * Every advertised transform produces its documented payload value.
	 *
	 * @return void
	 */
	public function test_every_supported_transform_is_applied() {
		$this->assertSame( Settings::TRANSFORMS, array_keys( EmailOctopusFieldMapper::get_transform_options() ) );

		$payload = EmailOctopusFieldMapper::build_fields_payload(
			array( '1_Full Name' => '  Ada Augusta Lovelace  ' ),
			array(
				'AsIs'      => array(
					'source'    => 'full_name',
					'transform' => 'as_is',
				),
				'First'     => array(
					'source'    => 'full_name',
					'transform' => 'first_word',
				),
				'Remaining' => array(
					'source'    => 'full_name',
					'transform' => 'remaining_words',
				),
				'Lower'     => array(
					'source'    => 'full_name',
					'transform' => 'lowercase',
				),
			)
		);

		$this->assertSame(
			array(
				'AsIs'      => 'Ada Augusta Lovelace',
				'First'     => 'Ada',
				'Remaining' => 'Augusta Lovelace',
				'Lower'     => 'ada augusta lovelace',
			),
			$payload
		);
	}

	/**
	 * Only a ticked checkbox or consent field counts, in any language.
	 *
	 * @dataProvider provide_consent_values
	 *
	 * @param array<string,mixed>  $all_values  Submitted Jetpack values.
	 * @param array<string,string> $field_types Submitted field types.
	 * @param bool                 $expected    Whether the visitor opted in.
	 * @return void
	 */
	public function test_only_a_ticked_box_is_consent( $all_values, $field_types, $expected ) {
		$this->assertSame( $expected, EmailOctopusFieldMapper::has_submitted_consent( $all_values, $field_types, 'consent' ) );
	}

	/**
	 * Submitted consent values.
	 *
	 * @return array<string,array{array<string,mixed>,array<string,string>,bool}>
	 */
	public function provide_consent_values() {
		$box = array( '2_Consent' => 'checkbox' );

		return array(
			'English'               => array( array( '2_Consent' => 'Yes' ), $box, true ),
			'German'                => array( array( '2_Consent' => 'Ja' ), $box, true ),
			'Japanese'              => array( array( '2_Consent' => 'はい' ), $box, true ),
			'consent field'         => array( array( '2_Consent' => 'Ja' ), array( '2_Consent' => 'consent' ), true ),
			'key encoded on saving' => array( array( '2_Consent &' => 'Yes' ), array( '2_Consent &amp;' => 'checkbox' ), true ),
			'unticked'              => array( array( '2_Consent' => '' ), $box, false ),
			'only spaces'           => array( array( '2_Consent' => '  ' ), $box, false ),
			'empty list'            => array( array( '2_Consent' => array() ), $box, false ),
			'zero'                  => array( array( '2_Consent' => '0' ), $box, false ),
			'no'                    => array( array( '2_Consent' => 'No' ), $box, false ),
			'not submitted'         => array( array( '1_Email' => 'reader@example.com' ), $box, false ),
			'unknown type'          => array( array( '2_Consent' => 'Yes' ), array(), false ),
			'radio answered no'     => array( array( '2_Consent' => 'Nein' ), array( '2_Consent' => 'radio' ), false ),
			'text with same label'  => array(
				array(
					'1_Consent' => 'no thanks',
					'2_Consent' => '',
				),
				array(
					'1_Consent' => 'text',
					'2_Consent' => 'checkbox',
				),
				false,
			),
		);
	}

	/**
	 * The key offered in the settings matches the one Jetpack submits.
	 *
	 * Jetpack encodes commas and some other characters only in the submission.
	 *
	 * @dataProvider provide_encoded_labels
	 *
	 * @param string $label         Label in the saved form.
	 * @param string $submitted_key Key in Jetpack's submitted values.
	 * @return void
	 */
	public function test_label_punctuation_does_not_block_consent( $label, $submitted_key ) {
		$form_id = self::factory()->post->create(
			array(
				'post_type'    => 'jetpack_form',
				'post_status'  => 'publish',
				'post_content' => wp_slash( '<!-- wp:jetpack/contact-form --><div class="wp-block-jetpack-contact-form"><!-- wp:jetpack/field-checkbox --><div><!-- wp:jetpack/option ' . serialize_block_attributes( array( 'label' => $label ) ) . ' /--></div><!-- /wp:jetpack/field-checkbox --></div><!-- /wp:jetpack/contact-form -->' ),
			)
		);
		$fields  = EmailOctopusFieldMapper::get_newsletter_source_fields_for_saved_form( $form_id );

		$this->assertCount( 1, $fields );
		$this->assertTrue( EmailOctopusFieldMapper::has_submitted_consent( array( $submitted_key => 'Yes' ), array( $submitted_key => 'checkbox' ), $fields[0]['key'] ) );
	}

	/**
	 * Saved labels and the keys Jetpack submits for them.
	 *
	 * @return array<string,array{string,string}>
	 */
	public function provide_encoded_labels() {
		return array(
			'comma'     => array( 'Yes, sign me up', '2_Yes&#44; sign me up' ),
			'brackets'  => array( 'News [monthly]', '2_News &#91;monthly&#93;' ),
			'ampersand' => array( 'News &amp; offers', '2_News & offers' ),
			'space'     => array( 'News&nbsp;letter', '2_News&nbsp;letter' ),
		);
	}

	/**
	 * A one-word value is intentionally omitted by remaining_words.
	 *
	 * @return void
	 */
	public function test_empty_transform_result_is_omitted() {
		$this->assertSame(
			array(),
			EmailOctopusFieldMapper::build_fields_payload(
				array( 'Name' => 'Ada' ),
				array(
					'LastName' => array(
						'source'    => 'name',
						'transform' => 'remaining_words',
					),
				)
			)
		);
	}

	/**
	 * A form destination resolves to its list before the contact request.
	 *
	 * @return void
	 */
	public function test_form_destination_resolves_to_list_via_provider() {
		$this->store_profile( 'form', 'provider-form' );
		update_option( 'emailoctopus_api_key', 'test-api-key' );
		$requests  = array();
		$http_mock = static function ( $preempt, $args, $url ) use ( &$requests ) {
			unset( $preempt );
			$requests[] = array(
				'method' => isset( $args['body'] ) ? 'POST' : 'GET',
				'url'    => $url,
			);

			if ( false !== strpos( $url, '/forms/provider-form' ) ) {
				return self::http_response( 200, array( 'list_id' => 'resolved-list' ) );
			}

			return self::http_response( 200, array( 'status' => 'SUBSCRIBED' ) );
		};
		add_filter( 'pre_http_request', $http_mock, 10, 3 );

		$result = ( new EmailOctopusSubscriber( IntegrationResolver::get_profile( self::PROFILE_ID ) ) )->subscribe( 'ada@example.com' );

		remove_filter( 'pre_http_request', $http_mock, 10 );
		$this->assertSame( array( 'outcome' => 'subscribed' ), $result );
		$this->assertCount( 2, $requests );
		$this->assertSame( 'GET', $requests[0]['method'] );
		$this->assertStringContainsString( '/forms/provider-form', $requests[0]['url'] );
		$this->assertSame( 'POST', $requests[1]['method'] );
		$this->assertStringContainsString( '/lists/resolved-list/contacts', $requests[1]['url'] );
	}

	/**
	 * A provider lookup failure never falls through to a contact request.
	 *
	 * @return void
	 */
	public function test_form_resolution_error_isolated_before_contact_request() {
		$this->store_profile( 'form', 'broken-form' );
		update_option( 'emailoctopus_api_key', 'test-api-key' );
		$request_count = 0;
		$http_mock     = static function () use ( &$request_count ) {
			++$request_count;
			return new WP_Error( 'provider_unavailable', 'Provider unavailable.' );
		};
		add_filter( 'pre_http_request', $http_mock );

		$result = ( new EmailOctopusSubscriber( IntegrationResolver::get_profile( self::PROFILE_ID ) ) )->subscribe( 'ada@example.com' );

		remove_filter( 'pre_http_request', $http_mock );
		$this->assertWPError( $result );
		$this->assertSame( 'ran_emailoctopus_jetpack_forms_emailoctopus_missing_credentials', $result->get_error_code() );
		$this->assertSame( 1, $request_count );
	}

	/**
	 * Store one canonical profile.
	 *
	 * @param string $destination_type Destination type.
	 * @param string $destination_id   Provider resource ID.
	 * @return void
	 */
	private function store_profile( $destination_type, $destination_id ) {
		$profile                = Settings::get_profile_defaults();
		$profile['revision']    = 1;
		$profile['label']       = 'Provider profile';
		$profile['destination'] = array(
			'type' => $destination_type,
			'id'   => $destination_id,
		);

		update_option(
			Settings::OPTION_NAME,
			array(
				'schema_version' => Settings::SCHEMA_VERSION,
				'revision'       => 1,
				'profiles'       => array( self::PROFILE_ID => $profile ),
			),
			false
		);
	}

	/**
	 * Build a WordPress HTTP response fixture.
	 *
	 * @param int                 $status Status code.
	 * @param array<string,mixed> $body   JSON response body.
	 * @return array<string,mixed>
	 */
	private static function http_response( $status, $body ) {
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $body ),
			'response' => array(
				'code'    => $status,
				'message' => 200 === $status ? 'OK' : 'Error',
			),
			'cookies'  => array(),
		);
	}
}

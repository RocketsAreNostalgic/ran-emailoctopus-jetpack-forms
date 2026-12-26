<?php
/**
 * Profile field mapping and provider destination coverage.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

use RAN\EmailOctopusJetpackForms\EmailOctopusApi;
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
				'AsIs'      => array( 'Ada Augusta Lovelace' ),
				'First'     => array( 'Ada' ),
				'Remaining' => array( 'Augusta Lovelace' ),
				'Lower'     => array( 'ada augusta lovelace' ),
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
	 * Only the text in a field with structured data is used.
	 *
	 * @return void
	 */
	public function test_structured_values_are_ignored() {
		$this->assertSame(
			array( 'File' => array( 'g12-upload' ) ),
			EmailOctopusFieldMapper::build_fields_payload(
				array(
					'1_File' => array(
						'field_id' => 'g12-upload',
						'files'    => array( array( 'name' => 'a.pdf' ) ),
					),
				),
				array(
					'File' => array(
						'source'    => 'file',
						'transform' => 'as_is',
					),
				)
			)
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
	 * Values take the type of the list's field, and one that doesn't fit is left out.
	 *
	 * @return void
	 */
	public function test_values_are_converted_to_the_types_of_the_list_fields() {
		$list = array(
			'fields' => array(
				array(
					'tag'  => 'Town',
					'type' => 'text',
				),
				array(
					'tag'  => 'Pets',
					'type' => 'number',
				),
				array(
					'tag'  => 'BadNumber',
					'type' => 'number',
				),
				array(
					'tag'  => 'Decimal',
					'type' => 'number',
				),
				array(
					'tag'  => 'Birthday',
					'type' => 'date',
				),
				array(
					'tag'  => 'BadDate',
					'type' => 'date',
				),
				array(
					'tag'  => 'LocalDate',
					'type' => 'date',
				),
				array(
					'tag'     => 'Size',
					'type'    => 'choice_single',
					'choices' => array( 'Small', 'Large' ),
				),
				array(
					'tag'     => 'BadSize',
					'type'    => 'choice_single',
					'choices' => array( 'Small', 'Large' ),
				),
				array(
					'tag'     => 'Topics',
					'type'    => 'choice_multiple',
					'choices' => array( 'Music', 'Film', '> 18' ),
				),
				array(
					'tag'  => 'Notes',
					'type' => 'text',
				),
			),
		);

		$this->assertSame(
			array(
				'Town'     => '42',
				'Pets'     => 2,
				'Birthday' => '2024-02-29',
				'Size'     => 'Large',
				'Topics'   => array( 'Film', '> 18' ),
				'Notes'    => 'One, Two',
			),
			EmailOctopusFieldMapper::match_list_fields(
				array(
					'Town'      => array( '42' ),
					'Pets'      => array( '02' ),
					'BadNumber' => array( 'two' ),
					'Decimal'   => array( '1.5' ),
					'Birthday'  => array( '2024-02-29' ),
					'BadDate'   => array( '2023-02-29' ),
					'LocalDate' => array( '29/02/2024' ),
					'Size'      => array( 'Large' ),
					'BadSize'   => array( 'Medium' ),
					'Topics'    => array( '&gt; 18', 'Film', 'Unknown' ),
					'Notes'     => array( 'One', 'Two' ),
					'Deleted'   => array( 'No longer in the list' ),
				),
				$list
			)
		);
	}

	/**
	 * The signup follows the list's own setting for confirming by email.
	 *
	 * @testWith [true, "pending"]
	 *           [false, "subscribed"]
	 *
	 * @param bool   $double_opt_in Whether the list asks people to confirm.
	 * @param string $status Status sent, and the result.
	 * @return void
	 */
	public function test_signup_follows_the_double_opt_in_setting( $double_opt_in, $status ) {
		$this->store_profile( 'my-list' );
		$api = ( new RAN_EmailOctopus_Jetpack_Forms_Api_Double() )->with_list( 'my-list', 'List', $double_opt_in );

		$result = $this->subscribe();

		$api->stop();
		$this->assertSame( array( 'outcome' => $status ), $result );
		$this->assertSame(
			array(
				array(
					'method' => 'GET',
					'path'   => '/lists/my-list',
					'body'   => null,
				),
				array(
					'method' => 'POST',
					'path'   => '/lists/my-list/contacts',
					'body'   => array(
						'email_address' => 'ada@example.com',
						'status'        => $status,
					),
				),
			),
			$api->requests
		);
	}

	/**
	 * Nobody is added when the list's setting is unknown.
	 *
	 * @return void
	 */
	public function test_unknown_double_opt_in_setting_sends_no_contact() {
		$this->store_profile( 'my-list' );
		$api = ( new RAN_EmailOctopus_Jetpack_Forms_Api_Double() )->with_list( 'my-list' );
		unset( $api->lists['my-list']['double_opt_in'] );

		$result = $this->subscribe();

		$api->stop();
		$this->assertWPError( $result );
		$this->assertSame( 'ran_emailoctopus_jetpack_forms_emailoctopus_unknown_opt_in', $result->get_error_code() );
		$this->assertSame( array(), $api->contacts() );
	}

	/**
	 * Someone already on the list is not an error.
	 *
	 * @return void
	 */
	public function test_someone_already_on_the_list_is_reported_as_existing() {
		$this->store_profile( 'my-list' );
		$api           = ( new RAN_EmailOctopus_Jetpack_Forms_Api_Double() )->with_list( 'my-list' );
		$api->existing = array( 'ada@example.com' );

		$result = $this->subscribe();

		$api->stop();
		$this->assertSame( array( 'outcome' => 'existing' ), $result );
	}

	/**
	 * A key EmailOctopus refuses gets an explanation, and nobody is sent.
	 *
	 * @return void
	 */
	public function test_refused_api_key_is_explained() {
		$this->store_profile( 'my-list' );
		$api = ( new RAN_EmailOctopus_Jetpack_Forms_Api_Double() )->with_list( 'my-list' );
		update_option( 'emailoctopus_api_key', '00000000-0000-0000-0000-000000000000' );

		$result = $this->subscribe();

		$api->stop();
		$this->assertWPError( $result );
		$this->assertStringContainsString( 'legacy', $result->get_error_message() );
		$this->assertStringNotContainsString( '00000000', $result->get_error_message() );
		$this->assertSame( array(), $api->contacts() );
	}

	/**
	 * A deleted list, or a failed connection, never leads to a contact request.
	 *
	 * @return void
	 */
	public function test_unreadable_list_sends_no_contact() {
		$this->store_profile( 'deleted-list' );
		$api = new RAN_EmailOctopus_Jetpack_Forms_Api_Double();

		$result = $this->subscribe();

		$api->stop();
		$this->assertWPError( $result );
		$this->assertSame( 'ran_emailoctopus_jetpack_forms_emailoctopus_not_found', $result->get_error_code() );
		$this->assertCount( 1, $api->requests );

		$fail   = static fn() => new WP_Error( 'provider_unavailable', 'Provider unavailable.' );
		add_filter( 'pre_http_request', $fail );
		$result = $this->subscribe();
		remove_filter( 'pre_http_request', $fail );
		$this->assertSame( 'provider_unavailable', $result->get_error_code() );
	}

	/**
	 * A real signup sends typed values, and keeps every ticked choice.
	 *
	 * @return void
	 */
	public function test_signup_sends_typed_values() {
		$this->store_profile( 'my-list', array( 'Pets', 'Topics' ) );
		$api = ( new RAN_EmailOctopus_Jetpack_Forms_Api_Double() )->with_list( 'my-list', 'List', false, $this->typed_fields() );

		$result = $this->subscribe(
			array(
				'1_Pets'   => '2',
				'2_Topics' => array( 'Music', 'Film' ),
			)
		);

		$api->stop();
		$this->assertSame( array( 'outcome' => 'subscribed' ), $result );
		$this->assertCount( 1, $api->contacts() );
		$this->assertSame(
			array(
				'Pets'   => 2,
				'Topics' => array( 'Music', 'Film' ),
			),
			$api->contacts()[0]['body']['fields']
		);
	}

	/**
	 * If EmailOctopus refuses a field, the person is still added, once and without the fields.
	 *
	 * @return void
	 */
	public function test_refused_field_does_not_lose_the_signup() {
		$this->store_profile( 'my-list', array( 'Pets' ) );
		$api    = ( new RAN_EmailOctopus_Jetpack_Forms_Api_Double() )->with_list( 'my-list', 'List', true, $this->typed_fields() );
		$refuse = static fn( $response, $args ) => str_contains( (string) ( $args['body'] ?? '' ), '"fields"' ) ? RAN_EmailOctopus_Jetpack_Forms_Api_Double::problem( 422, 'Unprocessable content.', '/fields/Pets' ) : $response;
		add_filter( 'pre_http_request', $refuse, 20, 2 );

		$result = $this->subscribe( array( '1_Pets' => '2' ) );

		remove_filter( 'pre_http_request', $refuse, 20 );
		$api->stop();
		$this->assertSame( 'pending', $result['outcome'] );
		$this->assertSame( 'Unprocessable content. /fields/Pets This value is not valid.', $result['fields_error']->get_error_message() );
		$this->assertCount( 2, $api->contacts() );
		$this->assertSame(
			array(
				'email_address' => 'ada@example.com',
				'status'        => 'pending',
			),
			$api->contacts()[1]['body']
		);
	}

	/**
	 * A refusal without fields isn't retried, and names what EmailOctopus objected to.
	 *
	 * @return void
	 */
	public function test_refused_address_is_named_in_the_error() {
		$this->store_profile( 'my-list' );
		$api    = ( new RAN_EmailOctopus_Jetpack_Forms_Api_Double() )->with_list( 'my-list' );
		$refuse = static fn( $response, $args ) => 'POST' === $args['method'] ? RAN_EmailOctopus_Jetpack_Forms_Api_Double::problem( 422, 'Unprocessable content.', '/email_address' ) : $response;
		add_filter( 'pre_http_request', $refuse, 20, 2 );

		$result = $this->subscribe();

		remove_filter( 'pre_http_request', $refuse, 20 );
		$api->stop();
		$this->assertWPError( $result );
		$this->assertSame( 'Unprocessable content. /email_address This value is not valid.', $result->get_error_message() );
		$this->assertCount( 1, $api->contacts() );
	}

	/**
	 * The result comes from the status EmailOctopus saved, not the one that was sent.
	 *
	 * @testWith ["pending", "pending"]
	 *           ["unsubscribed", ""]
	 *
	 * @param string $saved Status EmailOctopus returns.
	 * @param string $outcome Expected result, or an empty string for an error.
	 * @return void
	 */
	public function test_result_uses_the_status_emailoctopus_saved( $saved, $outcome ) {
		$this->store_profile( 'my-list' );
		$api    = ( new RAN_EmailOctopus_Jetpack_Forms_Api_Double() )->with_list( 'my-list' );
		$change = static fn( $response, $args ) => 'POST' === $args['method'] ? array_merge( $response, array( 'body' => (string) wp_json_encode( array( 'status' => $saved ) ) ) ) : $response;
		add_filter( 'pre_http_request', $change, 20, 2 );

		$result = $this->subscribe();

		remove_filter( 'pre_http_request', $change, 20 );
		$api->stop();

		if ( '' === $outcome ) {
			$this->assertWPError( $result );
			return;
		}

		$this->assertSame( array( 'outcome' => $outcome ), $result );
	}

	/**
	 * Refusals an administrator can act on are explained.
	 *
	 * @testWith [403, "ran_emailoctopus_jetpack_forms_emailoctopus_not_found"]
	 *           [429, "ran_emailoctopus_jetpack_forms_emailoctopus_rate_limited"]
	 *           [500, "ran_emailoctopus_jetpack_forms_emailoctopus_bad_status"]
	 *
	 * @param int    $status HTTP status.
	 * @param string $code Expected error code.
	 * @return void
	 */
	public function test_refusals_have_their_own_error( $status, $code ) {
		$api    = new RAN_EmailOctopus_Jetpack_Forms_Api_Double();
		$refuse = static fn() => RAN_EmailOctopus_Jetpack_Forms_Api_Double::problem( $status, 'Refused.' );
		add_filter( 'pre_http_request', $refuse, 20 );

		$result = EmailOctopusApi::get_list( 'my-list' );

		remove_filter( 'pre_http_request', $refuse, 20 );
		$api->stop();
		$this->assertWPError( $result );
		$this->assertSame( $code, $result->get_error_code() );
	}

	/**
	 * Every page of lists is read, and the key only ever goes in the header.
	 *
	 * @return void
	 */
	public function test_all_pages_of_lists_are_read() {
		$api            = ( new RAN_EmailOctopus_Jetpack_Forms_Api_Double() )->with_list( 'one', 'One' )->with_list( 'two', 'Two' )->with_list( 'three', '' );
		$api->page_size = 2;
		$seen           = array();
		$record         = static function ( $response, $args, $url ) use ( &$seen ) {
			$seen[] = array( $url, $args['redirection'] );
			return $response;
		};
		add_filter( 'pre_http_request', $record, 20, 3 );

		$lists = EmailOctopusApi::get_lists();

		remove_filter( 'pre_http_request', $record, 20 );
		$api->stop();
		$this->assertSame(
			array(
				array(
					'id'   => 'one',
					'name' => 'One',
				),
				array(
					'id'   => 'two',
					'name' => 'Two',
				),
				array(
					'id'   => 'three',
					'name' => '',
				),
			),
			$lists
		);
		$this->assertSame(
			array(
				array( 'https://api.emailoctopus.com/lists', 0 ),
				array( 'https://api.emailoctopus.com/lists?starting_after=a%2B%2F%3D2', 0 ),
			),
			$seen
		);
		$this->assertSame(
			array(
				'one' => 'One',
				'two' => 'Two',
			),
			EmailOctopusApi::get_known_names()
		);
	}

	/**
	 * Sign up one address with the stored profile.
	 *
	 * @param array<string,mixed> $all_values Submitted values.
	 * @return array{outcome:string}|WP_Error Result.
	 */
	private function subscribe( $all_values = array() ) {
		return ( new EmailOctopusSubscriber( IntegrationResolver::get_profile( self::PROFILE_ID ) ) )->subscribe( 'ada@example.com', $all_values );
	}

	/**
	 * List fields that don't hold text.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function typed_fields() {
		return array(
			array(
				'tag'  => 'Pets',
				'type' => 'number',
			),
			array(
				'tag'     => 'Topics',
				'type'    => 'choice_multiple',
				'choices' => array( 'Music', 'Film' ),
			),
		);
	}

	/**
	 * Store one canonical profile.
	 *
	 * @param string       $list_id EmailOctopus list ID.
	 * @param list<string> $tags EmailOctopus tags, each matched to the form field with the same name.
	 * @return void
	 */
	private function store_profile( $list_id, $tags = array() ) {
		$profile                = Settings::get_profile_defaults();
		$profile['revision']    = 1;
		$profile['label']       = 'Provider profile';
		$profile['destination'] = array(
			'type' => 'list',
			'id'   => $list_id,
		);

		foreach ( $tags as $tag ) {
			$profile['field_map'][ $tag ] = array(
				'source'    => strtolower( $tag ),
				'transform' => 'as_is',
			);
		}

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
}

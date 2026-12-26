<?php
/**
 * EmailOctopus subscription client.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

namespace RAN\EmailOctopusJetpackForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds people who agreed to it to a profile's EmailOctopus list.
 */
final class EmailOctopusSubscriber {
	/**
	 * Immutable integration profile used for this request.
	 *
	 * @var IntegrationProfile
	 */
	private IntegrationProfile $profile;

	/**
	 * Create a subscriber for one integration profile.
	 *
	 * @param IntegrationProfile $profile Profile that supplies the list and the field mappings.
	 */
	public function __construct( IntegrationProfile $profile ) {
		$this->profile = $profile;
	}

	/**
	 * Add one email address to the profile's EmailOctopus list.
	 *
	 * Callers must confirm consent first, because this method doesn't check it. An address
	 * that is already on the list is reported as `existing`, not as an error.
	 *
	 * @param string                  $email_address Email address the visitor submitted.
	 * @param array<int|string,mixed> $all_values Submitted Jetpack values, used to fill in mapped fields.
	 * @return array{outcome:string,fields_error?:\WP_Error}|\WP_Error Result `pending`, `subscribed` or `existing`, or why the signup failed.
	 *                                                               `fields_error` says why the person was added without the matched fields.
	 */
	public function subscribe( $email_address, $all_values = array() ): array|\WP_Error {
		$email_address = sanitize_email( $email_address );

		if ( ! is_email( $email_address ) ) {
			return new \WP_Error( 'ran_emailoctopus_jetpack_forms_invalid_email', __( 'A valid email address is required.', 'ran-emailoctopus-jetpack-forms' ) );
		}

		$configuration = $this->profile->get_configuration();
		$list_id       = trim( (string) ( $configuration['emailoctopus_list_id'] ?? '' ) );
		$list          = EmailOctopusApi::get_list( $list_id );

		if ( is_wp_error( $list ) ) {
			return $list;
		}

		// EmailOctopus doesn't say what it does without a status, so follow the list's own setting.
		if ( ! is_bool( $list['double_opt_in'] ?? null ) ) {
			return new \WP_Error( 'ran_emailoctopus_jetpack_forms_emailoctopus_unknown_opt_in', __( 'EmailOctopus did not say whether this list asks people to confirm by email.', 'ran-emailoctopus-jetpack-forms' ) );
		}

		$contact = array(
			'email_address' => $email_address,
			'status'        => $list['double_opt_in'] ? 'pending' : 'subscribed',
		);

		$fields = EmailOctopusFieldMapper::match_list_fields(
			EmailOctopusFieldMapper::build_fields_payload(
				is_array( $all_values ) ? $all_values : array(),
				is_array( $configuration['emailoctopus_field_map'] ?? null ) ? $configuration['emailoctopus_field_map'] : array()
			),
			$list
		);

		if ( ! empty( $fields ) ) {
			$contact['fields'] = $fields;
		}

		$saved   = EmailOctopusApi::create_contact( $list_id, $contact );
		$refused = array();

		// A refused field must not cost the signup, so try once more with only the address.
		if ( is_wp_error( $saved ) && isset( $contact['fields'] ) && 422 === ( $saved->get_error_data()['status'] ?? 0 ) ) {
			$refused = array( 'fields_error' => $saved );
			unset( $contact['fields'] );
			$saved = EmailOctopusApi::create_contact( $list_id, $contact );
		}

		if ( is_wp_error( $saved ) ) {
			return 409 === ( $saved->get_error_data()['status'] ?? 0 ) ? array( 'outcome' => 'existing' ) : $saved;
		}

		$status = $saved['status'] ?? '';

		if ( 'pending' === $status || 'subscribed' === $status ) {
			return array( 'outcome' => $status ) + $refused;
		}

		return new \WP_Error( 'ran_emailoctopus_jetpack_forms_emailoctopus_unknown_contact_status', __( 'EmailOctopus returned an unknown contact status.', 'ran-emailoctopus-jetpack-forms' ) );
	}
}

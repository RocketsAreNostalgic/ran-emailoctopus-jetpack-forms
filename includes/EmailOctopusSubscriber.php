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
	 * @return array{outcome:string}|\WP_Error Result `pending`, `subscribed` or `existing`, or why the signup failed.
	 */
	public function subscribe( $email_address, $all_values = array() ): array|\WP_Error {
		$email_address = sanitize_email( $email_address );

		if ( ! is_email( $email_address ) ) {
			return new \WP_Error( 'ran_emailoctopus_jetpack_forms_invalid_email', __( 'A valid email address is required.', 'ran-emailoctopus-jetpack-forms' ) );
		}

		$api_key = $this->get_api_key();
		$list_id = $this->get_list_id();

		if ( '' === $api_key || '' === $list_id ) {
			return new \WP_Error( 'ran_emailoctopus_jetpack_forms_emailoctopus_missing_credentials', __( 'EmailOctopus credentials are unavailable.', 'ran-emailoctopus-jetpack-forms' ) );
		}

		$body = array(
			'api_key'       => $api_key,
			'email_address' => $email_address,
		);

		$configuration = $this->profile->get_configuration();
		$fields        = EmailOctopusFieldMapper::build_fields_payload(
			is_array( $all_values ) ? $all_values : array(),
			is_array( $configuration['emailoctopus_field_map'] ?? null ) ? $configuration['emailoctopus_field_map'] : array()
		);

		if ( ! empty( $fields ) ) {
			$body['fields'] = $fields;
		}

		$response = wp_remote_post(
			sprintf( 'https://emailoctopus.com/api/1.6/lists/%s/contacts', rawurlencode( $list_id ) ),
			array(
				'headers' => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'timeout' => 10,
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$body        = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 === $status_code && is_array( $body ) ) {
			$status = strtoupper( sanitize_text_field( (string) ( $body['status'] ?? '' ) ) );

			if ( 'PENDING' === $status ) {
				return array( 'outcome' => 'pending' );
			}

			if ( 'SUBSCRIBED' === $status ) {
				return array( 'outcome' => 'subscribed' );
			}

			return new \WP_Error( 'ran_emailoctopus_jetpack_forms_emailoctopus_unknown_contact_status', __( 'EmailOctopus returned an unknown contact status.', 'ran-emailoctopus-jetpack-forms' ) );
		}

		if ( is_array( $body ) && 'MEMBER_EXISTS_WITH_EMAIL_ADDRESS' === ( $body['code'] ?? '' ) ) {
			return array( 'outcome' => 'existing' );
		}

		return new \WP_Error(
			'ran_emailoctopus_jetpack_forms_emailoctopus_bad_response',
			is_array( $body ) && ! empty( $body['message'] ) ? sanitize_text_field( (string) $body['message'] ) : __( 'EmailOctopus returned an unexpected response.', 'ran-emailoctopus-jetpack-forms' ),
			array(
				'status' => $status_code,
				'code'   => is_array( $body ) ? ( $body['code'] ?? '' ) : '',
			)
		);
	}

	/**
	 * Get the API key saved by the official EmailOctopus plugin.
	 *
	 * @return string API key, or an empty string if there isn't one.
	 */
	private function get_api_key(): string {
		return EmailOctopusApi::get_api_key();
	}

	/**
	 * Find the list to add people to.
	 *
	 * EmailOctopus only accepts signups by list, so a profile that uses a form needs that
	 * form's list looked up first.
	 *
	 * @return string List ID, or an empty string if it can't be found.
	 */
	private function get_list_id() {
		$configuration = $this->profile->get_configuration();
		$list_id       = (string) ( $configuration['emailoctopus_list_id'] ?? '' );

		if ( '' !== $list_id ) {
			return $list_id;
		}

		$form_id = (string) ( $configuration['emailoctopus_form_id'] ?? '' );

		if ( '' === $form_id ) {
			return '';
		}

		$form = EmailOctopusApi::get_form( $form_id );

		if ( is_wp_error( $form ) ) {
			return '';
		}

		return sanitize_text_field( (string) ( $form['list_id'] ?? '' ) );
	}
}

<?php
/**
 * EmailOctopus API helpers.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

namespace RAN\EmailOctopusJetpackForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads forms and lists from the EmailOctopus account. It never adds or changes anyone on a list.
 */
final class EmailOctopusApi {
	/**
	 * EmailOctopus API base URL.
	 */
	const API_BASE = 'https://emailoctopus.com/api/1.6';

	/**
	 * Option holding the last known name of each form and list, keyed by ID.
	 */
	const NAMES_OPTION = 'ran_emailoctopus_jetpack_forms_emailoctopus_names';

	/**
	 * Get the API key saved by the official EmailOctopus plugin.
	 *
	 * @return string API key, or an empty string if there isn't one.
	 */
	public static function get_api_key(): string {
		$api_key = get_option( 'emailoctopus_api_key', '' );

		return is_string( $api_key ) ? $api_key : '';
	}

	/**
	 * Get the account's forms, each with the list it adds people to.
	 *
	 * EmailOctopus can leave out a list's name, so that name may take an extra request.
	 *
	 * @return list<array{id:string,name:string,type:string,list_id:string,list_name:string}>|\WP_Error Forms, or why they couldn't be read.
	 */
	public static function get_forms(): array|\WP_Error {
		$api_key = self::get_api_key();

		if ( '' === $api_key ) {
			return new \WP_Error( 'ran_emailoctopus_jetpack_forms_emailoctopus_missing_api_key', __( 'EmailOctopus API key is missing.', 'ran-emailoctopus-jetpack-forms' ) );
		}

		$forms = self::api_get( '/forms', array( 'api_key' => $api_key ) );

		if ( is_wp_error( $forms ) ) {
			return $forms;
		}

		$normalized = array();

		foreach ( $forms as $form ) {
			if ( ! is_array( $form ) ) {
				continue;
			}

			$list_id   = sanitize_text_field( (string) ( $form['list_id'] ?? '' ) );
			$list_name = sanitize_text_field( (string) ( $form['list_name'] ?? '' ) );

			if ( '' === $list_name && '' !== $list_id ) {
				$list = self::get_list( $list_id );

				if ( is_array( $list ) ) {
					$list_name = sanitize_text_field( (string) ( $list['name'] ?? '' ) );
				}
			}

			$normalized[] = array(
				'id'        => sanitize_text_field( (string) ( $form['id'] ?? '' ) ),
				'name'      => sanitize_text_field( (string) ( $form['name'] ?? '' ) ),
				'type'      => sanitize_text_field( (string) ( $form['type'] ?? '' ) ),
				'list_id'   => $list_id,
				'list_name' => $list_name,
			);
		}

		return array_values(
			array_filter(
				$normalized,
				static function ( $form ) {
					return '' !== $form['id'];
				}
			)
		);
	}

	/**
	 * Get one EmailOctopus form.
	 *
	 * @param string $form_id EmailOctopus form ID.
	 * @return array<mixed>|\WP_Error Form as EmailOctopus describes it, or why it couldn't be read.
	 */
	public static function get_form( $form_id ): array|\WP_Error {
		$form_id = sanitize_text_field( $form_id );

		if ( '' === $form_id ) {
			return new \WP_Error( 'ran_emailoctopus_jetpack_forms_emailoctopus_missing_form_id', __( 'EmailOctopus form ID is missing.', 'ran-emailoctopus-jetpack-forms' ) );
		}

		return self::api_get(
			sprintf( '/forms/%s', rawurlencode( $form_id ) ),
			array( 'api_key' => self::get_api_key() )
		);
	}

	/**
	 * Get one EmailOctopus list, including its custom fields.
	 *
	 * @param string $list_id EmailOctopus list ID.
	 * @return array<mixed>|\WP_Error List as EmailOctopus describes it, or why it couldn't be read.
	 */
	public static function get_list( $list_id ): array|\WP_Error {
		$list_id = sanitize_text_field( $list_id );

		if ( '' === $list_id ) {
			return new \WP_Error( 'ran_emailoctopus_jetpack_forms_emailoctopus_missing_list_id', __( 'EmailOctopus list ID is missing.', 'ran-emailoctopus-jetpack-forms' ) );
		}

		return self::api_get(
			sprintf( '/lists/%s', rawurlencode( $list_id ) ),
			array( 'api_key' => self::get_api_key() )
		);
	}

	/**
	 * Read from the EmailOctopus API, reusing a successful answer for one minute.
	 *
	 * @param string              $path API path, starting with a slash.
	 * @param array<string,mixed> $query Query arguments, including `api_key`.
	 * @return array<mixed>|\WP_Error Decoded resource or collection, or why the request failed.
	 */
	private static function api_get( string $path, array $query ): array|\WP_Error {
		if ( empty( $query['api_key'] ) ) {
			return new \WP_Error( 'ran_emailoctopus_jetpack_forms_emailoctopus_missing_api_key', __( 'EmailOctopus API key is missing.', 'ran-emailoctopus-jetpack-forms' ) );
		}

		$url       = add_query_arg( $query, self::API_BASE . $path );
		$cache_key = 'ran_emailoctopus_jetpack_forms_emailoctopus_' . md5( $url );
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) ) {
			return self::normalize_api_response( $cached );
		}

		$response = wp_remote_get(
			$url,
			array(
				'headers' => array(
					'Accept' => 'application/json',
				),
				'timeout' => 10,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return new \WP_Error( 'ran_emailoctopus_jetpack_forms_emailoctopus_bad_status', __( 'EmailOctopus API returned an unexpected status.', 'ran-emailoctopus-jetpack-forms' ) );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) ) {
			return new \WP_Error( 'ran_emailoctopus_jetpack_forms_emailoctopus_bad_json', __( 'EmailOctopus API returned invalid JSON.', 'ran-emailoctopus-jetpack-forms' ) );
		}

		if ( isset( $body['error'] ) ) {
			return new \WP_Error( 'ran_emailoctopus_jetpack_forms_emailoctopus_api_error', sanitize_text_field( (string) $body['error'] ) );
		}

		$data = self::normalize_api_response( $body );

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		set_transient( $cache_key, $data, MINUTE_IN_SECONDS );
		self::remember_names( $data );

		return $data;
	}

	/**
	 * Get the form and list names seen in earlier responses, without a request.
	 *
	 * @return array<int|string,string> Names keyed by EmailOctopus ID.
	 */
	public static function get_known_names(): array {
		$names = get_option( self::NAMES_OPTION, array() );

		return is_array( $names ) ? array_filter( $names, 'is_string' ) : array();
	}

	/**
	 * Save the names in a fresh response, so screens that make no requests can show them.
	 *
	 * @param array<mixed> $data One form or list, or a collection of them.
	 * @return void
	 */
	private static function remember_names( array $data ): void {
		$names = self::get_known_names();

		foreach ( isset( $data['id'] ) ? array( $data ) : $data as $item ) {
			if ( ! is_array( $item ) || ! is_scalar( $item['id'] ?? null ) || ! is_scalar( $item['name'] ?? null ) ) {
				continue;
			}

			$names[ sanitize_text_field( (string) $item['id'] ) ] = sanitize_text_field( (string) $item['name'] );
		}

		update_option( self::NAMES_OPTION, array_diff( $names, array( '' ) ), false );
	}

	/**
	 * Unwrap an EmailOctopus response, and turn an error inside it into a WP_Error.
	 *
	 * Collection responses are wrapped in a `data` key, while single-resource
	 * responses are returned as the resource object.
	 *
	 * @param array<mixed> $body Decoded response body.
	 * @return array<mixed>|\WP_Error Resource or collection, or the error EmailOctopus reported.
	 */
	private static function normalize_api_response( array $body ): array|\WP_Error {
		$data = isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : $body;

		if ( isset( $data['error'] ) ) {
			return new \WP_Error( 'ran_emailoctopus_jetpack_forms_emailoctopus_api_error', sanitize_text_field( (string) $data['error'] ) );
		}

		return $data;
	}
}

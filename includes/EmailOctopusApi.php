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
 * Talks to EmailOctopus API v2, using the key saved by the official EmailOctopus plugin.
 */
final class EmailOctopusApi {
	/**
	 * EmailOctopus API base URL.
	 */
	const API_BASE = 'https://api.emailoctopus.com';

	/**
	 * Most pages of lists to read. Each page holds up to 100 lists.
	 */
	const MAX_LIST_PAGES = 10;

	/**
	 * Option holding the last known name of each list, keyed by ID.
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
	 * Get the account's lists.
	 *
	 * @return list<array{id:string,name:string}>|\WP_Error Lists, or why they couldn't be read.
	 */
	public static function get_lists(): array|\WP_Error {
		$lists = array();
		$path  = '/lists';

		for ( $page = 0; $page < self::MAX_LIST_PAGES; $page++ ) {
			$body = self::get( $path );

			if ( is_wp_error( $body ) ) {
				return $body;
			}

			foreach ( is_array( $body['data'] ?? null ) ? $body['data'] : array() as $list ) {
				$id = is_array( $list ) ? sanitize_text_field( (string) ( $list['id'] ?? '' ) ) : '';

				if ( '' !== $id ) {
					$lists[] = array(
						'id'   => $id,
						'name' => sanitize_text_field( (string) ( $list['name'] ?? '' ) ),
					);
				}
			}

			$cursor = $body['paging']['next']['starting_after'] ?? null;

			if ( ! is_string( $cursor ) || '' === $cursor ) {
				break;
			}

			$path = '/lists?starting_after=' . rawurlencode( $cursor );
		}

		return $lists;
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

		return self::get( '/lists/' . rawurlencode( $list_id ) );
	}

	/**
	 * Add someone to a list.
	 *
	 * @param string              $list_id EmailOctopus list ID.
	 * @param array<string,mixed> $contact Contact in the format EmailOctopus expects.
	 * @return array<mixed>|\WP_Error Contact as EmailOctopus saved it, or why it wasn't added. The
	 *                                error's data holds the HTTP `status`, which is 409 for someone already on the list.
	 */
	public static function create_contact( string $list_id, array $contact ): array|\WP_Error {
		return self::request( 'POST', '/lists/' . rawurlencode( $list_id ) . '/contacts', $contact );
	}

	/**
	 * Read from EmailOctopus, reusing a successful answer for one minute.
	 *
	 * @param string $path API path, starting with a slash.
	 * @return array<mixed>|\WP_Error Decoded response, or why the request failed.
	 */
	private static function get( string $path ): array|\WP_Error {
		$cache_key = 'ran_emailoctopus_jetpack_forms_emailoctopus_' . md5( self::get_api_key() . self::API_BASE . $path );
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$body = self::request( 'GET', $path );

		if ( ! is_wp_error( $body ) ) {
			set_transient( $cache_key, $body, MINUTE_IN_SECONDS );
			self::remember_names( $body );
		}

		return $body;
	}

	/**
	 * Send one request to EmailOctopus.
	 *
	 * Redirects aren't followed, so the API key is never passed to another address.
	 *
	 * @param string                   $method HTTP method.
	 * @param string                   $path API path, starting with a slash.
	 * @param array<string,mixed>|null $body Data to send as JSON, if any.
	 * @return array<mixed>|\WP_Error Decoded response, or why the request failed. If EmailOctopus answered, the error's data holds the HTTP `status`.
	 */
	private static function request( string $method, string $path, ?array $body = null ): array|\WP_Error {
		$api_key = self::get_api_key();

		if ( '' === $api_key ) {
			return new \WP_Error( 'ran_emailoctopus_jetpack_forms_emailoctopus_missing_api_key', __( 'EmailOctopus API key is missing.', 'ran-emailoctopus-jetpack-forms' ) );
		}

		$arguments = array(
			'method'      => $method,
			'headers'     => array(
				'Accept'        => 'application/json',
				'Authorization' => 'Bearer ' . $api_key,
			),
			'timeout'     => 10,
			'redirection' => 0,
		);

		if ( null !== $body ) {
			$arguments['headers']['Content-Type'] = 'application/json';
			$arguments['body']                    = (string) wp_json_encode( $body );
		}

		$response = wp_remote_request( self::API_BASE . $path, $arguments );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 > $status || 299 < $status ) {
			return self::describe_error( $status, is_array( $data ) ? $data : array() );
		}

		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'ran_emailoctopus_jetpack_forms_emailoctopus_bad_json', __( 'EmailOctopus API returned invalid JSON.', 'ran-emailoctopus-jetpack-forms' ), array( 'status' => $status ) );
		}

		return $data;
	}

	/**
	 * Turn a refusal from EmailOctopus into an error an administrator can act on.
	 *
	 * @param int          $status HTTP status.
	 * @param array<mixed> $problem Decoded problem details, or an empty array.
	 * @return \WP_Error Error with the HTTP `status` in its data.
	 */
	private static function describe_error( int $status, array $problem ): \WP_Error {
		$data = array( 'status' => $status );

		if ( 401 === $status ) {
			return new \WP_Error( 'ran_emailoctopus_jetpack_forms_emailoctopus_invalid_api_key', __( 'EmailOctopus did not accept the API key. If EmailOctopus labels your key "legacy", create a new one there, then save it in the EmailOctopus plugin.', 'ran-emailoctopus-jetpack-forms' ), $data );
		}

		if ( 403 === $status || 404 === $status ) {
			return new \WP_Error( 'ran_emailoctopus_jetpack_forms_emailoctopus_not_found', __( 'EmailOctopus could not find this list. It may have been deleted, or belong to another account.', 'ran-emailoctopus-jetpack-forms' ), $data );
		}

		if ( 429 === $status ) {
			return new \WP_Error( 'ran_emailoctopus_jetpack_forms_emailoctopus_rate_limited', __( 'EmailOctopus is receiving too many requests from this account. Try again in a minute.', 'ran-emailoctopus-jetpack-forms' ), $data );
		}

		$error   = is_array( $problem['errors'][0] ?? null ) ? $problem['errors'][0] : array();
		$details = array_filter(
			array( $problem['detail'] ?? '', $error['pointer'] ?? '', $error['detail'] ?? '' ),
			static fn( $detail ) => is_string( $detail ) && '' !== $detail
		);

		return new \WP_Error(
			'ran_emailoctopus_jetpack_forms_emailoctopus_bad_status',
			array() !== $details
				? sanitize_text_field( implode( ' ', $details ) )
				/* translators: %d: HTTP status code, such as 500. */
				: sprintf( __( 'EmailOctopus API returned an unexpected status (%d).', 'ran-emailoctopus-jetpack-forms' ), $status ),
			$data
		);
	}

	/**
	 * Get the list names seen in earlier responses, without a request.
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
	 * @param array<mixed> $body One list, or a page of them.
	 * @return void
	 */
	private static function remember_names( array $body ): void {
		$names = self::get_known_names();

		foreach ( is_array( $body['data'] ?? null ) ? $body['data'] : array( $body ) as $item ) {
			if ( ! is_array( $item ) || ! is_scalar( $item['id'] ?? null ) || ! is_scalar( $item['name'] ?? null ) ) {
				continue;
			}

			$names[ sanitize_text_field( (string) $item['id'] ) ] = sanitize_text_field( (string) $item['name'] );
		}

		update_option( self::NAMES_OPTION, array_diff( $names, array( '' ) ), false );
	}
}

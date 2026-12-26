<?php
/**
 * Stand-in for EmailOctopus API v2.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

/**
 * Answers requests the way EmailOctopus documents them, so that a request it would refuse fails the test.
 *
 * @link https://emailoctopus.com/api-documentation/v2
 */
final class RAN_EmailOctopus_Jetpack_Forms_Api_Double {
	/**
	 * The only API key it accepts.
	 */
	const API_KEY = 'test-api-key';

	/**
	 * Requests received, in order.
	 *
	 * @var list<array{method:string,path:string,body:mixed}>
	 */
	public array $requests = array();

	/**
	 * Lists in the account, keyed by ID.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	public array $lists = array();

	/**
	 * Addresses already on any list.
	 *
	 * @var list<string>
	 */
	public array $existing = array();

	/**
	 * Lists on each page of results.
	 *
	 * @var int
	 */
	public int $page_size = 100;

	/**
	 * Start answering requests, with the key saved.
	 */
	public function __construct() {
		update_option( 'emailoctopus_api_key', self::API_KEY );
		add_filter( 'pre_http_request', array( $this, 'respond' ), 10, 3 );
	}

	/**
	 * Stop answering requests.
	 *
	 * @return void
	 */
	public function stop() {
		remove_filter( 'pre_http_request', array( $this, 'respond' ), 10 );
	}

	/**
	 * Add a list to the account.
	 *
	 * @param string                    $id List ID.
	 * @param string                    $name List name.
	 * @param bool                      $double_opt_in Whether people confirm by email.
	 * @param list<array<string,mixed>> $fields Custom fields.
	 * @return self
	 */
	public function with_list( string $id, string $name = 'List', bool $double_opt_in = false, array $fields = array() ): self {
		$this->lists[ $id ] = array(
			'id'            => $id,
			'name'          => $name,
			'double_opt_in' => $double_opt_in,
			'fields'        => $fields,
		);

		return $this;
	}

	/**
	 * Get the contacts sent, leaving out the requests that only read.
	 *
	 * @return list<array{method:string,path:string,body:mixed}>
	 */
	public function contacts(): array {
		return array_values( array_filter( $this->requests, static fn( $request ) => 'POST' === $request['method'] ) );
	}

	/**
	 * Answer one request.
	 *
	 * @param mixed               $preempt Response from an earlier filter. Not used.
	 * @param array<string,mixed> $args Request arguments.
	 * @param string              $url Request address.
	 * @return array<string,mixed> HTTP response.
	 */
	public function respond( $preempt, $args, $url ): array {
		unset( $preempt );
		$parts            = wp_parse_url( $url );
		$path             = $parts['path'] ?? '';
		$body             = json_decode( (string) ( $args['body'] ?? '' ), true );
		$this->requests[] = array(
			'method' => $args['method'],
			'path'   => $path,
			'body'   => $body,
		);

		if ( 'https' !== ( $parts['scheme'] ?? '' ) || 'api.emailoctopus.com' !== ( $parts['host'] ?? '' ) ) {
			return self::problem( 404, 'Resource not found.' );
		}

		if ( 'Bearer ' . self::API_KEY !== ( $args['headers']['Authorization'] ?? '' ) ) {
			return self::problem( 401, 'Invalid key.' );
		}

		if ( 'GET' === $args['method'] && '/lists' === $path ) {
			parse_str( $parts['query'] ?? '', $query );
			$start = (int) ( $query['starting_after'] ?? 0 );
			$next  = $start + $this->page_size;

			return self::response(
				200,
				array(
					'data'   => array_slice( array_values( $this->lists ), $start, $this->page_size ),
					'paging' => array( 'next' => $next < count( $this->lists ) ? array( 'starting_after' => (string) $next ) : null ),
				)
			);
		}

		if ( 1 !== preg_match( '~^/lists/([^/]+)(/contacts)?$~', $path, $matches ) || ! isset( $this->lists[ $matches[1] ] ) ) {
			return self::problem( 404, 'Resource not found.' );
		}

		$list = $this->lists[ $matches[1] ];

		if ( 'GET' === $args['method'] && ! isset( $matches[2] ) ) {
			return self::response( 200, $list );
		}

		if ( 'POST' !== $args['method'] || ! isset( $matches[2] ) || 'application/json' !== ( $args['headers']['Content-Type'] ?? '' ) ) {
			return self::problem( 405, 'Method not allowed.' );
		}

		$pointer = self::find_invalid_value( is_array( $body ) ? $body : array(), $list['fields'] );

		if ( '' !== $pointer ) {
			return self::problem( 422, 'Unprocessable content.', $pointer );
		}

		if ( in_array( $body['email_address'], $this->existing, true ) ) {
			return self::problem( 409, 'Resource already exists.' );
		}

		return self::response( 201, $body );
	}

	/**
	 * Find the first value that doesn't have the documented type.
	 *
	 * @param array<string,mixed>       $contact Contact sent.
	 * @param list<array<string,mixed>> $fields The list's custom fields.
	 * @return string JSON pointer to the value, or an empty string if all are valid.
	 */
	private static function find_invalid_value( array $contact, array $fields ): string {
		if ( ! is_email( $contact['email_address'] ?? '' ) ) {
			return '/email_address';
		}

		if ( ! in_array( $contact['status'] ?? '', array( 'pending', 'subscribed', 'unsubscribed' ), true ) ) {
			return '/status';
		}

		$fields = array_column( $fields, null, 'tag' );

		foreach ( $contact['fields'] ?? array() as $tag => $value ) {
			$choices = $fields[ $tag ]['choices'] ?? array();
			$valid   = match ( $fields[ $tag ]['type'] ?? '' ) {
				'text'            => is_string( $value ),
				'number'          => is_int( $value ) || is_float( $value ),
				'date'            => is_string( $value ) && gmdate( 'Y-m-d', (int) strtotime( $value . ' UTC' ) ) === $value,
				'choice_single'   => in_array( $value, $choices, true ),
				'choice_multiple' => is_array( $value ) && array() === array_diff( $value, $choices ),
				default           => false,
			};

			if ( ! $valid ) {
				return '/fields/' . $tag;
			}
		}

		return '';
	}

	/**
	 * Build a refusal in the documented format.
	 *
	 * @param int    $status HTTP status.
	 * @param string $detail Description of the problem.
	 * @param string $pointer JSON pointer to the bad value, if any.
	 * @return array<string,mixed> HTTP response.
	 */
	public static function problem( int $status, string $detail, string $pointer = '' ): array {
		$body = array(
			'title'  => 'An error occurred.',
			'detail' => $detail,
			'status' => $status,
		);

		if ( '' !== $pointer ) {
			$body['errors'] = array(
				array(
					'detail'  => 'This value is not valid.',
					'pointer' => $pointer,
				),
			);
		}

		return self::response( $status, $body );
	}

	/**
	 * Build a WordPress HTTP response.
	 *
	 * @param int   $status HTTP status.
	 * @param mixed $body Data to encode as JSON.
	 * @return array<string,mixed> HTTP response.
	 */
	private static function response( int $status, $body ): array {
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $body ),
			'response' => array(
				'code'    => $status,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}
}

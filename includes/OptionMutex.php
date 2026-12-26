<?php
/**
 * Database-backed option mutex.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

namespace RAN\EmailOctopusJetpackForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets only one request at a time change the settings.
 *
 * It writes its row directly, because add_option() updates the row if another request
 * has just created it, and both would then think they hold the lock.
 */
final class OptionMutex {
	/**
	 * Lock lifetime in seconds.
	 */
	const TTL = 30;

	/**
	 * Lock option name.
	 *
	 * @var string
	 */
	private $option_name;

	/**
	 * Clock returning a Unix timestamp.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Token generator.
	 *
	 * @var callable
	 */
	private $token_generator;

	/**
	 * WordPress database connection.
	 *
	 * @var \wpdb
	 */
	private $database;

	/**
	 * Build a lock.
	 *
	 * Tests pass in their own clock, tokens and database to check expiry and ownership.
	 * Anything that isn't usable falls back to the default.
	 *
	 * @param string        $option_name Unique lock option name.
	 * @param callable|null $clock Returns a Unix timestamp. Default `time`.
	 * @param callable|null $token_generator Returns a unique token. Default `wp_generate_uuid4`.
	 * @param \wpdb|null    $database Database connection. Default the global one.
	 */
	public function __construct( $option_name, $clock = null, $token_generator = null, $database = null ) {
		global $wpdb;

		$this->option_name     = sanitize_key( $option_name );
		$this->clock           = is_callable( $clock ) ? $clock : 'time';
		$this->token_generator = is_callable( $token_generator ) ? $token_generator : 'wp_generate_uuid4';
		$this->database        = is_object( $database ) ? $database : $wpdb;
	}

	/**
	 * Take the lock, trying once more if another request gets in first.
	 *
	 * An expired lock is taken over only if nobody has changed it since it was read.
	 *
	 * @return string|\WP_Error Token needed to release the lock, or why it wasn't taken.
	 */
	public function acquire(): string|\WP_Error {
		$token   = (string) call_user_func( $this->token_generator );
		$payload = $this->build_payload( $token );

		if ( '' === $token || false === $payload ) {
			return new \WP_Error( 'ran_emailoctopus_jetpack_forms_lock_token_invalid', __( 'The settings write lock could not generate a valid ownership token.', 'ran-emailoctopus-jetpack-forms' ) );
		}

		for ( $attempt = 0; 2 > $attempt; ++$attempt ) {
			$inserted = $this->database->query(
				$this->database->prepare(
					"INSERT IGNORE INTO {$this->database->options} (option_name, option_value, autoload) VALUES (%s, %s, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core options table name is trusted.
					$this->option_name,
					$payload,
					'no'
				)
			);

			if ( 1 === $inserted ) {
				$this->invalidate_option_cache();

				if ( $this->is_owner( $token ) ) {
					return $token;
				}

				continue;
			}

			$observed = $this->read_raw_payload();

			if ( null === $observed ) {
				continue;
			}

			$decoded = $this->decode_payload( $observed );

			if ( ! is_array( $decoded ) ) {
				return new \WP_Error( 'ran_emailoctopus_jetpack_forms_lock_malformed', __( 'The settings write lock is malformed and was not changed.', 'ran-emailoctopus-jetpack-forms' ) );
			}

			if ( $decoded['expires_at'] > $this->now() ) {
				return new \WP_Error( 'ran_emailoctopus_jetpack_forms_lock_busy', __( 'Another settings change is currently being saved. Please retry in a moment.', 'ran-emailoctopus-jetpack-forms' ) );
			}

			$reclaimed = $this->database->query(
				$this->database->prepare(
					"UPDATE {$this->database->options} SET option_value = %s, autoload = %s WHERE option_name = %s AND option_value = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core options table name is trusted.
					$payload,
					'no',
					$this->option_name,
					$observed
				)
			);

			if ( 1 === $reclaimed ) {
				$this->invalidate_option_cache();

				if ( $this->is_owner( $token ) ) {
					return $token;
				}
			}
		}

		return new \WP_Error( 'ran_emailoctopus_jetpack_forms_lock_busy', __( 'Another settings change won the write lock. Please retry.', 'ran-emailoctopus-jetpack-forms' ) );
	}

	/**
	 * Whether this token still holds the lock and it hasn't expired.
	 *
	 * Check this right before writing, because a slow request can lose its lock.
	 *
	 * @param string $token Token from acquire().
	 * @return bool True if the caller still holds the lock.
	 */
	public function is_owner( $token ): bool {
		$decoded = $this->decode_payload( $this->read_raw_payload() );

		return is_array( $decoded )
			&& $decoded['expires_at'] > $this->now()
			&& hash_equals( $decoded['token'], (string) $token );
	}

	/**
	 * Release the lock, but only if this token still holds it.
	 *
	 * @param string $token Token from acquire().
	 * @return bool Whether this call removed the lock.
	 */
	public function release( $token ): bool {
		$observed = $this->read_raw_payload();
		$decoded  = $this->decode_payload( $observed );

		if ( null === $observed || ! is_array( $decoded ) || ! hash_equals( $decoded['token'], (string) $token ) ) {
			return false;
		}

		$deleted = $this->database->query(
			$this->database->prepare(
				"DELETE FROM {$this->database->options} WHERE option_name = %s AND option_value = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core options table name is trusted.
				$this->option_name,
				$observed
			)
		);

		if ( 1 === $deleted ) {
			$this->invalidate_option_cache();
			return true;
		}

		return false;
	}

	/**
	 * Build the value saved in the lock row.
	 *
	 * @param string $token Ownership token.
	 * @return string|false JSON with the token and expiry time, or false if it can't be encoded.
	 */
	private function build_payload( string $token ): string|false {
		return wp_json_encode(
			array(
				'token'      => $token,
				'expires_at' => $this->now() + self::TTL,
			)
		);
	}

	/**
	 * Read a lock row's value.
	 *
	 * @param string|null $payload Stored value, or null if there's no row.
	 * @return array{token:string,expires_at:int}|null Lock details, or null if there are none or they're malformed.
	 */
	private function decode_payload( ?string $payload ): ?array {
		if ( ! is_string( $payload ) || '' === $payload ) {
			return null;
		}

		$decoded = json_decode( $payload, true );

		if ( ! is_array( $decoded ) || ! isset( $decoded['token'], $decoded['expires_at'] ) || ! is_string( $decoded['token'] ) || '' === $decoded['token'] || ! is_numeric( $decoded['expires_at'] ) ) {
			return null;
		}

		return array(
			'token'      => $decoded['token'],
			'expires_at' => (int) $decoded['expires_at'],
		);
	}

	/**
	 * Read the lock row straight from the database, because a cached copy could be out of date.
	 *
	 * @return string|null Stored value, or null if there's no row.
	 */
	private function read_raw_payload(): ?string {
		$value = $this->database->get_var(
			$this->database->prepare(
				"SELECT option_value FROM {$this->database->options} WHERE option_name = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core options table name is trusted.
				$this->option_name
			)
		);

		return null === $value ? null : (string) $value;
	}

	/**
	 * Get the current time from the clock in use.
	 *
	 * @return int Unix timestamp.
	 */
	private function now(): int {
		return (int) call_user_func( $this->clock );
	}

	/**
	 * Clear the option caches after a direct database change, so WordPress doesn't use old values.
	 *
	 * @return void
	 */
	private function invalidate_option_cache(): void {
		wp_cache_delete( $this->option_name, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
	}
}

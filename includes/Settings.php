<?php
/**
 * Conflict-safe integration profile storage.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

namespace RAN\EmailOctopusJetpackForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, checks and saves the integration profiles.
 */
final class Settings {
	/**
	 * Option holding every profile.
	 */
	const OPTION_NAME = 'ran_emailoctopus_jetpack_forms_settings';

	/**
	 * Option holding the write lock while a change is saved.
	 */
	const LOCK_OPTION_NAME = 'ran_emailoctopus_jetpack_forms_settings_lock';

	/**
	 * Version of the saved format.
	 */
	const SCHEMA_VERSION = 1;

	/**
	 * Supported field transforms.
	 *
	 * @var array<int,string>
	 */
	const TRANSFORMS = array( 'as_is', 'first_word', 'remaining_words', 'lowercase' );

	/**
	 * Write lock supplied by a test.
	 *
	 * @var callable|null
	 */
	private static $mutex_factory;

	/**
	 * UUID generator supplied by a test.
	 *
	 * @var callable|null
	 */
	private static $uuid_factory;

	/**
	 * Save an empty set of profiles, but only if nothing is saved yet.
	 *
	 * Settings in an older or damaged format are left as they are, and reported as invalid
	 * until an administrator creates a profile.
	 *
	 * @return bool Whether this call added the option.
	 */
	public static function initialize_store(): bool {
		global $wpdb;

		if ( false !== get_option( self::OPTION_NAME, false ) ) {
			return false;
		}

		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core options table name is trusted.
				self::OPTION_NAME,
				maybe_serialize( self::get_empty_store() ),
				'no'
			)
		);

		wp_cache_delete( self::OPTION_NAME, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'alloptions', 'options' );

		if ( 1 === $inserted ) {
			return true;
		}

		return false;
	}

	/**
	 * Get the settings of a site with no profiles.
	 *
	 * Revision 0 means that no profile has been saved yet.
	 *
	 * @return array{schema_version:int,revision:int,profiles:array<string,array<string,mixed>>} Empty settings.
	 */
	public static function get_empty_store(): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'revision'       => 0,
			'profiles'       => array(),
		);
	}

	/**
	 * Get the starting values for a new profile.
	 *
	 * A saved profile must have exactly these keys, in this order, or it counts as invalid.
	 *
	 * @return array{revision:int,label:string,form_ids:list<int>,destination:array{type:string,id:string},email_source:string,consent_source:string,field_map:array<string,array{source:string,transform:string}>,success_page_id:int,messages:array{pending:string,subscribed:string,existing:string,failed:string}} Default profile.
	 */
	public static function get_profile_defaults(): array {
		return array(
			'revision'        => 0,
			'label'           => '',
			'form_ids'        => array(),
			'destination'     => array(
				'type' => '',
				'id'   => '',
			),
			'email_source'    => '',
			'consent_source'  => '',
			'field_map'       => array(),
			'success_page_id' => 0,
			'messages'        => self::get_default_messages(),
		);
	}

	/**
	 * Read all the saved settings, first saving an empty set if there are none.
	 *
	 * @return array{schema_version:int,revision:int,profiles:array<string,array<string,mixed>>}|\WP_Error Settings, or an error if they aren't in the current format.
	 */
	public static function get_store(): array|\WP_Error {
		self::initialize_store();

		$store = get_option( self::OPTION_NAME, false );

		if ( ! self::is_canonical_store( $store ) ) {
			return self::invalid_store_error();
		}

		return $store;
	}

	/**
	 * Get the saved profiles, or none if the settings aren't valid.
	 *
	 * To tell those two cases apart, call get_store() and check for an error.
	 *
	 * @return array<string,array<string,mixed>> Profiles keyed by UUID.
	 */
	public static function get_profiles(): array {
		$store = self::get_store();

		return is_wp_error( $store ) ? array() : $store['profiles'];
	}

	/**
	 * Get one saved profile, before any filters run.
	 *
	 * @param string $profile_id Immutable profile UUID.
	 * @return array<string,mixed>|null Profile, or null if it doesn't exist.
	 */
	public static function get_profile( $profile_id ): ?array {
		$profile_id = strtolower( (string) $profile_id );

		if ( ! self::is_valid_profile_id( $profile_id ) ) {
			return null;
		}

		$profiles = self::get_profiles();
		$profile  = $profiles[ $profile_id ] ?? null;

		return self::is_canonical_profile( $profile ) ? $profile : null;
	}

	/**
	 * Get a hash of all the settings, so that a health result from before a change isn't reused.
	 *
	 * @return string MD5 hash.
	 */
	public static function get_health_hash(): string {
		$store = self::get_store();

		return md5( wp_json_encode( is_wp_error( $store ) ? array( 'invalid' => true ) : $store ) );
	}

	/**
	 * Create a profile from the fields in step 1 of the editor.
	 *
	 * This is the only change allowed to replace settings in an older or damaged format.
	 * Nothing is carried over from them.
	 *
	 * @param array<string,mixed> $input Name, forms and destination.
	 * @return string|\WP_Error UUID of the new profile, or why it wasn't saved.
	 */
	public static function create_profile( $input ): string|\WP_Error {
		$stage_one = self::sanitize_stage_one( $input );

		if ( is_wp_error( $stage_one ) ) {
			return $stage_one;
		}

		return self::mutate_store(
			static function ( $store ) use ( $stage_one ) {
				$profile_id = self::generate_unique_profile_id( $store['profiles'] );

				if ( is_wp_error( $profile_id ) ) {
					return $profile_id;
				}

				$ownership_error = self::get_form_ownership_error( $store['profiles'], $profile_id, $stage_one['form_ids'] );

				if ( is_wp_error( $ownership_error ) ) {
					return $ownership_error;
				}

				$profile                          = array_replace( self::get_profile_defaults(), $stage_one );
				$profile['revision']              = 1;
				$store['profiles'][ $profile_id ] = $profile;
				++$store['revision'];

				return array(
					'store'  => $store,
					'result' => $profile_id,
				);
			},
			true
		);
	}

	/**
	 * Save step 1 of the editor: the profile's name, forms and destination.
	 *
	 * @param string              $profile_id Immutable profile UUID.
	 * @param int                 $expected_revision Revision the editor was opened with.
	 * @param array<string,mixed> $input Submitted values.
	 * @return int|\WP_Error New revision, or why it wasn't saved.
	 */
	public static function update_profile_stage_one( $profile_id, $expected_revision, $input ): int|\WP_Error {
		$stage_one = self::sanitize_stage_one( $input );

		if ( is_wp_error( $stage_one ) ) {
			return $stage_one;
		}

		return self::update_profile_section( $profile_id, $expected_revision, $stage_one );
	}

	/**
	 * Save step 2 of the editor: the fields, mappings, success page and visitor messages.
	 *
	 * @param string              $profile_id Immutable profile UUID.
	 * @param int                 $expected_revision Revision the editor was opened with.
	 * @param array<string,mixed> $input Submitted values.
	 * @return int|\WP_Error New revision, or why it wasn't saved.
	 */
	public static function update_profile_stage_two( $profile_id, $expected_revision, $input ): int|\WP_Error {
		$stage_two = self::sanitize_stage_two( $input );

		return self::update_profile_section( $profile_id, $expected_revision, $stage_two );
	}

	/**
	 * Delete one profile, unless someone has changed it since the page was opened.
	 *
	 * @param string $profile_id Immutable profile UUID.
	 * @param int    $expected_revision Revision the page was opened with.
	 * @return bool|\WP_Error True, or why it wasn't deleted.
	 */
	public static function delete_profile( $profile_id, $expected_revision ): bool|\WP_Error {
		$profile_id        = strtolower( (string) $profile_id );
		$expected_revision = self::normalize_expected_revision( $expected_revision );

		if ( ! self::is_valid_profile_id( $profile_id ) ) {
			return self::profile_not_found_error();
		}

		if ( is_wp_error( $expected_revision ) ) {
			return $expected_revision;
		}

		return self::mutate_store(
			static function ( $store ) use ( $profile_id, $expected_revision ) {
				$profile = $store['profiles'][ $profile_id ] ?? null;

				if ( ! self::is_canonical_profile( $profile ) ) {
					return self::profile_not_found_error();
				}

				if ( $expected_revision !== (int) $profile['revision'] ) {
					return self::stale_profile_error();
				}

				unset( $store['profiles'][ $profile_id ] );
				++$store['revision'];

				return array(
					'store'  => $store,
					'result' => true,
				);
			}
		);
	}

	/**
	 * Replace the write lock in tests, or restore the normal one.
	 *
	 * @internal
	 *
	 * @param callable|null $factory Returns an OptionMutex. Null restores the default.
	 * @return void
	 */
	public static function set_mutex_factory( $factory = null ): void {
		self::$mutex_factory = is_callable( $factory ) ? $factory : null;
	}

	/**
	 * Replace the UUID generator in tests, or restore the normal one.
	 *
	 * @internal
	 *
	 * @param callable|null $factory Returns a UUID string. Null restores the default.
	 * @return void
	 */
	public static function set_uuid_factory( $factory = null ): void {
		self::$uuid_factory = is_callable( $factory ) ? $factory : null;
	}

	/**
	 * Reduce any value to a sorted list of unique, positive form IDs.
	 *
	 * @param mixed $form_ids Submitted or stored value.
	 * @return list<int> Form IDs in ascending order.
	 */
	public static function normalize_form_ids( $form_ids ): array {
		$form_ids   = is_array( $form_ids ) ? $form_ids : array();
		$normalized = array();

		foreach ( $form_ids as $form_id ) {
			if ( is_bool( $form_id ) || ! is_scalar( $form_id ) || ! preg_match( '/^\d+$/', (string) $form_id ) ) {
				continue;
			}

			$form_id = (int) $form_id;

			if ( 0 < $form_id ) {
				$normalized[ $form_id ] = $form_id;
			}
		}

		ksort( $normalized, SORT_NUMERIC );

		return array_values( $normalized );
	}

	/**
	 * Whether a value is a UUID v4, in either letter case.
	 *
	 * @param string $profile_id Value to check.
	 * @return bool True if it could be a profile UUID.
	 */
	public static function is_valid_profile_id( $profile_id ): bool {
		return 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', strtolower( (string) $profile_id ) );
	}

	/**
	 * Whether an ID belongs to a published saved Jetpack form.
	 *
	 * @param int $form_id Post ID to check.
	 * @return bool True if the form exists and is published.
	 */
	public static function is_valid_published_saved_form( $form_id ): bool {
		$form = get_post( absint( $form_id ) );

		return $form instanceof \WP_Post && 'jetpack_form' === $form->post_type && 'publish' === $form->post_status;
	}

	/**
	 * Whether a saved form contains exactly one Jetpack form block.
	 *
	 * @param int $form_id Saved form ID.
	 * @return bool True if it does.
	 */
	public static function has_valid_saved_form_structure( $form_id ): bool {
		$form = get_post( absint( $form_id ) );

		if ( ! $form instanceof \WP_Post || 'jetpack_form' !== $form->post_type ) {
			return false;
		}

		return 1 === self::count_contact_form_blocks( parse_blocks( (string) $form->post_content ) );
	}

	/**
	 * Replace part of a profile and leave the rest as it was.
	 *
	 * @param string              $profile_id Immutable profile UUID.
	 * @param int                 $expected_revision Revision the editor was opened with.
	 * @param array<string,mixed> $section Sanitized values to replace.
	 * @return int|\WP_Error New revision, or why it wasn't saved.
	 */
	private static function update_profile_section( $profile_id, $expected_revision, array $section ): int|\WP_Error {
		$profile_id        = strtolower( (string) $profile_id );
		$expected_revision = self::normalize_expected_revision( $expected_revision );

		if ( ! self::is_valid_profile_id( $profile_id ) ) {
			return self::profile_not_found_error();
		}

		if ( is_wp_error( $expected_revision ) ) {
			return $expected_revision;
		}

		return self::mutate_store(
			static function ( $store ) use ( $profile_id, $expected_revision, $section ) {
				$profile = $store['profiles'][ $profile_id ] ?? null;

				if ( ! self::is_canonical_profile( $profile ) ) {
					return self::profile_not_found_error();
				}

				if ( $expected_revision !== (int) $profile['revision'] ) {
					return self::stale_profile_error();
				}

				if ( array_key_exists( 'form_ids', $section ) ) {
					$ownership_error = self::get_form_ownership_error( $store['profiles'], $profile_id, $section['form_ids'] );

					if ( is_wp_error( $ownership_error ) ) {
						return $ownership_error;
					}
				}

				$profile = array_replace( $profile, $section );
				++$profile['revision'];
				$store['profiles'][ $profile_id ] = $profile;
				++$store['revision'];

				return array(
					'store'  => $store,
					'result' => $profile['revision'],
				);
			}
		);
	}

	/**
	 * Change the settings while holding the write lock.
	 *
	 * The latest settings are read after the lock is taken, so that two people saving different
	 * profiles at the same time don't undo each other's changes.
	 *
	 * @param callable $callback Takes the current settings. Returns the new `store` and a `result`, or a WP_Error to cancel.
	 * @param bool     $allow_malformed Whether to replace settings that aren't valid with an empty set.
	 * @return mixed The callback's `result`, or a WP_Error if nothing was saved.
	 */
	private static function mutate_store( callable $callback, bool $allow_malformed = false ): mixed {
		$mutex = self::get_mutex();
		$token = $mutex->acquire();

		if ( is_wp_error( $token ) ) {
			return $token;
		}

		try {
			wp_cache_delete( self::OPTION_NAME, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			$store = get_option( self::OPTION_NAME, false );

			if ( ! self::is_canonical_store( $store ) ) {
				if ( ! $allow_malformed ) {
					return self::invalid_store_error();
				}

				$store = self::get_empty_store();
			}

			$mutation = call_user_func( $callback, $store );

			if ( is_wp_error( $mutation ) ) {
				return $mutation;
			}

			if ( ! is_array( $mutation ) || ! isset( $mutation['store'] ) || ! array_key_exists( 'result', $mutation ) || ! self::is_canonical_store( $mutation['store'] ) ) {
				return new \WP_Error( 'ran_emailoctopus_jetpack_forms_mutation_invalid', __( 'The profile settings change produced an invalid store and was not saved.', 'ran-emailoctopus-jetpack-forms' ) );
			}

			// This check must remain immediately adjacent to update_option().
			if ( ! $mutex->is_owner( $token ) ) {
				return new \WP_Error( 'ran_emailoctopus_jetpack_forms_lock_lost', __( 'The settings write lock expired before the change could be saved. Please retry.', 'ran-emailoctopus-jetpack-forms' ) );
			}
			if ( ! update_option( self::OPTION_NAME, $mutation['store'], false ) ) {
				return new \WP_Error( 'ran_emailoctopus_jetpack_forms_store_save_failed', __( 'The integration profile could not be saved. No changes were applied.', 'ran-emailoctopus-jetpack-forms' ) );
			}

			return $mutation['result'];
		} finally {
			$mutex->release( $token );
		}
	}

	/**
	 * Get the write lock, or the one a test supplied.
	 *
	 * @return OptionMutex Lock.
	 */
	private static function get_mutex(): OptionMutex {
		if ( is_callable( self::$mutex_factory ) ) {
			$mutex = call_user_func( self::$mutex_factory, self::LOCK_OPTION_NAME );

			if ( $mutex instanceof OptionMutex ) {
				return $mutex;
			}
		}

		return new OptionMutex( self::LOCK_OPTION_NAME );
	}

	/**
	 * Generate a UUID that no saved profile uses, trying up to three times.
	 *
	 * @param array<string,array<string,mixed>> $profiles Saved profiles.
	 * @return string|\WP_Error UUID, or an error if none could be generated.
	 */
	private static function generate_unique_profile_id( array $profiles ): string|\WP_Error {
		$factory = is_callable( self::$uuid_factory ) ? self::$uuid_factory : 'wp_generate_uuid4';

		for ( $attempt = 0; 3 > $attempt; ++$attempt ) {
			$profile_id = strtolower( (string) call_user_func( $factory ) );

			if ( self::is_valid_profile_id( $profile_id ) && ! array_key_exists( $profile_id, $profiles ) ) {
				return $profile_id;
			}
		}

		return new \WP_Error( 'ran_emailoctopus_jetpack_forms_profile_id_invalid', __( 'A unique profile identifier could not be generated.', 'ran-emailoctopus-jetpack-forms' ) );
	}

	/**
	 * Read the revision an editor was opened with, accepting only a positive whole number.
	 *
	 * @param mixed $revision Submitted revision.
	 * @return int|\WP_Error Revision, or an error if it isn't valid.
	 */
	private static function normalize_expected_revision( mixed $revision ): int|\WP_Error {
		if ( is_int( $revision ) && 0 < $revision ) {
			return $revision;
		}

		if ( is_string( $revision ) && 1 === preg_match( '/^[1-9]\d*$/', $revision ) ) {
			return (int) $revision;
		}

		return new \WP_Error( 'ran_emailoctopus_jetpack_forms_profile_revision_invalid', __( 'The submitted profile revision is invalid.', 'ran-emailoctopus-jetpack-forms' ) );
	}

	/**
	 * Clean the values from step 1 of the editor, and require a name.
	 *
	 * @param mixed $input Submitted values.
	 * @return array{label:string,form_ids:list<int>,destination:array{type:string,id:string}}|\WP_Error Clean values, or an error if the name is missing.
	 */
	private static function sanitize_stage_one( mixed $input ): array|\WP_Error {
		$input = is_array( $input ) ? $input : array();
		$label = sanitize_text_field( (string) ( $input['label'] ?? '' ) );

		if ( '' === $label ) {
			return new \WP_Error( 'ran_emailoctopus_jetpack_forms_profile_label_required', __( 'Enter a profile name before saving.', 'ran-emailoctopus-jetpack-forms' ) );
		}

		return array(
			'label'       => $label,
			'form_ids'    => self::normalize_form_ids( $input['form_ids'] ?? array() ),
			'destination' => self::sanitize_destination( $input['destination'] ?? array() ),
		);
	}

	/**
	 * Clean the values from step 2 of the editor.
	 *
	 * @param mixed $input Submitted values.
	 * @return array{email_source:string,consent_source:string,field_map:array<int|string,array{source:string,transform:string}>,success_page_id:int,messages:array{pending:string,subscribed:string,existing:string,failed:string}} Clean values.
	 */
	private static function sanitize_stage_two( mixed $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$messages = is_array( $input['messages'] ?? null ) ? $input['messages'] : array();

		return array(
			'email_source'    => self::normalize_source_key( $input['email_source'] ?? '' ),
			'consent_source'  => self::normalize_source_key( $input['consent_source'] ?? '' ),
			'field_map'       => self::sanitize_field_map( $input['field_map'] ?? array() ),
			'success_page_id' => absint( $input['success_page_id'] ?? 0 ),
			'messages'        => array(
				'pending'    => sanitize_textarea_field( (string) ( $messages['pending'] ?? '' ) ),
				'subscribed' => sanitize_textarea_field( (string) ( $messages['subscribed'] ?? '' ) ),
				'existing'   => sanitize_textarea_field( (string) ( $messages['existing'] ?? '' ) ),
				'failed'     => sanitize_textarea_field( (string) ( $messages['failed'] ?? '' ) ),
			),
		);
	}

	/**
	 * Clean a destination, clearing it unless it has both a known type and an ID.
	 *
	 * @param mixed $destination Submitted or stored value.
	 * @return array{type:string,id:string} Destination of type `form` or `list`, or two empty strings.
	 */
	private static function sanitize_destination( mixed $destination ): array {
		$destination = is_array( $destination ) ? $destination : array();
		$type        = sanitize_key( (string) ( $destination['type'] ?? '' ) );
		$id          = sanitize_text_field( (string) ( $destination['id'] ?? '' ) );

		if ( ! in_array( $type, array( 'form', 'list' ), true ) || '' === $id ) {
			return array(
				'type' => '',
				'id'   => '',
			);
		}

		return array(
			'type' => $type,
			'id'   => $id,
		);
	}

	/**
	 * Clean the field mappings, dropping any without a field to send.
	 *
	 * @param mixed $input Submitted or stored value.
	 * @return array<int|string,array{source:string,transform:string}> Mappings keyed by EmailOctopus tag.
	 */
	private static function sanitize_field_map( mixed $input ): array {
		$input     = is_array( $input ) ? $input : array();
		$field_map = array();

		foreach ( $input as $tag => $mapping ) {
			if ( ! is_array( $mapping ) ) {
				continue;
			}

			$tag       = sanitize_text_field( (string) $tag );
			$source    = self::normalize_source_key( $mapping['source'] ?? '' );
			$transform = sanitize_key( (string) ( $mapping['transform'] ?? 'as_is' ) );

			if ( '' === $tag || '' === $source ) {
				continue;
			}

			if ( ! in_array( $transform, self::TRANSFORMS, true ) ) {
				$transform = 'as_is';
			}

			$field_map[ $tag ] = array(
				'source'    => $source,
				'transform' => $transform,
			);
		}

		return $field_map;
	}

	/**
	 * Turn a field key into the plain form used to compare them.
	 *
	 * @param mixed $value Submitted or stored key.
	 * @return string Lowercase key with underscores.
	 */
	private static function normalize_source_key( mixed $value ): string {
		$value = strtolower( trim( (string) $value ) );
		$value = preg_replace( '/[^a-z0-9]+/', '_', $value );

		return is_string( $value ) ? trim( $value, '_' ) : '';
	}

	/**
	 * Check that no other profile already has one of these forms.
	 *
	 * @param array<string,array<string,mixed>> $profiles Saved profiles.
	 * @param string                            $profile_id Profile being saved.
	 * @param array<int,int>                    $form_ids Forms it asks for.
	 * @return true|\WP_Error True, or an error that names the other profile.
	 */
	private static function get_form_ownership_error( array $profiles, string $profile_id, array $form_ids ): bool|\WP_Error {
		foreach ( self::normalize_form_ids( $form_ids ) as $form_id ) {
			foreach ( $profiles as $other_profile_id => $other_profile ) {
				if ( $profile_id === $other_profile_id || ! is_array( $other_profile ) ) {
					continue;
				}

				if ( in_array( $form_id, self::normalize_form_ids( $other_profile['form_ids'] ?? array() ), true ) ) {
					return new \WP_Error(
						'ran_emailoctopus_jetpack_forms_form_already_assigned',
						sprintf(
							/* translators: 1: saved Jetpack form ID, 2: profile label. */
							__( 'Saved form #%1$d is already assigned to “%2$s”. Remove it there before assigning it to this profile.', 'ran-emailoctopus-jetpack-forms' ),
							$form_id,
							sanitize_text_field( (string) ( $other_profile['label'] ?? $other_profile_id ) )
						)
					);
				}
			}
		}

		return true;
	}

	/**
	 * Whether saved settings are exactly in the current format. One bad profile makes all of them invalid.
	 *
	 * @param mixed $store Value to check.
	 * @return bool True if they can be used.
	 */
	private static function is_canonical_store( mixed $store ): bool {
		if ( ! is_array( $store ) || array( 'schema_version', 'revision', 'profiles' ) !== array_keys( $store ) || self::SCHEMA_VERSION !== ( $store['schema_version'] ?? null ) || ! isset( $store['revision'], $store['profiles'] ) || ! is_int( $store['revision'] ) || 0 > $store['revision'] || ! is_array( $store['profiles'] ) ) {
			return false;
		}

		foreach ( $store['profiles'] as $profile_id => $profile ) {
			if ( strtolower( (string) $profile_id ) !== $profile_id || ! self::is_valid_profile_id( $profile_id ) || ! self::is_canonical_profile( $profile ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether a saved profile is exactly in the current format.
	 *
	 * It may still name a form or page that no longer exists, so that the problem can be shown.
	 *
	 * @param mixed $profile Value to check.
	 * @return bool True if it can be used.
	 */
	private static function is_canonical_profile( mixed $profile ): bool {
		if ( ! is_array( $profile ) ) {
			return false;
		}

		$required = array_keys( self::get_profile_defaults() );

		if ( array_keys( $profile ) !== $required ) {
			return false;
		}

		$destination = self::sanitize_destination( $profile['destination'] );
		$field_map   = self::sanitize_field_map( $profile['field_map'] );
		$messages    = $profile['messages'];

		if ( ! is_array( $messages ) || array( 'pending', 'subscribed', 'existing', 'failed' ) !== array_keys( $messages ) ) {
			return false;
		}

		foreach ( $messages as $message ) {
			if ( ! is_string( $message ) || sanitize_textarea_field( $message ) !== $message ) {
				return false;
			}
		}

		return is_int( $profile['revision'] )
			&& 0 < $profile['revision']
			&& is_string( $profile['label'] )
			&& '' !== $profile['label']
			&& sanitize_text_field( $profile['label'] ) === $profile['label']
			&& is_array( $profile['form_ids'] )
			&& self::normalize_form_ids( $profile['form_ids'] ) === $profile['form_ids']
			&& is_array( $profile['destination'] )
			&& $destination === $profile['destination']
			&& is_string( $profile['email_source'] )
			&& self::normalize_source_key( $profile['email_source'] ) === $profile['email_source']
			&& is_string( $profile['consent_source'] )
			&& self::normalize_source_key( $profile['consent_source'] ) === $profile['consent_source']
			&& is_array( $profile['field_map'] )
			&& $field_map === $profile['field_map']
			&& is_int( $profile['success_page_id'] )
			&& 0 <= $profile['success_page_id'];
	}

	/**
	 * Count the Jetpack form blocks, including those inside other blocks.
	 *
	 * @param array<int,array<string,mixed>> $blocks Parsed blocks.
	 * @return int Number of form blocks.
	 */
	private static function count_contact_form_blocks( $blocks ): int {
		$count = 0;

		foreach ( $blocks as $block ) {
			if ( 'jetpack/contact-form' === ( $block['blockName'] ?? '' ) ) {
				++$count;
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$count += self::count_contact_form_blocks( $block['innerBlocks'] );
			}
		}

		return $count;
	}

	/**
	 * Get the messages a new profile starts with, in the site's language.
	 *
	 * @return array{pending:string,subscribed:string,existing:string,failed:string} Messages keyed by signup result.
	 */
	private static function get_default_messages(): array {
		return array(
			'pending'    => __( 'There’s one more step: please confirm your subscription using the email we’ve just sent you.', 'ran-emailoctopus-jetpack-forms' ),
			'subscribed' => __( 'You’re now subscribed to our newsletter.', 'ran-emailoctopus-jetpack-forms' ),
			'existing'   => __( 'This email address has already been registered. If you have not yet confirmed your subscription, use the confirmation email you received earlier.', 'ran-emailoctopus-jetpack-forms' ),
			'failed'     => __( 'Your message has been sent, but we could not add you to the newsletter. Please try again later.', 'ran-emailoctopus-jetpack-forms' ),
		);
	}

	/**
	 * Build the error for settings that aren't in the current format.
	 *
	 * @return \WP_Error Error.
	 */
	private static function invalid_store_error(): \WP_Error {
		return new \WP_Error( 'ran_emailoctopus_jetpack_forms_store_invalid', __( 'The stored integration settings do not use the current profile schema. Create a profile to replace them.', 'ran-emailoctopus-jetpack-forms' ) );
	}

	/**
	 * Build the error for a profile that no longer exists.
	 *
	 * @return \WP_Error Error.
	 */
	private static function profile_not_found_error(): \WP_Error {
		return new \WP_Error( 'ran_emailoctopus_jetpack_forms_profile_not_found', __( 'That integration profile no longer exists.', 'ran-emailoctopus-jetpack-forms' ) );
	}

	/**
	 * Build the error for a profile that someone changed after the editor was opened.
	 *
	 * @return \WP_Error Error.
	 */
	private static function stale_profile_error(): \WP_Error {
		return new \WP_Error( 'ran_emailoctopus_jetpack_forms_profile_conflict', __( 'This profile changed after the editor was opened. Reload it and apply your changes again.', 'ran-emailoctopus-jetpack-forms' ) );
	}
}

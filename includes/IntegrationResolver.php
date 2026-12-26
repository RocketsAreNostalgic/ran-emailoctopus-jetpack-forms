<?php
/**
 * Integration profile resolution and routing gates.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

namespace RAN\EmailOctopusJetpackForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds the profile that owns a form, and decides whether it may act on it.
 */
final class IntegrationResolver {
	/**
	 * Jetpack class that records which saved form a submission came from.
	 */
	const FEEDBACK_CLASS = '\\Automattic\\Jetpack\\Forms\\ContactForm\\Feedback';

	/**
	 * Load one profile, with the settings that filters leave in effect.
	 *
	 * @param string $profile_id Immutable profile UUID.
	 * @return IntegrationProfile|null Profile, or null if it doesn't exist or isn't valid.
	 */
	public static function get_profile( $profile_id ): ?IntegrationProfile {
		$profile_id = strtolower( (string) $profile_id );
		$stored     = Settings::get_profile( $profile_id );

		if ( null === $stored ) {
			return null;
		}

		return new IntegrationProfile( $profile_id, $stored, self::get_effective_configuration( $profile_id, $stored ) );
	}

	/**
	 * Load every valid profile.
	 *
	 * @return array<string,IntegrationProfile> Profiles keyed by UUID. Empty if the saved settings aren't valid.
	 */
	public static function get_profiles(): array {
		$resolved = array();

		foreach ( Settings::get_profiles() as $profile_id => $stored ) {
			$profile = self::get_profile( $profile_id );

			if ( null !== $profile ) {
				$resolved[ $profile_id ] = $profile;
			}
		}

		return $resolved;
	}

	/**
	 * Find the one profile that owns a form.
	 *
	 * If damaged settings give a form two owners, neither is used, so nobody is added to
	 * the wrong list. Other forms aren't affected.
	 *
	 * @param int $form_id Saved Jetpack form ID.
	 * @return IntegrationProfile|null Owner, or null if the form has none or more than one.
	 */
	public static function get_profile_for_form_id( $form_id ): ?IntegrationProfile {
		$owners = self::get_profile_ids_for_form_id( $form_id );

		return 1 === count( $owners ) ? self::get_profile( $owners[0] ) : null;
	}

	/**
	 * Get every profile that claims a form, so that a conflict can be found and reported.
	 *
	 * @param int $form_id Saved Jetpack form ID.
	 * @return list<string> Profile UUIDs.
	 */
	public static function get_profile_ids_for_form_id( $form_id ): array {
		$form_id = absint( $form_id );
		$owners  = array();

		if ( 0 === $form_id ) {
			return $owners;
		}

		foreach ( Settings::get_profiles() as $profile_id => $profile ) {
			if ( in_array( $form_id, Settings::normalize_form_ids( $profile['form_ids'] ?? array() ), true ) ) {
				$owners[] = $profile_id;
			}
		}

		return $owners;
	}

	/**
	 * Whether this version of Jetpack records which saved form a submission came from.
	 *
	 * Without that record a submission can't be matched to a profile, so the plugin does nothing.
	 *
	 * @return bool True if Jetpack can identify the form.
	 */
	public static function supports_portable_forms(): bool {
		return class_exists( self::FEEDBACK_CLASS ) && method_exists( self::FEEDBACK_CLASS, 'get_form_id' ); // @phpstan-ignore function.alreadyNarrowedType (Analysis sees the test double. Older Jetpack versions lack this method.)
	}

	/**
	 * Another name for supports_portable_forms().
	 *
	 * @return bool True if Jetpack can identify the form.
	 */
	public static function has_portable_capability(): bool {
		return self::supports_portable_forms();
	}

	/**
	 * Whether at least one form is ready to be handled by its profile.
	 *
	 * @return bool True if a form is ready.
	 */
	public static function is_portable_available(): bool {
		return '' === self::get_portability_reason();
	}

	/**
	 * Another name for is_portable_available().
	 *
	 * @return bool True if a form is ready.
	 */
	public static function is_portable(): bool {
		return self::is_portable_available();
	}

	/**
	 * Explain why no form is ready to be handled by its profile.
	 *
	 * @return string Reason code from the last form checked, or an empty string if a form is ready.
	 */
	public static function get_portability_reason(): string {
		if ( ! self::supports_portable_forms() ) {
			return 'feedback_identity_unavailable';
		}

		$profiles = self::get_profiles();

		if ( empty( $profiles ) ) {
			return 'profile_not_configured';
		}

		$first_reason = 'target_not_selected';

		foreach ( $profiles as $profile ) {
			if ( empty( $profile->get_form_ids() ) ) {
				continue;
			}

			foreach ( $profile->get_form_ids() as $form_id ) {
				$reason = self::get_target_form_reason( $form_id, $profile->get_id() );

				if ( '' === $reason ) {
					return '';
				}

				$first_reason = $reason;
			}
		}

		return $first_reason;
	}

	/**
	 * Explain why a form can't be handled by its profile.
	 *
	 * Everything that acts on a submission relies on this check. It covers who owns the form,
	 * the success page, and whether the form is published and has exactly one form block.
	 *
	 * @param int    $form_id Saved Jetpack form ID.
	 * @param string $profile_id Profile expected to own the form. Leave empty to accept any owner.
	 * @return string Reason code, or an empty string if the form is ready.
	 */
	public static function get_target_form_reason( $form_id, $profile_id = '' ): string {
		$form_id = absint( $form_id );
		$owners  = self::get_profile_ids_for_form_id( $form_id );

		if ( 1 < count( $owners ) ) {
			return 'target_ownership_conflict';
		}

		if ( empty( $owners ) ) {
			return 'target_not_selected';
		}

		$owner_id = $owners[0];

		if ( '' !== $profile_id && strtolower( (string) $profile_id ) !== $owner_id ) {
			return 'target_profile_mismatch';
		}

		$profile = self::get_profile( $owner_id );

		if ( null === $profile ) {
			return 'profile_not_configured';
		}

		if ( ! self::supports_portable_forms() ) {
			return 'feedback_identity_unavailable';
		}

		$success_page = get_post( $profile->get_success_page_id() );

		if ( ! $success_page instanceof \WP_Post || 'page' !== $success_page->post_type || 'publish' !== $success_page->post_status ) {
			return 'success_destination_unavailable';
		}

		if ( '' === (string) ( $profile->get_configuration()['success_url'] ?? '' ) ) {
			return 'success_destination_unavailable';
		}

		$form = get_post( $form_id );

		if ( ! $form instanceof \WP_Post ) {
			return 'target_missing';
		}

		if ( 'jetpack_form' !== $form->post_type ) {
			return 'target_wrong_type';
		}

		if ( 'publish' !== $form->post_status ) {
			return 'target_not_published';
		}

		if ( ! Settings::has_valid_saved_form_structure( $form_id ) ) {
			return 'target_invalid_structure';
		}

		return '';
	}

	/**
	 * Whether a form is ready to be handled by its profile.
	 *
	 * @param int    $form_id Saved Jetpack form ID.
	 * @param string $profile_id Profile expected to own the form. Leave empty to accept any owner.
	 * @return bool True if the form is ready.
	 */
	public static function is_routing_eligible_form_id( $form_id, $profile_id = '' ): bool {
		return '' === self::get_target_form_reason( $form_id, $profile_id );
	}

	/**
	 * Whether a form can send signups to EmailOctopus.
	 *
	 * The form must be ready, its profile must have a destination, and every field the profile
	 * uses must be on the form. This says nothing about whether a visitor agreed to sign up.
	 *
	 * @param int    $form_id Saved Jetpack form ID.
	 * @param string $profile_id Profile expected to own the form. Leave empty to use the owner.
	 * @return bool True if signups can be sent.
	 */
	public static function is_subscription_eligible_form_id( $form_id, $profile_id = '' ): bool {
		$profile = '' === $profile_id ? self::get_profile_for_form_id( $form_id ) : self::get_profile( $profile_id );

		if ( null === $profile || ! self::is_routing_eligible_form_id( $form_id, $profile->get_id() ) ) {
			return false;
		}

		$configuration = $profile->get_configuration();

		if ( '' === trim( (string) ( $configuration['emailoctopus_form_id'] ?? '' ) ) && '' === trim( (string) ( $configuration['emailoctopus_list_id'] ?? '' ) ) ) {
			return false;
		}

		$compatibility = EmailOctopusFieldMapper::get_subscription_compatibility( $profile->get_form_ids(), $configuration );

		return ! empty( $compatibility[ absint( $form_id ) ]['eligible'] );
	}

	/**
	 * Work out the settings to act on, by running the plugin's six filters on the saved profile.
	 *
	 * @param string              $profile_id Immutable profile UUID, passed to each filter.
	 * @param array<string,mixed> $stored Profile as saved.
	 * @return array{destination:array{type:string,id:string},success_page_id:int,success_url:string,emailoctopus_form_id:string,emailoctopus_list_id:string,emailoctopus_email_source:string,emailoctopus_field_map:array<mixed>,newsletter_source:string,emailoctopus_pending_message:string,emailoctopus_subscribed_message:string,emailoctopus_existing_message:string,emailoctopus_failure_message:string} Effective settings.
	 */
	private static function get_effective_configuration( string $profile_id, array $stored ): array {
		$destination = is_array( $stored['destination'] ?? null ) ? $stored['destination'] : array();
		$type        = (string) ( $destination['type'] ?? '' );
		$id          = (string) ( $destination['id'] ?? '' );
		$form_id     = 'form' === $type ? $id : '';
		$list_id     = 'list' === $type ? $id : '';
		$page_id     = absint( $stored['success_page_id'] ?? 0 );
		$success_url = 0 < $page_id ? get_permalink( $page_id ) : false;
		$messages    = is_array( $stored['messages'] ?? null ) ? $stored['messages'] : array();

		$form_id = (string) apply_filters( 'ran_emailoctopus_jetpack_forms_emailoctopus_form_id', $form_id, $profile_id );
		$list_id = (string) apply_filters( 'ran_emailoctopus_jetpack_forms_emailoctopus_list_id', $list_id, $profile_id );

		return array(
			'destination'                     => array(
				'type' => $type,
				'id'   => $id,
			),
			'success_page_id'                 => $page_id,
			'success_url'                     => (string) apply_filters( 'ran_emailoctopus_jetpack_forms_contact_success_url', $success_url ? $success_url : '', $profile_id ),
			'emailoctopus_form_id'            => $form_id,
			'emailoctopus_list_id'            => $list_id,
			'emailoctopus_email_source'       => (string) apply_filters( 'ran_emailoctopus_jetpack_forms_emailoctopus_email_source', (string) ( $stored['email_source'] ?? '' ), $profile_id ),
			'emailoctopus_field_map'          => (array) apply_filters( 'ran_emailoctopus_jetpack_forms_emailoctopus_field_map', (array) ( $stored['field_map'] ?? array() ), $profile_id ),
			'newsletter_source'               => (string) apply_filters( 'ran_emailoctopus_jetpack_forms_newsletter_source', (string) ( $stored['consent_source'] ?? '' ), $profile_id ),
			'emailoctopus_pending_message'    => sanitize_textarea_field( (string) ( $messages['pending'] ?? '' ) ),
			'emailoctopus_subscribed_message' => sanitize_textarea_field( (string) ( $messages['subscribed'] ?? '' ) ),
			'emailoctopus_existing_message'   => sanitize_textarea_field( (string) ( $messages['existing'] ?? '' ) ),
			'emailoctopus_failure_message'    => sanitize_textarea_field( (string) ( $messages['failed'] ?? '' ) ),
		);
	}
}

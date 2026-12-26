<?php
/**
 * EmailOctopus field mapping helpers.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

namespace RAN\EmailOctopusJetpackForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps submitted Jetpack form fields to EmailOctopus list fields.
 */
final class EmailOctopusFieldMapper {
	/**
	 * Jetpack field types that can represent a newsletter opt-in.
	 *
	 * @var array<int,string>
	 */
	const NEWSLETTER_SOURCE_FIELD_TYPES = array( 'checkbox', 'consent' );

	/**
	 * Jetpack field types that can supply EmailOctopus email_address.
	 *
	 * @var array<int,string>
	 */
	const EMAIL_SOURCE_FIELD_TYPES = array( 'email' );

	/**
	 * Get the ways a submitted value can be changed before it's sent.
	 *
	 * @return array<string,string> Translated labels keyed by transform.
	 */
	public static function get_transform_options(): array {
		return array(
			'as_is'           => __( 'No transform', 'ran-emailoctopus-jetpack-forms' ),
			'first_word'      => __( 'Use first word only', 'ran-emailoctopus-jetpack-forms' ),
			'remaining_words' => __( 'Use everything after first word', 'ran-emailoctopus-jetpack-forms' ),
			'lowercase'       => __( 'Send lowercase', 'ran-emailoctopus-jetpack-forms' ),
		);
	}

	/**
	 * Get the fields that every selected form has in common, for the mapping menus.
	 *
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @return list<array{key:string,label:string,type:string,consent_type:string,ambiguous:string}> Fields.
	 */
	public static function get_source_fields( $form_ids ): array {
		return self::get_source_fields_for_saved_forms( $form_ids );
	}

	/**
	 * List the fields found on each selected form.
	 *
	 * A form that is unavailable or invalid keeps its place with no fields, so the health
	 * check can still name it.
	 *
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @return array<int,list<array{key:string,label:string,type:string,consent_type:string,ambiguous:string}>> Fields keyed by form ID.
	 */
	public static function get_source_field_matrix( $form_ids ): array {
		$form_ids = Settings::normalize_form_ids( $form_ids );
		$matrix   = array();

		foreach ( $form_ids as $form_id ) {
			$matrix[ $form_id ] = self::get_source_fields_for_saved_form( $form_id );
		}

		return $matrix;
	}

	/**
	 * Get the fields that have the same key and type on every valid form.
	 *
	 * A key that two fields on one form share is left out, because it can't say which is meant.
	 *
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @return list<array{key:string,label:string,type:string,consent_type:string,ambiguous:string}> Fields.
	 */
	public static function get_source_fields_for_saved_forms( $form_ids ): array {
		return self::get_compatible_source_fields( $form_ids, array(), false );
	}

	/**
	 * Get the fields on one saved Jetpack form.
	 *
	 * `ambiguous` is `1` if two fields on the form have the same key, otherwise `0`.
	 *
	 * @param int $form_id Saved Jetpack form ID.
	 * @return list<array{key:string,label:string,type:string,consent_type:string,ambiguous:string}> Fields, or none if the form isn't published or valid.
	 */
	public static function get_source_fields_for_saved_form( $form_id ): array {
		$form = get_post( absint( $form_id ) );

		if ( ! $form instanceof \WP_Post || 'jetpack_form' !== $form->post_type || 'publish' !== $form->post_status || ! Settings::has_valid_saved_form_structure( $form_id ) ) {
			return array();
		}

		return self::get_source_fields_from_content( (string) $form->post_content );
	}

	/**
	 * Get the fields that can record a visitor's consent.
	 *
	 * An implicit Jetpack consent field means submitting the form subscribes the
	 * visitor. It is valid only when an administrator deliberately selects it for
	 * a newsletter signup form. Radio and select fields need an affirmative
	 * option to be configured separately, so they are not supported.
	 *
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @return list<array{key:string,label:string,type:string,consent_type:string,ambiguous:string}> Checkbox and consent fields.
	 */
	public static function get_newsletter_source_fields( $form_ids ): array {
		return self::get_newsletter_source_fields_for_saved_forms( $form_ids );
	}

	/**
	 * Get the consent fields that every valid form has in common.
	 *
	 * A checkbox on one form matches a consent field on another if they have the same key.
	 *
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @return list<array{key:string,label:string,type:string,consent_type:string,ambiguous:string}> Checkbox and consent fields.
	 */
	public static function get_newsletter_source_fields_for_saved_forms( $form_ids ): array {
		return self::get_compatible_source_fields( $form_ids, self::NEWSLETTER_SOURCE_FIELD_TYPES, true );
	}

	/**
	 * Get the fields on one saved form that can record a visitor's consent.
	 *
	 * @param int $form_id Saved Jetpack form ID.
	 * @return list<array{key:string,label:string,type:string,consent_type:string,ambiguous:string}> Checkbox and consent fields.
	 */
	public static function get_newsletter_source_fields_for_saved_form( $form_id ): array {
		return array_values(
			array_filter(
				self::get_source_fields_for_saved_form( $form_id ),
				array( __CLASS__, 'is_supported_newsletter_source_field' )
			)
		);
	}

	/**
	 * Get the fields that can supply the address to sign up.
	 *
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @return list<array{key:string,label:string,type:string,consent_type:string,ambiguous:string}> Email fields.
	 */
	public static function get_email_source_fields( $form_ids ): array {
		return self::get_email_source_fields_for_saved_forms( $form_ids );
	}

	/**
	 * Get the email fields that every valid form has in common.
	 *
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @return list<array{key:string,label:string,type:string,consent_type:string,ambiguous:string}> Email fields.
	 */
	public static function get_email_source_fields_for_saved_forms( $form_ids ): array {
		return self::get_compatible_source_fields( $form_ids, self::EMAIL_SOURCE_FIELD_TYPES, false );
	}

	/**
	 * Get the email fields on one saved form.
	 *
	 * @param int $form_id Saved Jetpack form ID.
	 * @return list<array{key:string,label:string,type:string,consent_type:string,ambiguous:string}> Email fields.
	 */
	public static function get_email_source_fields_for_saved_form( $form_id ): array {
		return array_values(
			array_filter(
				self::get_source_fields_for_saved_form( $form_id ),
				array( __CLASS__, 'is_supported_email_source_field' )
			)
		);
	}

	/**
	 * Whether a field can record consent: a checkbox or consent field with a key of its own.
	 *
	 * @param array<string,string> $field Field found on a form.
	 * @return bool True if it can be used.
	 */
	public static function is_supported_newsletter_source_field( $field ): bool {
		return empty( $field['ambiguous'] ) && in_array( (string) ( $field['type'] ?? '' ), self::NEWSLETTER_SOURCE_FIELD_TYPES, true );
	}

	/**
	 * Whether a field can supply the address to sign up: an email field with a key of its own.
	 *
	 * @param array<string,string> $field Field found on a form.
	 * @return bool True if it can be used.
	 */
	public static function is_supported_email_source_field( $field ): bool {
		return empty( $field['ambiguous'] ) && in_array( (string) ( $field['type'] ?? '' ), self::EMAIL_SOURCE_FIELD_TYPES, true );
	}

	/**
	 * Check, form by form, that every field a profile uses is there and has the right type.
	 *
	 * One form that fails can't send signups, but the profile's other forms still can.
	 *
	 * @param array<int,int>      $form_ids Saved form IDs.
	 * @param array<string,mixed> $configuration Effective profile settings.
	 * @return array<int,array{eligible:bool,routing_reason:string,reasons:list<string>,source_failures:list<array{kind:string,tag:string,source:string,reason:string,expected_type:string,actual_type:string}>}> Results keyed by form ID.
	 */
	public static function get_subscription_compatibility( $form_ids, $configuration ): array {
		$form_ids      = Settings::normalize_form_ids( $form_ids );
		$configuration = is_array( $configuration ) ? $configuration : array();
		$matrix        = self::get_source_field_matrix( $form_ids );
		$email_source  = self::normalize_source_key( (string) ( $configuration['emailoctopus_email_source'] ?? '' ) );
		$newsletter    = self::normalize_source_key( (string) ( $configuration['newsletter_source'] ?? '' ) );
		$field_map     = is_array( $configuration['emailoctopus_field_map'] ?? null ) ? $configuration['emailoctopus_field_map'] : array();
		$custom_types  = self::get_expected_custom_source_types( $form_ids, $matrix, $field_map );
		$results       = array();

		foreach ( $form_ids as $form_id ) {
			$routing_reason = IntegrationResolver::get_target_form_reason( $form_id );
			$failures       = array();
			$reasons        = array();

			if ( '' !== $routing_reason ) {
				$reasons[] = 'routing_ineligible';
			} else {
				$email_failure = self::get_source_failure( $matrix[ $form_id ], 'email', '', $email_source, self::EMAIL_SOURCE_FIELD_TYPES, '' );

				if ( null !== $email_failure ) {
					$failures[] = $email_failure;
					$reasons[]  = 'missing' === $email_failure['reason'] ? 'email_source_missing' : 'email_source_invalid';
				}

				$newsletter_failure = self::get_source_failure( $matrix[ $form_id ], 'newsletter', '', $newsletter, self::NEWSLETTER_SOURCE_FIELD_TYPES, '' );

				if ( null !== $newsletter_failure ) {
					$failures[] = $newsletter_failure;
					$reasons[]  = 'missing' === $newsletter_failure['reason'] ? 'newsletter_source_missing' : 'newsletter_source_invalid';
				}

				foreach ( $field_map as $tag => $mapping ) {
					if ( ! is_array( $mapping ) ) {
						continue;
					}

					$source = self::normalize_source_key( (string) ( $mapping['source'] ?? '' ) );

					if ( '' === $source ) {
						continue;
					}

					$expected_type = (string) ( $custom_types[ $source ] ?? '' );
					$failure       = self::get_source_failure( $matrix[ $form_id ], 'custom', sanitize_text_field( (string) $tag ), $source, array(), $expected_type );

					if ( null === $failure ) {
						continue;
					}

					$failures[] = $failure;
					$reasons[]  = 'missing' === $failure['reason'] ? 'custom_source_missing' : ( 'type_mismatch' === $failure['reason'] ? 'custom_source_type_mismatch' : 'custom_source_invalid' );
				}
			}

			$results[ $form_id ] = array(
				'eligible'        => '' === $routing_reason && empty( $failures ),
				'routing_reason'  => $routing_reason,
				'reasons'         => array_values( array_unique( $reasons ) ),
				'source_failures' => $failures,
			);
		}

		return $results;
	}

	/**
	 * Whether one form has every field a profile uses.
	 *
	 * @param int                 $form_id Saved Jetpack form ID.
	 * @param array<string,mixed> $configuration Effective profile settings.
	 * @return bool True if the form can send signups.
	 */
	public static function is_subscription_compatible_form_id( $form_id, $configuration ): bool {
		$form_id = absint( $form_id );
		$results = self::get_subscription_compatibility( array( $form_id ), $configuration );

		return ! empty( $results[ $form_id ]['eligible'] );
	}

	/**
	 * Get a list's custom fields, leaving out the email address, which has its own setting.
	 *
	 * @param array<mixed> $emailoctopus_list List as returned by EmailOctopus.
	 * @return list<array{tag:string,type:string,label:string}> Custom fields.
	 */
	public static function get_custom_fields( $emailoctopus_list ): array {
		$fields = isset( $emailoctopus_list['fields'] ) && is_array( $emailoctopus_list['fields'] ) ? $emailoctopus_list['fields'] : array();
		$custom = array();

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$tag = sanitize_text_field( (string) ( $field['tag'] ?? '' ) );

			if ( '' === $tag || 'emailaddress' === strtolower( $tag ) ) {
				continue;
			}

			$custom[] = array(
				'tag'   => $tag,
				'type'  => sanitize_text_field( (string) ( $field['type'] ?? '' ) ),
				'label' => sanitize_text_field( (string) ( $field['label'] ?? '' ) ),
			);
		}

		return $custom;
	}

	/**
	 * Build the custom fields to send with a signup.
	 *
	 * Fields the administrator didn't match, and values that end up empty, are left out.
	 *
	 * @param array<int|string,mixed> $all_values Submitted Jetpack values.
	 * @param array<int|string,mixed> $field_map Profile's field mapping, keyed by EmailOctopus tag.
	 * @return array<int|string,list<string>> Values keyed by EmailOctopus tag. Only a field with several choices has more than one.
	 */
	public static function build_fields_payload( $all_values, $field_map ): array {
		$field_map = is_array( $field_map ) ? $field_map : array();
		$payload   = array();

		foreach ( $field_map as $tag => $mapping ) {
			$source = self::normalize_source_key( (string) ( $mapping['source'] ?? '' ) );

			if ( '' === $source ) {
				continue;
			}

			$transform = (string) ( $mapping['transform'] ?? 'as_is' );
			$values    = array();

			foreach ( (array) self::get_submitted_value_raw( $all_values, $source ) as $value ) {
				// Uploads and image choices hold more than text, which EmailOctopus can't use.
				$value = is_scalar( $value ) ? self::transform_value( sanitize_text_field( (string) $value ), $transform ) : '';

				if ( '' !== $value ) {
					$values[] = $value;
				}
			}

			if ( array() !== $values ) {
				$payload[ $tag ] = $values;
			}
		}

		return $payload;
	}

	/**
	 * Convert values to the types the list's fields expect, leaving out any that don't fit.
	 *
	 * EmailOctopus refuses the whole signup if one value has the wrong type, so a bad value
	 * is dropped to keep the person.
	 *
	 * @param array<int|string,list<string>> $values Submitted values keyed by EmailOctopus tag.
	 * @param array<mixed>                   $emailoctopus_list List as returned by EmailOctopus.
	 * @return array<string,string|int|list<string>> Values EmailOctopus can accept.
	 */
	public static function match_list_fields( array $values, array $emailoctopus_list ): array {
		$matched = array();

		foreach ( is_array( $emailoctopus_list['fields'] ?? null ) ? $emailoctopus_list['fields'] : array() as $field ) {
			$tag = is_array( $field ) && is_string( $field['tag'] ?? null ) ? $field['tag'] : '';

			if ( ! isset( $values[ $tag ] ) ) {
				continue;
			}

			$converted = self::convert_values( $values[ $tag ], $field );

			if ( null !== $converted ) {
				$matched[ $tag ] = $converted;
			}
		}

		return $matched;
	}

	/**
	 * Convert a field's values to the type EmailOctopus expects.
	 *
	 * @param array<int,string> $values Submitted values, with at least one.
	 * @param array<mixed>      $field Field as described by EmailOctopus.
	 * @return string|int|list<string>|null Converted value, or null if it doesn't fit.
	 */
	private static function convert_values( array $values, array $field ): string|int|array|null {
		$value = $values[0];

		switch ( $field['type'] ?? '' ) {
			case 'number':
				return 1 === preg_match( '/^[+-]?\d{1,18}$/D', $value ) ? (int) $value : null;

			case 'date':
				$is_date = 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $date ) && checkdate( (int) $date[2], (int) $date[3], (int) $date[1] );
				return $is_date ? $value : null;

			case 'choice_single':
			case 'choice_multiple':
				// Jetpack encodes some characters in the answer, such as < and >.
				$choices = array_values( array_intersect( (array) ( $field['choices'] ?? array() ), array_map( array( self::class, 'decode_label' ), $values ) ) );

				if ( array() === $choices ) {
					return null;
				}

				return 'choice_single' === $field['type'] ? $choices[0] : $choices;

			default:
				return implode( ', ', $values );
		}
	}

	/**
	 * Get the address the visitor submitted in the chosen email field.
	 *
	 * No other field is ever tried, so an address given for another reason isn't signed up.
	 *
	 * @param array<int|string,mixed> $all_values Submitted Jetpack values.
	 * @param string                  $email_source Key of the profile's email field.
	 * @return string Email address, or an empty string if it's missing or invalid.
	 */
	public static function get_email_address( $all_values, $email_source ) {
		$email_source = self::normalize_source_key( $email_source );

		if ( '' === $email_source ) {
			return '';
		}

		$email = sanitize_email( self::get_submitted_value( $all_values, $email_source ) );

		return is_email( $email ) ? $email : '';
	}

	/**
	 * Whether the visitor ticked the configured checkbox or consent field.
	 *
	 * Jetpack submits its translation of "Yes" for a ticked box and nothing for an
	 * unticked one, so the answer can be in any language. That is only safe for these
	 * field types: a "No" typed or chosen in another field must never count. The source
	 * must therefore match exactly one submitted field, of a supported type.
	 *
	 * @param array<int|string,mixed>  $all_values Submitted Jetpack values.
	 * @param array<int|string,string> $field_types Submitted field types by the same keys.
	 * @param string                   $source Key of the profile's consent field.
	 * @return bool True only for a ticked box. Anything uncertain counts as no.
	 */
	public static function has_submitted_consent( $all_values, $field_types, $source ): bool {
		$source  = self::normalize_source_key( $source );
		$types   = array();
		$matches = array();

		// WordPress may encode the keys in the stored record, so compare them decoded.
		foreach ( $field_types as $key => $type ) {
			$types[ self::decode_label( (string) $key ) ] = $type;
		}

		foreach ( $all_values as $key => $value ) {
			$type = $types[ self::decode_label( (string) $key ) ] ?? null;

			if ( null !== $type && '' !== $source && self::normalize_submitted_key( $key ) === $source ) {
				$matches[] = array( $type, $value );
			}
		}

		if ( 1 !== count( $matches ) || ! in_array( $matches[0][0], self::NEWSLETTER_SOURCE_FIELD_TYPES, true ) ) {
			return false;
		}

		$value = $matches[0][1];

		if ( is_array( $value ) ) {
			$value = reset( $value );
		}

		return ! in_array( strtolower( trim( (string) $value ) ), array( '', '0', 'no', 'false', 'off' ), true );
	}

	/**
	 * Turn a label or key into the plain form used to compare them.
	 *
	 * Only the letters a to z and digits are kept, so a label with none of them gives an
	 * empty key.
	 *
	 * @param string $value Label or key.
	 * @return string Lowercase key with underscores.
	 */
	public static function normalize_source_key( $value ): string {
		$value = strtolower( trim( $value ) );
		$value = preg_replace( '/[^a-z0-9]+/', '_', $value );
		$value = is_string( $value ) ? trim( $value, '_' ) : '';

		return $value;
	}

	/**
	 * Find the fields that every valid selected form has in common.
	 *
	 * Forms that aren't published or valid are ignored.
	 *
	 * @param array<int,int>    $form_ids Saved form IDs.
	 * @param array<int,string> $allowed_types Field types to accept. Empty accepts any.
	 * @param bool              $type_family Whether a field may have different allowed types on different forms.
	 * @return list<array{key:string,label:string,type:string,consent_type:string,ambiguous:string}> Fields, described as they are on the first form.
	 */
	private static function get_compatible_source_fields( $form_ids, array $allowed_types, bool $type_family ): array {
		$form_ids = Settings::normalize_form_ids( $form_ids );
		$form_ids = array_values(
			array_filter(
				$form_ids,
				static function ( $form_id ) {
					return Settings::is_valid_published_saved_form( $form_id ) && Settings::has_valid_saved_form_structure( $form_id );
				}
			)
		);

		if ( empty( $form_ids ) ) {
			return array();
		}

		$matrix     = self::get_source_field_matrix( $form_ids );
		$candidates = self::index_unambiguous_fields( $matrix[ $form_ids[0] ] );

		foreach ( $candidates as $key => $field ) {
			if ( ! empty( $allowed_types ) && ! in_array( (string) ( $field['type'] ?? '' ), $allowed_types, true ) ) {
				unset( $candidates[ $key ] );
			}
		}

		foreach ( array_slice( $form_ids, 1 ) as $form_id ) {
			$fields = self::index_unambiguous_fields( $matrix[ $form_id ] );

			foreach ( $candidates as $key => $candidate ) {
				if ( ! isset( $fields[ $key ] ) ) {
					unset( $candidates[ $key ] );
					continue;
				}

				$type = (string) ( $fields[ $key ]['type'] ?? '' );

				if ( ! empty( $allowed_types ) && ! in_array( $type, $allowed_types, true ) ) {
					unset( $candidates[ $key ] );
					continue;
				}

				if ( ! $type_family && (string) ( $candidate['type'] ?? '' ) !== $type ) {
					unset( $candidates[ $key ] );
				}
			}
		}

		return array_values( $candidates );
	}

	/**
	 * Key a form's fields for lookup, leaving out any key that two fields share.
	 *
	 * @param array<int,array<string,string>> $fields Fields found on a form.
	 * @return array<int|string,array<string,string>> Fields by key.
	 */
	private static function index_unambiguous_fields( array $fields ): array {
		$indexed = array();

		foreach ( $fields as $field ) {
			$key = (string) ( $field['key'] ?? '' );

			if ( '' !== $key && empty( $field['ambiguous'] ) ) {
				$indexed[ $key ] = $field;
			}
		}

		return $indexed;
	}

	/**
	 * Decide which type each mapped field should have on all of a profile's forms.
	 *
	 * The first form that is ready and has the field sets its type. A later form that uses the
	 * same key for another type of field is then the one reported.
	 *
	 * @param array<int,int>                        $form_ids Saved form IDs in ascending order.
	 * @param array<int,list<array<string,string>>> $matrix Fields keyed by form ID.
	 * @param array<int|string,mixed>               $field_map Profile's field mapping.
	 * @return array<int|string,string> Field types by key.
	 */
	private static function get_expected_custom_source_types( array $form_ids, array $matrix, array $field_map ): array {
		$expected = array();

		foreach ( $field_map as $mapping ) {
			if ( ! is_array( $mapping ) ) {
				continue;
			}

			$source = self::normalize_source_key( (string) ( $mapping['source'] ?? '' ) );

			if ( '' === $source || isset( $expected[ $source ] ) ) {
				continue;
			}

			foreach ( $form_ids as $form_id ) {
				if ( '' !== IntegrationResolver::get_target_form_reason( $form_id ) ) {
					continue;
				}

				$fields = self::index_unambiguous_fields( $matrix[ $form_id ] ?? array() );

				if ( isset( $fields[ $source ] ) ) {
					$expected[ $source ] = (string) ( $fields[ $source ]['type'] ?? '' );
					break;
				}
			}
		}

		return $expected;
	}

	/**
	 * Explain why a form can't supply one of the fields a profile uses.
	 *
	 * @param list<array<string,string>> $fields Fields found on the form.
	 * @param string                     $kind What the field is for: `email`, `newsletter` or `custom`.
	 * @param string                     $tag EmailOctopus tag for a custom field, otherwise empty.
	 * @param string                     $source Key of the field to look for.
	 * @param array<int,string>          $allowed_types Field types to accept. Empty accepts any.
	 * @param string                     $expected_type Type the field must have, or empty to skip that check.
	 * @return array{kind:string,tag:string,source:string,reason:string,expected_type:string,actual_type:string}|null Failure, or null if the field can be used.
	 */
	private static function get_source_failure( array $fields, string $kind, $tag, string $source, array $allowed_types, string $expected_type ): ?array {
		$indexed        = array();
		$expected_label = '' !== $expected_type ? $expected_type : implode( '|', $allowed_types );

		foreach ( $fields as $field ) {
			$key = (string) ( $field['key'] ?? '' );

			if ( '' !== $key ) {
				$indexed[ $key ] = $field;
			}
		}

		if ( '' === $source || ! isset( $indexed[ $source ] ) ) {
			$reason      = 'missing';
			$actual_type = '';
		} else {
			$field       = $indexed[ $source ];
			$actual_type = (string) ( $field['type'] ?? '' );

			if ( ! empty( $field['ambiguous'] ) ) {
				$reason = 'ambiguous';
			} elseif ( ! empty( $allowed_types ) && ! in_array( $actual_type, $allowed_types, true ) ) {
				$reason = 'wrong_type';
			} elseif ( '' !== $expected_type && $actual_type !== $expected_type ) {
				$reason = 'type_mismatch';
			} else {
				return null;
			}
		}

		return array(
			'kind'          => $kind,
			'tag'           => $tag,
			'source'        => $source,
			'reason'        => $reason,
			'expected_type' => $expected_label,
			'actual_type'   => $actual_type,
		);
	}

	/**
	 * Find the Jetpack fields in a saved form's content.
	 *
	 * @param string $content Serialized block content.
	 * @return list<array{key:string,label:string,type:string,consent_type:string,ambiguous:string}> Fields in the order they appear.
	 */
	private static function get_source_fields_from_content( string $content ): array {
		$fields = array();

		if ( '' === $content ) {
			return $fields;
		}

		foreach ( parse_blocks( $content ) as $block ) {
			self::collect_source_fields( $block, $fields );
		}

		return array_values( $fields );
	}

	/**
	 * Add the fields in a block, and in the blocks inside it, to the ones found so far.
	 *
	 * A field whose label gives an empty key is skipped, so it can't be chosen in the settings.
	 *
	 * @param array<string,mixed>                                                                               $block Parsed block data.
	 * @param array<int|string,array{key:string,label:string,type:string,consent_type:string,ambiguous:string}> $fields Fields found so far, by key.
	 * @return void
	 */
	private static function collect_source_fields( $block, array &$fields ): void {
		$block_name = (string) ( $block['blockName'] ?? '' );

		if ( 0 === strpos( $block_name, 'jetpack/field-' ) ) {
			$label        = self::get_field_label( $block );
			$type         = str_replace( 'jetpack/field-', '', $block_name );
			$consent_type = sanitize_key( (string) ( $block['attrs']['consentType'] ?? $block['attrs']['consenttype'] ?? '' ) );
			$key          = self::normalize_label( $label );

			if ( '' !== $key ) {
				if ( isset( $fields[ $key ] ) ) {
					$fields[ $key ]['ambiguous'] = '1';
				} else {
					$fields[ $key ] = array(
						'key'          => $key,
						'label'        => $label,
						'type'         => $type,
						'consent_type' => $consent_type,
						'ambiguous'    => '0',
					);
				}
			}
		}

		if ( empty( $block['innerBlocks'] ) || ! is_array( $block['innerBlocks'] ) ) {
			return;
		}

		foreach ( $block['innerBlocks'] as $inner_block ) {
			self::collect_source_fields( $inner_block, $fields );
		}
	}

	/**
	 * Get the label a visitor sees on a Jetpack field.
	 *
	 * @param array<string,mixed> $block Field block.
	 * @return string Label, or an empty string if there isn't one in the block.
	 */
	private static function get_field_label( $block ) {
		return self::find_nested_label( $block );
	}

	/**
	 * Find the first label in a block or the blocks inside it.
	 *
	 * A checkbox keeps its label in an option block, and other fields use a label block.
	 *
	 * @param array<string,mixed> $block Parsed block data.
	 * @return string Label, or an empty string if there isn't one.
	 */
	private static function find_nested_label( $block ) {
		if ( in_array( (string) ( $block['blockName'] ?? '' ), array( 'jetpack/label', 'jetpack/option' ), true ) ) {
			$label = sanitize_text_field( (string) ( $block['attrs']['label'] ?? '' ) );

			if ( '' !== $label ) {
				return $label;
			}
		}

		if ( empty( $block['innerBlocks'] ) || ! is_array( $block['innerBlocks'] ) ) {
			return '';
		}

		foreach ( $block['innerBlocks'] as $inner_block ) {
			$label = self::find_nested_label( $inner_block );

			if ( '' !== $label ) {
				return $label;
			}
		}

		return '';
	}

	/**
	 * Get what the visitor entered in one field, as clean text.
	 *
	 * If the field has several values, only the first is used.
	 *
	 * @param array<int|string,mixed> $all_values Submitted Jetpack values.
	 * @param string                  $source Key of the field.
	 * @return string Value, or an empty string if it wasn't submitted.
	 */
	private static function get_submitted_value( $all_values, string $source ) {
		$value = self::get_submitted_value_raw( $all_values, $source );

		if ( null === $value ) {
			return '';
		}

		if ( is_array( $value ) ) {
			$value = reset( $value );
		}

		return sanitize_text_field( (string) $value );
	}

	/**
	 * Find the first submitted value whose key matches a field.
	 *
	 * @param array<int|string,mixed> $all_values Submitted Jetpack values.
	 * @param string                  $source Key of the field.
	 * @return mixed Value as submitted, or null if there isn't one.
	 */
	private static function get_submitted_value_raw( $all_values, string $source ): mixed {
		foreach ( $all_values as $key => $value ) {
			if ( self::normalize_submitted_key( $key ) !== $source ) {
				continue;
			}

			return $value;
		}

		return null;
	}

	/**
	 * Normalize a submitted key, without the position Jetpack puts before the label.
	 *
	 * @param int|string $key Submitted key, such as `2_Consent`.
	 * @return string Key as used in profile settings.
	 */
	private static function normalize_submitted_key( int|string $key ): string {
		return self::normalize_label( (string) preg_replace( '/^\d+_/', '', (string) $key ) );
	}

	/**
	 * Turn a field label into the key used in profile settings.
	 *
	 * Jetpack and WordPress encode some characters in labels, such as commas and
	 * ampersands, differently in the saved form and the submission.
	 *
	 * @param string $label Field label.
	 * @return string Key as used in profile settings.
	 */
	private static function normalize_label( $label ): string {
		return self::normalize_source_key( self::decode_label( $label ) );
	}

	/**
	 * Decode the HTML entities in a label, so that both copies of it compare as equal.
	 *
	 * @param string $label Field label.
	 * @return string Decoded label.
	 */
	private static function decode_label( $label ): string {
		return html_entity_decode( $label, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Change a value in the way the administrator chose, such as keeping only the first word.
	 *
	 * @param string $value Submitted value.
	 * @param string $transform Transform key. An unknown one only trims the value.
	 * @return string Value to send, or an empty string if nothing is left.
	 */
	private static function transform_value( $value, string $transform ): string {
		$value = trim( $value );

		if ( 'first_word' === $transform ) {
			$parts = preg_split( '/\s+/', $value );
			return is_array( $parts ) ? (string) reset( $parts ) : $value;
		}

		if ( 'remaining_words' === $transform ) {
			$parts = preg_split( '/\s+/', $value );

			if ( ! is_array( $parts ) || 2 > count( $parts ) ) {
				return '';
			}

			array_shift( $parts );
			return implode( ' ', $parts );
		}

		if ( 'lowercase' === $transform ) {
			return strtolower( $value );
		}

		return $value;
	}
}

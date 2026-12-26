<?php
/**
 * Jetpack Forms integration.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

namespace RAN\EmailOctopusJetpackForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Connects Jetpack's forms to the profiles that own them, and decides who is signed up.
 */
final class JetpackForms {
	/**
	 * Hidden field holding the nonce that signs the other two.
	 */
	const TARGET_FIELD = 'ran_emailoctopus_jetpack_forms_target';

	/**
	 * Hidden field naming the profile.
	 */
	const PROFILE_FIELD = 'ran_emailoctopus_jetpack_forms_profile';

	/**
	 * Hidden field naming the saved form.
	 */
	const FORM_REF_FIELD = 'ran_emailoctopus_jetpack_forms_form_ref';

	/**
	 * Profile and form being rendered now, or null outside a form this plugin handles.
	 *
	 * @var array{profile_id:string,form_ref:int,depth:int}|null
	 */
	private static ?array $portable_render_context = null;

	/**
	 * Add the hooks that mark a form, redirect the visitor and send the signup.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'pre_render_block', array( __CLASS__, 'before_render_block' ), 10, 2 );
		add_filter( 'render_block', array( __CLASS__, 'after_render_block' ), 10, 2 );
		add_filter( 'jetpack_forms_enable_ajax_submission', array( __CLASS__, 'disable_ajax_for_contact_form' ) );
		add_filter( 'jetpack_contact_form_html', array( __CLASS__, 'mark_target_form_submission' ) );
		add_filter( 'grunion_contact_form_redirect_url', array( __CLASS__, 'redirect_contact_form' ), 10, 3 );
		add_action( 'grunion_after_message_sent', array( __CLASS__, 'subscribe_newsletter_opt_in' ), 10, 7 );
		SubmissionMessages::register();
	}

	/**
	 * Remember which profile owns the form that is about to be rendered.
	 *
	 * Filters `pre_render_block`. Parameters have no native types, because another plugin's
	 * filter can pass on something unexpected. The content is never changed.
	 *
	 * @param string|null         $pre_render Existing pre-rendered content.
	 * @param array<string,mixed> $parsed_block Parsed block data.
	 * @return string|null The content it was given.
	 */
	public static function before_render_block( $pre_render, $parsed_block ) {
		if ( is_admin() ) {
			return $pre_render;
		}

		$form_ref = self::get_block_form_ref( $parsed_block );
		$profile  = IntegrationResolver::get_profile_for_form_id( $form_ref );

		if ( 0 < $form_ref && null !== $profile && IntegrationResolver::is_routing_eligible_form_id( $form_ref, $profile->get_id() ) ) {
			if ( null !== self::$portable_render_context && $form_ref === self::$portable_render_context['form_ref'] ) {
				++self::$portable_render_context['depth'];
			} else {
				self::$portable_render_context = array(
					'profile_id' => $profile->get_id(),
					'form_ref'   => $form_ref,
					'depth'      => 1,
				);
			}
		}

		return $pre_render;
	}

	/**
	 * Forget the form again once it has been rendered, so the next form isn't marked as well.
	 *
	 * Filters `render_block`, and leaves the content unchanged.
	 *
	 * @param string              $block_content Rendered block content.
	 * @param array<string,mixed> $parsed_block Parsed block data.
	 * @return string The content it was given.
	 */
	public static function after_render_block( $block_content, $parsed_block ) {
		$form_ref = self::get_block_form_ref( $parsed_block );

		if ( null !== self::$portable_render_context && $form_ref === self::$portable_render_context['form_ref'] ) {
			--self::$portable_render_context['depth'];

			if ( 0 >= self::$portable_render_context['depth'] ) {
				self::$portable_render_context = null;
			}
		}

		return $block_content;
	}

	/**
	 * Turn off Jetpack's AJAX submission for the forms this plugin handles.
	 *
	 * Filters `jetpack_forms_enable_ajax_submission`. Jetpack returns JSON for AJAX
	 * submissions before its redirect hook runs, so the success-page redirect requires a
	 * normal form post.
	 *
	 * @param bool $enabled Whether AJAX form submission is enabled.
	 * @return bool False for a form this plugin handles, otherwise the value it was given.
	 */
	public static function disable_ajax_for_contact_form( $enabled ) {
		if ( null !== self::$portable_render_context || self::is_target_submission() ) {
			return false;
		}

		return $enabled;
	}

	/**
	 * Add hidden fields to a form, saying which profile and saved form it belongs to.
	 *
	 * Filters `jetpack_contact_form_html`. The fields include a nonce, so the submission can
	 * be checked before anyone is signed up.
	 *
	 * @param string $form_html Rendered Jetpack form HTML.
	 * @return string Form HTML, unchanged if no profile handles the form.
	 */
	public static function mark_target_form_submission( $form_html ) {
		if ( ! self::is_target_form_html( $form_html ) ) {
			return $form_html;
		}

		$profile_id = self::$portable_render_context['profile_id'];
		$form_ref   = self::$portable_render_context['form_ref'];

		// Jetpack renders synced forms by short-circuiting pre_render_block, so
		// WordPress never runs render_block for the outer reference. Consume the
		// context at the HTML boundary to prevent an adjacent form inheriting it.
		self::$portable_render_context = null;

		$marker = sprintf(
			'<input type="hidden" name="%1$s" value="%2$s" /><input type="hidden" name="%3$s" value="%4$d" /><input type="hidden" name="%5$s" value="%6$s" />',
			esc_attr( self::PROFILE_FIELD ),
			esc_attr( $profile_id ),
			esc_attr( self::FORM_REF_FIELD ),
			$form_ref,
			esc_attr( self::TARGET_FIELD ),
			esc_attr( wp_create_nonce( self::get_portable_nonce_action( $profile_id, $form_ref ) ) )
		);

		return str_replace( '</form>', $marker . '</form>', $form_html );
	}

	/**
	 * Whether the form being rendered belongs to a profile.
	 *
	 * This depends on the block being rendered, not on the HTML.
	 *
	 * @param string $form_html Rendered Jetpack form HTML. Not used.
	 * @return bool True if a profile handles the form.
	 */
	public static function is_target_form_html( $form_html ): bool {
		unset( $form_html );

		return null !== self::$portable_render_context;
	}

	/**
	 * Whether the request is a signed submission from a form this plugin handles.
	 *
	 * Pass a feedback post ID to check it against the form Jetpack recorded as well. Do that
	 * before anything is sent or redirected.
	 *
	 * @param int $feedback_id Optional Jetpack feedback post ID.
	 * @return bool True if the submission is genuine.
	 */
	public static function is_target_submission( $feedback_id = 0 ): bool {
		$context = self::get_submitted_context();

		if ( null === $context ) {
			return false;
		}

		if ( 0 >= absint( $feedback_id ) ) {
			return true;
		}

		return self::feedback_matches_context( absint( $feedback_id ), $context );
	}

	/**
	 * Send the visitor to the profile's success page after Jetpack accepts the form.
	 *
	 * Filters `grunion_contact_form_redirect_url`. Forms no profile handles keep Jetpack's own
	 * address.
	 *
	 * @param string $redirect Existing redirect URL.
	 * @param int    $id Jetpack contact form route ID. Not used.
	 * @param int    $post_id Feedback post ID.
	 * @return string Address to send the visitor to.
	 */
	public static function redirect_contact_form( $redirect, $id, $post_id ) {
		unset( $id );

		$context = self::get_submitted_context();

		if ( null === $context || ! self::feedback_matches_context( absint( $post_id ), $context ) ) {
			return $redirect;
		}

		$profile       = $context['profile'];
		$configuration = $profile->get_configuration();
		$success_url   = (string) ( $configuration['success_url'] ?? '' );

		if ( '' === $success_url ) {
			return $redirect;
		}

		return SubmissionMessages::add_result_to_redirect( $success_url, $post_id, $profile );
	}

	/**
	 * Add the visitor to EmailOctopus if they asked for it.
	 *
	 * Runs on `grunion_after_message_sent`. Nothing is sent unless the submission is signed, isn't
	 * spam or in the Trash, and has the consent field ticked. The result is saved with the
	 * feedback so the success page can show it. A failure never affects the message itself.
	 *
	 * @param int                     $post_id Feedback post ID.
	 * @param string|string[]         $to Email recipients. Not used.
	 * @param string                  $subject Email subject. Not used.
	 * @param string                  $message Email message. Not used.
	 * @param string|string[]         $headers Email headers. Not used.
	 * @param array<int|string,mixed> $all_values Submitted values keyed by position and label, such as `2_Consent`.
	 * @param array<int|string,mixed> $extra_values Extra contact form fields. Not used.
	 * @return void
	 */
	public static function subscribe_newsletter_opt_in( $post_id, $to, $subject, $message, $headers, $all_values, $extra_values ): void {
		unset( $to, $subject, $message, $headers, $extra_values );

		$context = self::get_submitted_context();

		if ( null === $context || ! self::feedback_matches_context( absint( $post_id ), $context ) ) {
			return;
		}

		if ( in_array( get_post_status( $post_id ), array( 'spam', 'trash' ), true ) ) {
			return;
		}

		$profile       = $context['profile'];
		$configuration = $profile->get_configuration();

		if ( ! IntegrationResolver::is_subscription_eligible_form_id( $context['form_ref'], $profile->get_id() ) ) {
			return;
		}

		if ( ! self::has_newsletter_opt_in( absint( $post_id ), $all_values, (string) ( $configuration['newsletter_source'] ?? '' ) ) ) {
			return;
		}

		$email_address = EmailOctopusFieldMapper::get_email_address( $all_values, (string) ( $configuration['emailoctopus_email_source'] ?? '' ) );

		if ( '' === $email_address ) {
			update_post_meta( $post_id, '_ran_emailoctopus_subscription_status', 'failed' );
			return;
		}

		$result = ( new EmailOctopusSubscriber( $profile ) )->subscribe( $email_address, $all_values );

		$error = is_wp_error( $result ) ? $result : ( $result['fields_error'] ?? null );

		if ( null !== $error ) {
			update_post_meta(
				$post_id,
				'_ran_emailoctopus_subscription_error',
				array(
					'code'    => $error->get_error_code(),
					'message' => $error->get_error_message(),
				)
			);
		}

		update_post_meta( $post_id, '_ran_emailoctopus_subscription_status', is_wp_error( $result ) ? 'failed' : sanitize_key( $result['outcome'] ) );
	}

	/**
	 * Read the hidden fields from the request, and check that they're genuine and still valid.
	 *
	 * The form must still belong to the same profile and be ready, even if the settings changed
	 * after the visitor opened the page.
	 *
	 * @return array{profile_id:string,form_ref:int,profile:IntegrationProfile}|null Verified context, or null if this plugin shouldn't act.
	 */
	private static function get_submitted_context(): ?array {
		if ( ! isset( $_POST[ self::TARGET_FIELD ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verification occurs below.
			return null;
		}

		if ( ! isset( $_POST[ self::PROFILE_FIELD ], $_POST[ self::FORM_REF_FIELD ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- signed context is verified below.
			return null;
		}

		$nonce      = sanitize_text_field( wp_unslash( $_POST[ self::TARGET_FIELD ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- this is the nonce being verified.
		$profile_id = sanitize_key( wp_unslash( $_POST[ self::PROFILE_FIELD ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- signed context is verified below.
		$form_ref   = absint( wp_unslash( $_POST[ self::FORM_REF_FIELD ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- signed context is verified below.
		$profile    = IntegrationResolver::get_profile( $profile_id );

		$owner = IntegrationResolver::get_profile_for_form_id( $form_ref );

		if ( null === $profile || null === $owner || $owner->get_id() !== $profile->get_id() || ! in_array( $form_ref, $profile->get_form_ids(), true ) || ! IntegrationResolver::is_routing_eligible_form_id( $form_ref, $profile->get_id() ) ) {
			return null;
		}

		if ( ! wp_verify_nonce( $nonce, self::get_portable_nonce_action( $profile_id, $form_ref ) ) ) {
			return null;
		}

		return array(
			'profile_id' => $profile_id,
			'form_ref'   => $form_ref,
			'profile'    => $profile,
		);
	}

	/**
	 * Check that Jetpack recorded the submission under the form named in the hidden fields.
	 *
	 * This stops fields copied from one form being used to act on another.
	 *
	 * @param int                                                              $feedback_id Feedback post ID.
	 * @param array{profile_id:string,form_ref:int,profile:IntegrationProfile} $context Verified context.
	 * @return bool True if both name the same form.
	 */
	private static function feedback_matches_context( int $feedback_id, array $context ): bool {
		if ( 0 >= $feedback_id ) {
			return false;
		}

		$feedback_form_id = self::get_feedback_form_id( $feedback_id );

		if ( null === $feedback_form_id ) {
			return false;
		}

		return $context['form_ref'] === $feedback_form_id;
	}

	/**
	 * Read which saved form Jetpack recorded for a submission.
	 *
	 * @param int $feedback_id Feedback post ID.
	 * @return int|null Form ID, 0 if Jetpack recorded none, or null if Jetpack can't say.
	 */
	private static function get_feedback_form_id( int $feedback_id ): ?int {
		$feedback = self::get_feedback( $feedback_id );

		if ( null === $feedback || ! method_exists( $feedback, 'get_form_id' ) ) {
			return null;
		}

		return absint( $feedback->get_form_id() );
	}

	/**
	 * Read the type of each submitted field from Jetpack's record of the submission.
	 *
	 * The visitor may have used an older copy of the form, so the saved form can't
	 * say what kind of field they answered.
	 *
	 * @param int $feedback_id Feedback post ID.
	 * @return array<int|string,string> Field types by submitted key. Empty if unavailable, which counts as no consent.
	 */
	private static function get_submitted_field_types( int $feedback_id ): array {
		$feedback = self::get_feedback( $feedback_id );
		$types    = array();

		if ( null === $feedback || ! method_exists( $feedback, 'get_fields' ) ) {
			return $types;
		}

		foreach ( (array) $feedback->get_fields() as $field ) {
			if ( is_object( $field ) && method_exists( $field, 'get_key' ) && method_exists( $field, 'get_type' ) ) {
				$types[ (string) $field->get_key() ] = (string) $field->get_type();
			}
		}

		return $types;
	}

	/**
	 * Load Jetpack's record of a submission.
	 *
	 * @param int $feedback_id Feedback post ID.
	 * @return object|null Record, or null if Jetpack doesn't have one or fails to load it.
	 */
	private static function get_feedback( int $feedback_id ): ?object {
		$class_name = '\\Automattic\\Jetpack\\Forms\\ContactForm\\Feedback';

		if ( ! class_exists( $class_name ) || ! method_exists( $class_name, 'get' ) ) { // @phpstan-ignore function.alreadyNarrowedType (Analysis sees the test double. Older Jetpack versions lack this method.)
			return null;
		}

		try {
			$feedback = $class_name::get( $feedback_id );

			return is_object( $feedback ) ? $feedback : null;
		} catch ( \Throwable $exception ) {
			unset( $exception );
			return null;
		}
	}

	/**
	 * Get the saved form that a Jetpack form block shows.
	 *
	 * The parameter comes straight from a block filter, so it has no native type.
	 *
	 * @param array<string,mixed> $parsed_block Parsed block data.
	 * @return int Form ID, or 0 for any other block.
	 */
	private static function get_block_form_ref( $parsed_block ) {
		if ( 'jetpack/contact-form' !== ( $parsed_block['blockName'] ?? '' ) ) {
			return 0;
		}

		return absint( $parsed_block['attrs']['ref'] ?? 0 );
	}

	/**
	 * Get the nonce action for one profile and form, so a nonce from another form isn't accepted.
	 *
	 * @param string $profile_id Profile UUID.
	 * @param int    $form_ref Saved Jetpack form ID.
	 * @return string Nonce action.
	 */
	private static function get_portable_nonce_action( string $profile_id, int $form_ref ): string {
		return 'ran_emailoctopus_jetpack_forms_target_' . sanitize_key( $profile_id ) . '_' . absint( $form_ref );
	}

	/**
	 * Whether the visitor ticked the field the profile uses for consent.
	 *
	 * The submitted values come straight from Jetpack's hook, so they have no native type.
	 *
	 * @param int                     $feedback_id Feedback post ID.
	 * @param array<int|string,mixed> $all_values Submitted values.
	 * @param string                  $source Key of the profile's consent field.
	 * @return bool True only if the box was ticked.
	 */
	private static function has_newsletter_opt_in( int $feedback_id, $all_values, string $source ): bool {
		return EmailOctopusFieldMapper::has_submitted_consent( $all_values, self::get_submitted_field_types( $feedback_id ), $source );
	}
}

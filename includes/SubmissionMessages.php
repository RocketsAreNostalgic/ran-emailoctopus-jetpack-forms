<?php
/**
 * Visitor-facing EmailOctopus subscription outcome messages.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

namespace RAN\EmailOctopusJetpackForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Carries one signup result to the success page, and shows it there once.
 */
final class SubmissionMessages {
	/**
	 * Shortcode that shows the signup result. Every profile's success page uses the same one.
	 */
	const SHORTCODE = 'ran_emailoctopus_jetpack_forms_subscription_message';

	/**
	 * Query argument carrying a one-time result token.
	 */
	const RESULT_QUERY_ARG = 'ran_emailoctopus_jetpack_forms_result';

	/**
	 * Transient key prefix for one-time result tokens.
	 */
	const RESULT_TRANSIENT_PREFIX = 'ran_emailoctopus_jetpack_forms_result_';

	/**
	 * Add the shortcode and the hooks that show a signup result.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'render_shortcode' ) );
		add_filter( 'render_block_core/shortcode', array( __CLASS__, 'render_shortcode_block' ), 10, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'disable_cache_for_result' ) );
	}

	/**
	 * Add a one-time token to the success page address, so the page can show the signup result.
	 *
	 * The result is kept on the server for 10 minutes. The address holds only the token, and is
	 * unchanged if there is no result to show.
	 *
	 * @param string             $redirect Success page address.
	 * @param int                $post_id Jetpack feedback post ID.
	 * @param IntegrationProfile $profile Profile that owns the form.
	 * @return string Address, with the token if there is a result to show.
	 */
	public static function add_result_to_redirect( $redirect, $post_id, IntegrationProfile $profile ) {
		$outcome = sanitize_key( (string) get_post_meta( $post_id, '_ran_emailoctopus_subscription_status', true ) );

		if ( ! self::is_supported_outcome( $outcome ) ) {
			return $redirect;
		}

		$token = wp_generate_password( 32, false, false );

		set_transient(
			self::RESULT_TRANSIENT_PREFIX . $token,
			array(
				'profile_id' => $profile->get_id(),
				'outcome'    => $outcome,
			),
			10 * MINUTE_IN_SECONDS
		);

		return add_query_arg( self::RESULT_QUERY_ARG, $token, $redirect );
	}

	/**
	 * Show the signup result once, then forget it.
	 *
	 * Nothing is shown without a valid token, or on any page but the profile's success page. A
	 * token opened on the wrong page is kept, so it still works on the right one.
	 *
	 * @return string Message markup, or an empty string.
	 */
	public static function render_shortcode(): string {
		$token = self::get_request_token();

		if ( '' === $token ) {
			return '';
		}

		$result = get_transient( self::RESULT_TRANSIENT_PREFIX . $token );

		if ( ! is_array( $result ) ) {
			return '';
		}

		$profile_id = sanitize_key( (string) ( $result['profile_id'] ?? '' ) );
		$outcome    = sanitize_key( (string) ( $result['outcome'] ?? '' ) );

		$profile = IntegrationResolver::get_profile( $profile_id );

		if ( ! self::is_supported_outcome( $outcome ) || null === $profile || ! self::is_profile_success_page( $profile ) ) {
			return '';
		}

		$message = self::get_profile_outcome_message( $profile, $outcome );

		if ( '' === $message ) {
			return '';
		}

		delete_transient( self::RESULT_TRANSIENT_PREFIX . $token );

		return sprintf(
			'<p class="ran-emailoctopus-jetpack-forms-subscription-message" role="status">%s</p>',
			esc_html( $message )
		);
	}

	/**
	 * Run this plugin's shortcode inside a Shortcode block on WordPress 7.
	 *
	 * Filters `render_block_core/shortcode`. Parameters have no native types, because another
	 * plugin's filter can pass on something unexpected.
	 *
	 * @param string              $block_content Rendered block content.
	 * @param array<string,mixed> $block Parsed block data.
	 * @return string Content with the shortcode replaced, or unchanged if it isn't there.
	 */
	public static function render_shortcode_block( $block_content, $block ) {
		if ( 'core/shortcode' !== ( $block['blockName'] ?? '' ) ) {
			return $block_content;
		}

		$shortcode_content = isset( $block['innerHTML'] ) && is_string( $block['innerHTML'] ) ? $block['innerHTML'] : $block_content;

		if ( ! has_shortcode( $shortcode_content, self::SHORTCODE ) && ! has_shortcode( $block_content, self::SHORTCODE ) ) {
			return $block_content;
		}

		return do_shortcode( trim( $shortcode_content ) );
	}

	/**
	 * Keep a page that shows one visitor's result out of page caches.
	 *
	 * @return void
	 */
	public static function disable_cache_for_result(): void {
		$token = self::get_request_token();

		if ( '' === $token ) {
			return;
		}

		$result = get_transient( self::RESULT_TRANSIENT_PREFIX . $token );

		if ( ! is_array( $result ) ) {
			return;
		}

		$profile = IntegrationResolver::get_profile( sanitize_key( (string) ( $result['profile_id'] ?? '' ) ) );
		$outcome = sanitize_key( (string) ( $result['outcome'] ?? '' ) );

		if ( null === $profile || ! self::is_supported_outcome( $outcome ) || ! self::is_profile_success_page( $profile ) ) {
			return;
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Caching plugins look for this exact name.
		}

		nocache_headers();
	}

	/**
	 * Whether a signup result has a message to show.
	 *
	 * @param string $outcome Signup result.
	 * @return bool True for `pending`, `subscribed`, `existing` and `failed`.
	 */
	private static function is_supported_outcome( $outcome ): bool {
		return in_array( $outcome, array( 'pending', 'subscribed', 'existing', 'failed' ), true );
	}

	/**
	 * Get the message the profile shows for a signup result.
	 *
	 * @param IntegrationProfile $profile Profile that handled the form.
	 * @param string             $outcome Signup result.
	 * @return string Message, or an empty string for an unknown result.
	 */
	private static function get_profile_outcome_message( IntegrationProfile $profile, $outcome ) {
		$message_keys = array(
			'pending'    => 'emailoctopus_pending_message',
			'subscribed' => 'emailoctopus_subscribed_message',
			'existing'   => 'emailoctopus_existing_message',
			'failed'     => 'emailoctopus_failure_message',
		);
		$key          = $message_keys[ sanitize_key( $outcome ) ] ?? '';
		$config       = $profile->get_configuration();

		if ( '' !== $key && array_key_exists( $key, $config ) ) {
			return sanitize_textarea_field( (string) $config[ $key ] );
		}

		return '';
	}

	/**
	 * Read the result token from the address.
	 *
	 * @return string Token, or an empty string if it's missing or malformed.
	 */
	private static function get_request_token(): string {
		$token = isset( $_GET[ self::RESULT_QUERY_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::RESULT_QUERY_ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- opaque, short-lived display token only.

		return preg_match( '/^[A-Za-z0-9]{32}$/', $token ) ? $token : '';
	}

	/**
	 * Whether the visitor is on the profile's success page.
	 *
	 * @param IntegrationProfile $profile Profile that handled the form.
	 * @return bool True on that page.
	 */
	private static function is_profile_success_page( IntegrationProfile $profile ): bool {
		$success_page_id = $profile->get_success_page_id();

		return 0 < $success_page_id && is_page( $success_page_id );
	}
}

<?php
/**
 * Immutable runtime view of one integration profile.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

namespace RAN\EmailOctopusJetpackForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Carries one profile through a request, so that every step uses the same settings.
 */
final class IntegrationProfile {
	/**
	 * Immutable UUID.
	 *
	 * @var string
	 */
	private string $id;

	/**
	 * Stored profile revision.
	 *
	 * @var int
	 */
	private int $revision;

	/**
	 * Name an administrator gave the profile.
	 *
	 * @var string
	 */
	private $label;

	/**
	 * Saved Jetpack form IDs.
	 *
	 * @var list<int>
	 */
	private array $form_ids;

	/**
	 * Profile as saved.
	 *
	 * @var array<string,mixed>
	 */
	private array $stored;

	/**
	 * Settings in effect after the plugin's filters have run.
	 *
	 * @var array<string,mixed>
	 */
	private array $configuration;

	/**
	 * Build a runtime profile.
	 *
	 * @param string              $id Immutable profile UUID.
	 * @param array<string,mixed> $stored Profile as saved in the settings.
	 * @param array<string,mixed> $configuration Settings in effect after the plugin's filters have run.
	 */
	public function __construct( string $id, array $stored, array $configuration ) {
		$this->id            = strtolower( (string) $id );
		$this->revision      = absint( $stored['revision'] ?? 0 );
		$this->label         = sanitize_text_field( (string) ( $stored['label'] ?? '' ) );
		$this->form_ids      = Settings::normalize_form_ids( $stored['form_ids'] ?? array() );
		$this->stored        = $stored;
		$this->configuration = $configuration;
	}

	/**
	 * Get the UUID that identifies this profile, which never changes.
	 *
	 * @return string Lowercase UUID.
	 */
	public function get_id(): string {
		return $this->id;
	}

	/**
	 * Get the saved revision, which goes up on every save and lets a stale editor tab be refused.
	 *
	 * @return int Profile revision.
	 */
	public function get_revision(): int {
		return $this->revision;
	}

	/**
	 * Get the name an administrator gave this profile.
	 *
	 * @return string Profile name.
	 */
	public function get_label() {
		return $this->label;
	}

	/**
	 * Get the saved Jetpack forms this profile handles, including any that are no longer available.
	 *
	 * @return list<int> Form IDs in ascending order.
	 */
	public function get_form_ids(): array {
		return $this->form_ids;
	}

	/**
	 * Get the profile as saved, without the changes that filters make.
	 *
	 * @return array<string,mixed> Stored profile.
	 */
	public function get_stored_profile(): array {
		return $this->stored;
	}

	/**
	 * Get the settings to act on, after the plugin's filters have run.
	 *
	 * IntegrationResolver::get_effective_configuration() lists the keys.
	 *
	 * @return array<string,mixed> Effective settings.
	 */
	public function get_configuration(): array {
		return $this->configuration;
	}

	/**
	 * Get the page visitors are sent to after they submit one of the profile's forms.
	 *
	 * @return int Page ID, or 0 if none is chosen.
	 */
	public function get_success_page_id(): int {
		return absint( $this->stored['success_page_id'] ?? 0 );
	}

	/**
	 * Get the saved visitor message for one signup result.
	 *
	 * @param string $outcome Signup result: `pending`, `subscribed`, `existing` or `failed`.
	 * @return string Message, or an empty string for any other result.
	 */
	public function get_outcome_message( $outcome ) {
		$outcome  = sanitize_key( $outcome );
		$messages = is_array( $this->stored['messages'] ?? null ) ? $this->stored['messages'] : array();

		return sanitize_textarea_field( (string) ( $messages[ $outcome ] ?? '' ) );
	}
}

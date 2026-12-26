<?php
/**
 * Conflict-safe profile administration.
 *
 * @package RAN_EmailOctopus_Jetpack_Forms
 */

namespace RAN\EmailOctopusJetpackForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows the settings page and handles its forms.
 */
final class Admin {
	/** Settings page slug. */
	const PAGE_SLUG = 'ran-emailoctopus-jetpack-forms';

	/** Shared shell stylesheet handle. */
	const SHELL_STYLE_HANDLE = 'ran-emailoctopus-jetpack-forms-admin-shell';

	/** Consumer admin stylesheet handle. */
	const ADMIN_STYLE_HANDLE = 'ran-emailoctopus-jetpack-forms-admin';

	/** Per-user health result prefix. */
	const HEALTH_TRANSIENT_PREFIX = 'ran_emailoctopus_jetpack_forms_health_';

	/** Per-user rejected-input prefix. */
	const INPUT_TRANSIENT_PREFIX = 'ran_emailoctopus_jetpack_forms_admin_input_';

	/**
	 * Add the hooks for the settings page, its forms and the links on the Plugins screen.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_post_ran_emailoctopus_jetpack_forms_create_profile', array( __CLASS__, 'create_profile' ) );
		add_action( 'admin_post_ran_emailoctopus_jetpack_forms_save_profile_identity', array( __CLASS__, 'save_profile_identity' ) );
		add_action( 'admin_post_ran_emailoctopus_jetpack_forms_save_profile_behaviour', array( __CLASS__, 'save_profile_behaviour' ) );
		add_action( 'admin_post_ran_emailoctopus_jetpack_forms_delete_profile', array( __CLASS__, 'delete_profile' ) );
		add_action( 'admin_post_ran_emailoctopus_jetpack_forms_run_health_check', array( __CLASS__, 'run_health_check' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( RAN_EMAILOCTOPUS_JETPACK_FORMS_PLUGIN_FILE ), array( __CLASS__, 'plugin_action_links' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'plugin_row_meta' ), 10, 2 );
	}

	/**
	 * Load the styles, but only on this plugin's settings page.
	 *
	 * @param string $hook_suffix Current admin page, from WordPress.
	 * @return void
	 */
	public static function enqueue_assets( $hook_suffix ): void {
		if ( 'settings_page_' . self::PAGE_SLUG !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style( self::SHELL_STYLE_HANDLE, RAN_EMAILOCTOPUS_JETPACK_FORMS_PLUGIN_URL . 'assets/ran-admin-shell.css', array(), RAN_EMAILOCTOPUS_JETPACK_FORMS_VERSION );
		wp_enqueue_style( self::ADMIN_STYLE_HANDLE, RAN_EMAILOCTOPUS_JETPACK_FORMS_PLUGIN_URL . 'assets/admin.css', array( self::SHELL_STYLE_HANDLE ), RAN_EMAILOCTOPUS_JETPACK_FORMS_VERSION );
	}

	/**
	 * Add the page under Settings, for administrators only.
	 *
	 * @return void
	 */
	public static function add_page(): void {
		add_options_page(
			__( 'RAN EmailOctopus for Jetpack Forms', 'ran-emailoctopus-jetpack-forms' ),
			__( 'RAN EmailOctopus for Jetpack Forms', 'ran-emailoctopus-jetpack-forms' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Add a Settings link beside the plugin on the Plugins screen.
	 *
	 * Another plugin's filter can pass on something unexpected, so there are no native types.
	 *
	 * @param array<int|string,string> $links Existing links.
	 * @return array<int|string,string> Links with Settings first.
	 */
	public static function plugin_action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( self::page_url() ), esc_html__( 'Settings', 'ran-emailoctopus-jetpack-forms' ) )
		);
		return $links;
	}

	/**
	 * Add a link to the RAN GitHub page under this plugin's description on the Plugins screen.
	 *
	 * Another plugin's filter can pass on something unexpected, so there are no native types.
	 *
	 * @param array<int|string,string> $links Existing links.
	 * @param string                   $plugin_file Plugin the row is for.
	 * @return array<int|string,string> Links, unchanged for other plugins.
	 */
	public static function plugin_row_meta( $links, $plugin_file ) {
		if ( plugin_basename( RAN_EMAILOCTOPUS_JETPACK_FORMS_PLUGIN_FILE ) === $plugin_file ) {
			$links[] = sprintf(
				'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
				esc_url( 'https://github.com/RocketsAreNostalgic/' ),
				esc_html__( 'RAN GitHub', 'ran-emailoctopus-jetpack-forms' )
			);
		}
		return $links;
	}

	/**
	 * Show the settings page, in the tab and view named in the address.
	 *
	 * @return void
	 */
	public static function render_page(): void {
		self::require_capability();

		$view              = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'index'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin view routing.
		$active_tab        = self::get_active_tab( $view );
		$profile_id        = self::request_profile_id( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin view routing.
		$overview_url      = self::page_url( array( 'tab' => 'overview' ) );
		$settings_url      = self::page_url( array( 'tab' => 'settings' ) );
		$plugin_headers    = get_file_data(
			RAN_EMAILOCTOPUS_JETPACK_FORMS_PLUGIN_FILE,
			array(
				'author'     => 'Author',
				'author_uri' => 'Author URI',
			),
			'plugin'
		);
		$plugin_author     = is_string( $plugin_headers['author'] ?? null ) ? trim( $plugin_headers['author'] ) : '';
		$plugin_author_url = is_string( $plugin_headers['author_uri'] ?? null ) ? trim( $plugin_headers['author_uri'] ) : '';
		$ran_admin_shell   = array(
			'name'             => __( 'RAN EmailOctopus for Jetpack Forms', 'ran-emailoctopus-jetpack-forms' ),
			'home_url'         => $overview_url,
			'color_scheme'     => 'inverse',
			'strapline'        => __( 'Rockets Are Nostalgic', 'ran-emailoctopus-jetpack-forms' ),
			'logo'             => array(
				'url'    => RAN_EMAILOCTOPUS_JETPACK_FORMS_PLUGIN_URL . 'assets/ran-emailoctopus-mark.svg',
				'width'  => 32,
				'height' => 32,
			),
			'navigation_label' => __( 'RAN EmailOctopus', 'ran-emailoctopus-jetpack-forms' ),
			'navigation'       => array(
				array(
					'label'   => __( 'Overview', 'ran-emailoctopus-jetpack-forms' ),
					'url'     => $overview_url,
					'current' => 'overview' === $active_tab,
				),
				array(
					'label'   => __( 'Settings', 'ran-emailoctopus-jetpack-forms' ),
					'url'     => $settings_url,
					'current' => 'settings' === $active_tab,
				),
			),
		);
		?>
		<div class="ran-admin-shell-notices"><hr class="wp-header-end"></div>
		<?php include RAN_EMAILOCTOPUS_JETPACK_FORMS_PLUGIN_DIR . 'includes/generated/ran-admin-shell.php'; ?>
		<div class="wrap ran-emailoctopus-jetpack-forms-admin">
			<?php
			if ( 'overview' === $active_tab ) {
				self::render_overview();
			} else {
				self::render_notice();
				if ( 'create' === $view ) {
					self::render_identity_editor();
				} elseif ( 'edit' === $view ) {
					self::render_profile_editor( $profile_id );
				} elseif ( 'delete' === $view ) {
					self::render_delete_confirmation( $profile_id );
				} elseif ( 'health' === $view ) {
					self::render_health_view( $profile_id );
				} else {
					self::render_index();
				}
			}
			?>
			<hr>
			<div class="ran-emailoctopus-jetpack-forms-footer">
				<p>
					<?php
					/* translators: %s: current year. */
					echo esc_html( sprintf( __( 'Copyright © %s', 'ran-emailoctopus-jetpack-forms' ), wp_date( 'Y' ) ) );
					?>
					<?php if ( '' !== $plugin_author && '' !== $plugin_author_url ) : ?>
						<a href="<?php echo esc_url( $plugin_author_url ); ?>"><?php echo esc_html( $plugin_author ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $plugin_author ); ?>
					<?php endif; ?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Choose the tab to show, keeping older links to a settings view working without a `tab`.
	 *
	 * @param string $view View named in the address.
	 * @return string `overview` or `settings`.
	 */
	private static function get_active_tab( $view ): string {
		if ( ! isset( $_GET['tab'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view selection.
			return in_array( $view, array( 'create', 'edit', 'delete', 'health' ), true ) ? 'settings' : 'overview';
		}

		$tab = sanitize_key( wp_unslash( $_GET['tab'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view selection.

		return 'settings' === $tab ? 'settings' : 'overview';
	}

	/**
	 * Show the Overview tab, with what the plugin does and where to find help.
	 *
	 * @return void
	 */
	private static function render_overview(): void {
		?>
		<div class="ran-emailoctopus-overview">
			<section class="ran-emailoctopus-overview__panel" aria-labelledby="ran-emailoctopus-overview-title">
				<header class="ran-emailoctopus-overview__header">
					<div class="ran-emailoctopus-overview__brands" aria-hidden="true">
						<span class="ran-emailoctopus-overview__emailoctopus-brand">
							<img class="ran-emailoctopus-overview__emailoctopus-logo" src="<?php echo esc_url( RAN_EMAILOCTOPUS_JETPACK_FORMS_PLUGIN_URL . 'assets/emailoctopus-logo.svg' ); ?>" width="42" height="54" alt="" />
							<span class="ran-emailoctopus-overview__emailoctopus-name"><?php esc_html_e( 'EmailOctopus', 'ran-emailoctopus-jetpack-forms' ); ?></span>
						</span>
						<span class="ran-emailoctopus-overview__jetpack-brand">
							<span class="ran-emailoctopus-overview__plus">+</span>
							<img class="ran-emailoctopus-overview__jetpack-logo" src="<?php echo esc_url( RAN_EMAILOCTOPUS_JETPACK_FORMS_PLUGIN_URL . 'assets/jetpack-logo.svg' ); ?>" width="140" height="38" alt="" />
						</span>
					</div>
					<h2 id="ran-emailoctopus-overview-title"><?php esc_html_e( 'EmailOctopus subscriptions for Jetpack Forms', 'ran-emailoctopus-jetpack-forms' ); ?></h2>
				</header>
				<p><?php esc_html_e( 'RAN EmailOctopus for Jetpack Forms connects selected saved Jetpack forms to an EmailOctopus list or form while leaving Jetpack responsible for the form, notifications and feedback storage.', 'ran-emailoctopus-jetpack-forms' ); ?></p>
				<p><?php esc_html_e( 'Each integration profile owns its assigned forms, destination, field mappings, success page and visitor messages. Unassigned forms continue through Jetpack without EmailOctopus subscription behavior.', 'ran-emailoctopus-jetpack-forms' ); ?></p>
			</section>

			<section class="ran-emailoctopus-overview__panel" aria-labelledby="ran-emailoctopus-resources-title">
				<h2 id="ran-emailoctopus-resources-title"><?php esc_html_e( 'Documentation and support', 'ran-emailoctopus-jetpack-forms' ); ?></h2>
				<div class="ran-emailoctopus-overview__resources">
					<div class="ran-emailoctopus-overview__resource-group">
						<h3><?php esc_html_e( 'Jetpack Forms', 'ran-emailoctopus-jetpack-forms' ); ?></h3>
						<ul>
							<li><a href="https://jetpack.com/forms/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Jetpack Forms', 'ran-emailoctopus-jetpack-forms' ); ?></a></li>
							<li><a href="https://jetpack.com/resources/wordpress-contact-form/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'How to create a WordPress contact form', 'ran-emailoctopus-jetpack-forms' ); ?></a></li>
							<li><a href="https://jetpack.com/support/jetpack-blocks/contact-form/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Jetpack Form block support', 'ran-emailoctopus-jetpack-forms' ); ?></a></li>
						</ul>
					</div>
					<div class="ran-emailoctopus-overview__resource-group">
						<h3><?php esc_html_e( 'EmailOctopus', 'ran-emailoctopus-jetpack-forms' ); ?></h3>
						<ul>
							<li><a href="https://help.emailoctopus.com/article/92-integrating-with-wordpress" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Integrating EmailOctopus with WordPress', 'ran-emailoctopus-jetpack-forms' ); ?></a></li>
							<li><a href="https://help.emailoctopus.com/article/205-how-to-create-a-list" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Creating and managing lists', 'ran-emailoctopus-jetpack-forms' ); ?></a></li>
							<li><a href="https://help.emailoctopus.com/article/94-api-documentation" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'EmailOctopus API documentation', 'ran-emailoctopus-jetpack-forms' ); ?></a></li>
						</ul>
					</div>
					<div class="ran-emailoctopus-overview__resource-group">
						<h3><?php esc_html_e( 'Plugin support', 'ran-emailoctopus-jetpack-forms' ); ?></h3>
						<ul>
							<li><a href="https://github.com/RocketsAreNostalgic/ran-emailoctopus-jetpack-forms/issues" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Report an issue on GitHub', 'ran-emailoctopus-jetpack-forms' ); ?></a></li>
							<li><a href="https://github.com/RocketsAreNostalgic/ran-emailoctopus-jetpack-forms" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Plugin repository', 'ran-emailoctopus-jetpack-forms' ); ?></a></li>
						</ul>
					</div>
				</div>
			</section>
		</div>
		<?php
	}

	/**
	 * Handle the form that creates a profile, then open the new profile.
	 *
	 * @return void
	 */
	public static function create_profile(): void {
		self::require_capability();
		check_admin_referer( 'ran_emailoctopus_jetpack_forms_create_profile' );
		$input  = self::posted_profile_input();
		$result = Settings::create_profile( self::identity_input( $input ) );

		if ( is_wp_error( $result ) ) {
			self::redirect_with_error( $result, '', 'identity', $input, 'create' );
			return;
		}

		self::redirect(
			array(
				'view'       => 'edit',
				'profile_id' => $result,
				'notice'     => 'created',
			)
		);
	}

	/**
	 * Handle step 1 of the editor, which saves the name, forms and destination.
	 *
	 * @return void
	 */
	public static function save_profile_identity(): void {
		self::require_capability();
		$profile_id = self::request_profile_id( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Profile ID selects the nonce action verified immediately below.
		check_admin_referer( 'ran_emailoctopus_jetpack_forms_save_identity_' . $profile_id );
		$input  = self::posted_profile_input();
		$result = Settings::update_profile_stage_one(
			$profile_id,
			self::posted_revision(),
			self::identity_input( $input )
		);

		if ( is_wp_error( $result ) ) {
			self::redirect_with_error( $result, $profile_id, 'identity', $input, 'edit' );
			return;
		}

		self::redirect(
			array(
				'view'       => 'edit',
				'profile_id' => $profile_id,
				'notice'     => 'identity_saved',
			)
		);
	}

	/**
	 * Handle step 2 of the editor, which saves the fields, success page and messages.
	 *
	 * @return void
	 */
	public static function save_profile_behaviour(): void {
		self::require_capability();
		$profile_id = self::request_profile_id( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Profile ID selects the nonce action verified immediately below.
		check_admin_referer( 'ran_emailoctopus_jetpack_forms_save_behaviour_' . $profile_id );
		$input  = self::posted_profile_input();
		$result = Settings::update_profile_stage_two( $profile_id, self::posted_revision(), $input );

		if ( is_wp_error( $result ) ) {
			self::redirect_with_error( $result, $profile_id, 'behaviour', $input, 'edit' );
			return;
		}

		self::redirect(
			array(
				'view'       => 'edit',
				'profile_id' => $profile_id,
				'notice'     => 'behaviour_saved',
			)
		);
	}

	/**
	 * Handle the delete confirmation. The profile stays if it has changed since the page was opened.
	 *
	 * @return void
	 */
	public static function delete_profile(): void {
		self::require_capability();
		$profile_id = self::request_profile_id( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Profile ID selects the nonce action verified immediately below.
		check_admin_referer( 'ran_emailoctopus_jetpack_forms_delete_profile_' . $profile_id );
		$result = Settings::delete_profile( $profile_id, self::posted_revision() );

		if ( is_wp_error( $result ) ) {
			self::redirect_with_error( $result, $profile_id, 'delete', array(), 'delete' );
			return;
		}

		delete_transient( self::health_transient_key( $profile_id ) );
		self::redirect( array( 'notice' => 'deleted' ) );
	}

	/**
	 * Handle the Health button, and keep the result for 30 minutes for this administrator.
	 *
	 * @return void
	 */
	public static function run_health_check(): void {
		self::require_capability();
		$profile_id = self::request_profile_id( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Profile ID selects the nonce action verified immediately below.
		check_admin_referer( 'ran_emailoctopus_jetpack_forms_health_' . $profile_id );
		$profile = Settings::get_profile( $profile_id );

		if ( null === $profile || self::posted_revision() !== (int) $profile['revision'] ) {
			self::redirect_with_error(
				new \WP_Error( 'ran_emailoctopus_jetpack_forms_profile_conflict', __( 'This profile changed before the health check ran. Reload and try again.', 'ran-emailoctopus-jetpack-forms' ) ),
				$profile_id,
				'health',
				array(),
				'health'
			);
			return;
		}

		$result = HealthCheck::run( $profile_id );

		if ( is_wp_error( $result ) ) {
			self::redirect_with_error( $result, $profile_id, 'health', array(), 'health' );
			return;
		}

		set_transient( self::health_transient_key( $profile_id ), $result, 30 * MINUTE_IN_SECONDS );
		self::redirect(
			array(
				'view'       => 'health',
				'profile_id' => $profile_id,
				'notice'     => 'health_complete',
			)
		);
	}

	/**
	 * Show the list of profiles, without contacting EmailOctopus.
	 *
	 * @return void
	 */
	private static function render_index(): void {
		$store = Settings::get_store();
		?>
		<p><?php esc_html_e( 'Each integration profile owns its saved Jetpack forms, EmailOctopus destination, mappings, success page and visitor messages.', 'ran-emailoctopus-jetpack-forms' ); ?></p>
		<p><a class="button button-primary" href="<?php echo esc_url( self::page_url( array( 'view' => 'create' ) ) ); ?>"><?php esc_html_e( 'Add integration profile', 'ran-emailoctopus-jetpack-forms' ); ?></a></p>
		<?php
		if ( is_wp_error( $store ) ) {
			self::render_error_box( $store->get_error_message() );
			return;
		}

		$profiles = IntegrationResolver::get_profiles();

		if ( empty( $profiles ) ) {
			?>
			<div class="ran-profile-panel">
				<h2><?php esc_html_e( 'No integration profiles yet', 'ran-emailoctopus-jetpack-forms' ); ?></h2>
				<p><?php esc_html_e( 'Create a profile to assign saved Jetpack forms and configure their EmailOctopus behavior.', 'ran-emailoctopus-jetpack-forms' ); ?></p>
			</div>
			<?php
			return;
		}
		?>
		<table class="widefat striped">
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Profile', 'ran-emailoctopus-jetpack-forms' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Assigned forms', 'ran-emailoctopus-jetpack-forms' ); ?></th>
				<th scope="col"><?php esc_html_e( 'EmailOctopus destination', 'ran-emailoctopus-jetpack-forms' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Coverage', 'ran-emailoctopus-jetpack-forms' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Last health result', 'ran-emailoctopus-jetpack-forms' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Actions', 'ran-emailoctopus-jetpack-forms' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $profiles as $profile ) : ?>
				<?php
				$profile_id = $profile->get_id();
				$summary    = HealthCheck::get_profile_summary( $profile_id );
				$health     = get_transient( self::health_transient_key( $profile_id ) );
				$current    = HealthCheck::is_current_result( $health, $profile_id );
				?>
				<tr>
					<th scope="row"><?php echo esc_html( $profile->get_label() ); ?></th>
					<td><?php echo esc_html( self::saved_forms_label( $profile->get_form_ids() ) ); ?></td>
					<td><?php echo esc_html( self::destination_label( $profile->get_configuration() ) ); ?></td>
					<td>
						<?php
						if ( is_wp_error( $summary ) ) {
							echo esc_html( $summary->get_error_message() );
						} else {
							echo esc_html( sprintf( /* translators: 1: routing count, 2: selected count, 3: subscription count. */ __( '%1$d/%2$d routed; %3$d subscribed', 'ran-emailoctopus-jetpack-forms' ), $summary['routing_count'], $summary['selected_count'], $summary['subscription_count'] ) );
						}
						?>
					</td>
					<td><?php echo esc_html( $current ? ucfirst( (string) $health['overall'] ) : ( false === $health ? __( 'Not checked', 'ran-emailoctopus-jetpack-forms' ) : __( 'Stale', 'ran-emailoctopus-jetpack-forms' ) ) ); ?></td>
					<td><div class="ran-actions">
						<a class="button button-small" href="
						<?php
						echo esc_url(
							self::page_url(
								array(
									'view'       => 'edit',
									'profile_id' => $profile_id,
								)
							)
						);
						?>
																"><?php esc_html_e( 'Edit', 'ran-emailoctopus-jetpack-forms' ); ?></a>
						<?php self::render_health_form( $profile ); ?>
						<a class="button button-small" href="
						<?php
						echo esc_url(
							self::page_url(
								array(
									'view'       => 'delete',
									'profile_id' => $profile_id,
								)
							)
						);
						?>
																"><?php esc_html_e( 'Delete', 'ran-emailoctopus-jetpack-forms' ); ?></a>
					</div></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Show both steps of the editor for a saved profile.
	 *
	 * @param string $profile_id Profile UUID, or an empty string.
	 * @return void
	 */
	private static function render_profile_editor( string $profile_id ): void {
		$profile = Settings::get_profile( $profile_id );

		if ( null === $profile ) {
			self::render_error_box( __( 'That integration profile no longer exists.', 'ran-emailoctopus-jetpack-forms' ) );
			return;
		}

		self::render_identity_editor( $profile_id, $profile );
		self::render_behaviour_editor( $profile_id, $profile );
	}

	/**
	 * Show step 1 of the editor, with any values that were just refused.
	 *
	 * @param string                   $profile_id Profile UUID, or an empty string for a new profile.
	 * @param array<string,mixed>|null $profile Saved profile, or null for a new one.
	 * @return void
	 */
	private static function render_identity_editor( string $profile_id = '', ?array $profile = null ): void {
		$is_new   = '' === $profile_id;
		$defaults = null === $profile ? Settings::get_profile_defaults() : $profile;
		$input    = self::rejected_input( $profile_id, 'identity' );
		$values   = is_array( $input ) ? array_replace( $defaults, self::identity_input( $input ) ) : $defaults;
		$revision = (int) ( $defaults['revision'] ?? 0 );
		$selected = Settings::normalize_form_ids( $values['form_ids'] ?? array() );
		?>
		<div class="ran-profile-panel">
			<h2><?php echo esc_html( $is_new ? __( 'Create integration profile', 'ran-emailoctopus-jetpack-forms' ) : __( 'Step 1 — Identity and assignment', 'ran-emailoctopus-jetpack-forms' ) ); ?></h2>
			<p><a href="<?php echo esc_url( self::page_url() ); ?>"><?php esc_html_e( 'Back to integrations', 'ran-emailoctopus-jetpack-forms' ); ?></a></p>
			<p><?php esc_html_e( 'Save this stage to refresh the field choices in Step 2. It never clears behavior saved below.', 'ran-emailoctopus-jetpack-forms' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( $is_new ? 'ran_emailoctopus_jetpack_forms_create_profile' : 'ran_emailoctopus_jetpack_forms_save_profile_identity' ); ?>" />
				<?php if ( $is_new ) : ?>
					<?php wp_nonce_field( 'ran_emailoctopus_jetpack_forms_create_profile' ); ?>
				<?php else : ?>
					<input type="hidden" name="profile_id" value="<?php echo esc_attr( $profile_id ); ?>" />
					<input type="hidden" name="profile_revision" value="<?php echo esc_attr( (string) $revision ); ?>" />
					<?php wp_nonce_field( 'ran_emailoctopus_jetpack_forms_save_identity_' . $profile_id ); ?>
				<?php endif; ?>
				<p>
					<label for="ran-profile-label"><strong><?php esc_html_e( 'Profile name', 'ran-emailoctopus-jetpack-forms' ); ?></strong></label><br />
					<input class="regular-text" id="ran-profile-label" name="profile[label]" required type="text" value="<?php echo esc_attr( (string) ( $values['label'] ?? '' ) ); ?>" />
				</p>
				<?php self::render_saved_form_choices( $profile_id, $selected ); ?>
				<?php self::render_destination_choice( $values['destination'] ?? array() ); ?>
				<?php submit_button( __( 'Save and refresh field choices', 'ran-emailoctopus-jetpack-forms' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Show step 2 of the editor, whose choices depend on the forms saved in step 1.
	 *
	 * @param string              $profile_id Profile UUID.
	 * @param array<string,mixed> $profile Saved profile.
	 * @return void
	 */
	private static function render_behaviour_editor( string $profile_id, array $profile ): void {
		$input  = self::rejected_input( $profile_id, 'behaviour' );
		$values = is_array( $input ) ? array_replace( $profile, $input ) : $profile;
		$forms  = Settings::normalize_form_ids( $profile['form_ids'] ?? array() );
		$all    = EmailOctopusFieldMapper::get_source_fields( $forms );
		$email  = EmailOctopusFieldMapper::get_email_source_fields( $forms );
		$optin  = EmailOctopusFieldMapper::get_newsletter_source_fields( $forms );
		?>
		<div class="ran-profile-panel">
			<h2><?php esc_html_e( 'Step 2 — Behavior', 'ran-emailoctopus-jetpack-forms' ); ?></h2>
			<p><?php esc_html_e( 'These choices are derived from the forms persisted in Step 1. This save never changes form ownership or the EmailOctopus destination.', 'ran-emailoctopus-jetpack-forms' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ran_emailoctopus_jetpack_forms_save_profile_behaviour" />
				<input type="hidden" name="profile_id" value="<?php echo esc_attr( $profile_id ); ?>" />
				<input type="hidden" name="profile_revision" value="<?php echo esc_attr( (string) (int) $profile['revision'] ); ?>" />
				<?php wp_nonce_field( 'ran_emailoctopus_jetpack_forms_save_behaviour_' . $profile_id ); ?>
				<?php self::render_source_select( 'email_source', __( 'Email source', 'ran-emailoctopus-jetpack-forms' ), $email, (string) ( $values['email_source'] ?? '' ) ); ?>
				<?php self::render_source_select( 'consent_source', __( 'Newsletter consent source', 'ran-emailoctopus-jetpack-forms' ), $optin, (string) ( $values['consent_source'] ?? '' ) ); ?>
				<?php self::render_field_mapping( $profile_id, $values, $all ); ?>
				<p>
					<label for="ran-success-page"><strong><?php esc_html_e( 'Success page', 'ran-emailoctopus-jetpack-forms' ); ?></strong></label><br />
					<?php
					wp_dropdown_pages(
						array(
							'name'              => 'profile[success_page_id]',
							'id'                => 'ran-success-page',
							'selected'          => absint( $values['success_page_id'] ?? 0 ),
							'show_option_none'  => esc_html__( '— Select a published page —', 'ran-emailoctopus-jetpack-forms' ),
							'option_none_value' => '0',
							'post_status'       => 'publish',
						)
					);
					?>
				</p>
				<?php self::render_message_fields( $values['messages'] ?? array() ); ?>
				<p><strong><?php esc_html_e( 'Success-page shortcode', 'ran-emailoctopus-jetpack-forms' ); ?></strong><br /><input aria-describedby="ran-success-page-shortcode-description" class="large-text code" readonly type="text" value="[<?php echo esc_attr( SubmissionMessages::SHORTCODE ); ?>]" /></p>
				<p class="description" id="ran-success-page-shortcode-description"><?php esc_html_e( 'This is the plugin\'s only success-page shortcode; every integration profile uses it. Each profile selects one success page, and every form assigned to it shares that page and its visitor messages. Use separate profiles for forms that need different success pages or messages. Multiple profiles may select the same success page because the one-time result token selects the correct profile message.', 'ran-emailoctopus-jetpack-forms' ); ?></p>
				<?php submit_button( __( 'Save profile behavior', 'ran-emailoctopus-jetpack-forms' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Ask before deleting a profile, and show what it handles.
	 *
	 * @param string $profile_id Profile UUID, or an empty string.
	 * @return void
	 */
	private static function render_delete_confirmation( string $profile_id ): void {
		$profile = IntegrationResolver::get_profile( $profile_id );
		if ( null === $profile ) {
			self::render_error_box( __( 'That integration profile no longer exists.', 'ran-emailoctopus-jetpack-forms' ) );
			return;
		}
		$form_summary        = self::saved_forms_label( $profile->get_form_ids() );
		$destination_summary = self::destination_label( $profile->get_configuration() );
		?>
		<div class="ran-profile-panel">
			<h2><?php esc_html_e( 'Delete integration profile', 'ran-emailoctopus-jetpack-forms' ); ?></h2>
			<p><?php echo esc_html( sprintf( /* translators: %s: profile label. */ __( 'Delete “%s”? Its assigned forms will return to native Jetpack handling.', 'ran-emailoctopus-jetpack-forms' ), $profile->get_label() ) ); ?></p>
			<p><strong><?php esc_html_e( 'Assigned forms:', 'ran-emailoctopus-jetpack-forms' ); ?></strong> <?php echo esc_html( $form_summary ); ?></p>
			<p><strong><?php esc_html_e( 'EmailOctopus destination:', 'ran-emailoctopus-jetpack-forms' ); ?></strong> <?php echo esc_html( $destination_summary ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ran_emailoctopus_jetpack_forms_delete_profile" />
				<input type="hidden" name="profile_id" value="<?php echo esc_attr( $profile_id ); ?>" />
				<input type="hidden" name="profile_revision" value="<?php echo esc_attr( (string) $profile->get_revision() ); ?>" />
				<?php wp_nonce_field( 'ran_emailoctopus_jetpack_forms_delete_profile_' . $profile_id ); ?>
				<?php submit_button( __( 'Delete profile', 'ran-emailoctopus-jetpack-forms' ), 'delete' ); ?>
				<a href="<?php echo esc_url( self::page_url() ); ?>"><?php esc_html_e( 'Cancel', 'ran-emailoctopus-jetpack-forms' ); ?></a>
			</form>
		</div>
		<?php
	}

	/**
	 * Show the last health result, or the local checks if the settings have changed since.
	 *
	 * @param string $profile_id Profile UUID, or an empty string.
	 * @return void
	 */
	private static function render_health_view( string $profile_id ): void {
		$profile = IntegrationResolver::get_profile( $profile_id );
		if ( null === $profile ) {
			self::render_error_box( __( 'That integration profile no longer exists.', 'ran-emailoctopus-jetpack-forms' ) );
			return;
		}

		$cached = get_transient( self::health_transient_key( $profile_id ) );
		$health = HealthCheck::is_current_result( $cached, $profile_id ) ? $cached : HealthCheck::get_profile_summary( $profile_id );
		?>
		<div class="ran-profile-panel">
			<h2><?php echo esc_html( sprintf( /* translators: %s: profile label. */ __( 'Health — %s', 'ran-emailoctopus-jetpack-forms' ), $profile->get_label() ) ); ?></h2>
			<?php if ( is_wp_error( $health ) ) : ?>
				<?php self::render_error_box( $health->get_error_message() ); ?>
			<?php else : ?>
				<p><strong><?php esc_html_e( 'State:', 'ran-emailoctopus-jetpack-forms' ); ?></strong> <?php echo esc_html( ucfirst( (string) $health['overall'] ) ); ?></p>
				<ul>
				<?php foreach ( (array) $health['checks'] as $check ) : ?>
					<li class="ran-health-<?php echo esc_attr( sanitize_html_class( (string) ( $check['status'] ?? '' ) ) ); ?>"><strong><?php echo esc_html( (string) ( $check['label'] ?? '' ) ); ?>:</strong> <?php echo esc_html( (string) ( $check['message'] ?? '' ) ); ?></li>
				<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php self::render_health_form( $profile ); ?>
			<p><a href="<?php echo esc_url( self::page_url() ); ?>"><?php esc_html_e( 'Back to integrations', 'ran-emailoctopus-jetpack-forms' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Show the button that runs a health check.
	 *
	 * @param IntegrationProfile $profile Profile to check.
	 * @return void
	 */
	private static function render_health_form( IntegrationProfile $profile ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ran_emailoctopus_jetpack_forms_run_health_check" />
			<input type="hidden" name="profile_id" value="<?php echo esc_attr( $profile->get_id() ); ?>" />
			<input type="hidden" name="profile_revision" value="<?php echo esc_attr( (string) $profile->get_revision() ); ?>" />
			<?php wp_nonce_field( 'ran_emailoctopus_jetpack_forms_health_' . $profile->get_id() ); ?>
			<button class="button button-small" type="submit"><?php esc_html_e( 'Health', 'ran-emailoctopus-jetpack-forms' ); ?></button>
		</form>
		<?php
	}

	/**
	 * Show a checkbox for each published form, and for any chosen form that's no longer available.
	 *
	 * @param string         $profile_id Profile UUID, or an empty string for a new profile.
	 * @param array<int,int> $selected Form IDs chosen in this profile.
	 * @return void
	 */
	private static function render_saved_form_choices( string $profile_id, array $selected ): void {
		$forms             = get_posts(
			array(
				'post_type'   => 'jetpack_form',
				'post_status' => 'publish',
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);
		$owners            = array();
		$seen              = array();
		$locations_by_form = self::get_saved_form_locations( wp_list_pluck( $forms, 'ID' ) );

		foreach ( IntegrationResolver::get_profiles() as $other ) {
			foreach ( $other->get_form_ids() as $form_id ) {
				$owners[ $form_id ] = array(
					'id'    => $other->get_id(),
					'label' => $other->get_label(),
				);
			}
		}
		?>
		<fieldset>
			<legend><?php esc_html_e( 'Saved Jetpack forms', 'ran-emailoctopus-jetpack-forms' ); ?></legend>
			<p class="description"><?php esc_html_e( 'One saved form can belong to only one profile. Clear every checkbox to leave this profile intentionally unassigned.', 'ran-emailoctopus-jetpack-forms' ); ?></p>
			<?php foreach ( $forms as $form ) : ?>
				<?php
				$form_id  = (int) $form->ID;
				$seen[]   = $form_id;
				$owner    = $owners[ $form_id ] ?? null;
				$disabled = is_array( $owner ) && $owner['id'] !== $profile_id;
				?>
				<div class="ran-form-choice">
					<label>
					<input name="profile[form_ids][]" type="checkbox" value="<?php echo esc_attr( (string) $form_id ); ?>" <?php checked( in_array( $form_id, $selected, true ) ); ?> <?php disabled( $disabled ); ?> />
					<?php echo esc_html( self::saved_form_label( $form ) ); ?>
					<?php
					if ( $disabled ) :
						?>
						<span class="description"><?php echo esc_html( sprintf( /* translators: %s: owning profile label. */ __( ' — assigned to %s', 'ran-emailoctopus-jetpack-forms' ), $owner['label'] ) ); ?></span><?php endif; ?>
					</label>
					<?php self::render_saved_form_locations( $locations_by_form[ $form_id ] ?? array() ); ?>
				</div>
			<?php endforeach; ?>
			<?php foreach ( array_diff( $selected, $seen ) as $form_id ) : ?>
				<label class="ran-form-choice"><input checked name="profile[form_ids][]" type="checkbox" value="<?php echo esc_attr( (string) $form_id ); ?>" /> <?php echo esc_html( sprintf( /* translators: %d: unavailable stored form ID. */ __( 'Unavailable selected form #%d — uncheck to remove', 'ran-emailoctopus-jetpack-forms' ), $form_id ) ); ?></label>
			<?php endforeach; ?>
			<?php
			if ( empty( $forms ) && empty( $selected ) ) :
				?>
				<p><?php esc_html_e( 'No published saved Jetpack forms are available.', 'ran-emailoctopus-jetpack-forms' ); ?></p><?php endif; ?>
		</fieldset>
		<?php
	}

	/**
	 * List the content that uses a form, with links to edit it.
	 *
	 * @param list<array{label:string,url:string}> $locations Where the form is used.
	 * @return void
	 */
	private static function render_saved_form_locations( array $locations ): void {
		if ( empty( $locations ) ) {
			?>
			<span class="description"><?php esc_html_e( ' — not currently used in published, scheduled, private, pending, or draft content.', 'ran-emailoctopus-jetpack-forms' ); ?></span>
			<?php
			return;
		}
		?>
		<span class="description"><?php esc_html_e( 'Used on:', 'ran-emailoctopus-jetpack-forms' ); ?></span>
		<ul class="ran-form-locations">
			<?php foreach ( $locations as $location ) : ?>
				<li>
					<?php if ( '' !== $location['url'] ) : ?>
						<a href="<?php echo esc_url( $location['url'] ); ?>"><?php echo esc_html( $location['label'] ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $location['label'] ); ?>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * Find the content that uses each of these saved forms, as a block or a shortcode.
	 *
	 * @param array<int,int|string> $form_ids Saved form IDs.
	 * @return array<int,list<array{label:string,url:string}>> Locations by saved form ID.
	 */
	private static function get_saved_form_locations( array $form_ids ): array {
		$form_ids = Settings::normalize_form_ids( $form_ids );

		if ( empty( $form_ids ) ) {
			return array();
		}

		$wanted = array_fill_keys( $form_ids, true );
		$found  = array();

		global $wpdb;
		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type != %s AND post_status IN ('publish', 'future', 'draft', 'pending', 'private') AND ( post_content LIKE %s OR post_content LIKE %s ) ORDER BY post_type ASC, post_title ASC, ID ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core posts table name is trusted.
				'jetpack_form',
				'%' . $wpdb->esc_like( '"ref":' ) . '%',
				'%' . $wpdb->esc_like( '[contact-form' ) . '%'
			)
		);

		foreach ( $post_ids as $post_id ) {
			$post = get_post( $post_id );

			if ( ! $post instanceof \WP_Post ) {
				continue;
			}

			$referenced = array();
			foreach ( parse_blocks( (string) $post->post_content ) as $block ) {
				self::collect_saved_form_references( $block, $wanted, $referenced );
			}
			self::collect_saved_form_shortcode_references( (string) $post->post_content, $wanted, $referenced );

			if ( empty( $referenced ) ) {
				continue;
			}

			$post_type = get_post_type_object( $post->post_type );
			$status    = get_post_status_object( $post->post_status );
			$title     = '' !== trim( (string) $post->post_title ) ? $post->post_title : __( 'Untitled content', 'ran-emailoctopus-jetpack-forms' );
			$label     = sprintf(
				/* translators: 1: content title, 2: content type, 3: content status. */
				__( '%1$s (%2$s, %3$s)', 'ran-emailoctopus-jetpack-forms' ),
				$title,
				$post_type ? $post_type->labels->singular_name : $post->post_type,
				$status ? $status->label : $post->post_status
			);

			foreach ( array_keys( $referenced ) as $form_id ) {
				$found[ $form_id ][] = array(
					'label' => $label,
					'url'   => (string) get_edit_post_link( $post->ID, '' ),
				);
			}
		}

		return $found;
	}

	/**
	 * Note which saved forms a block uses, including the blocks inside it.
	 *
	 * @param array<string,mixed> $block Parsed block data.
	 * @param array<int,bool>     $wanted Form IDs to look for.
	 * @param array<int,bool>     $referenced Form IDs found so far.
	 * @return void
	 */
	private static function collect_saved_form_references( $block, array $wanted, array &$referenced ): void {
		if ( 'jetpack/contact-form' === (string) ( $block['blockName'] ?? '' ) ) {
			$form_id = absint( $block['attrs']['ref'] ?? 0 );

			if ( isset( $wanted[ $form_id ] ) ) {
				$referenced[ $form_id ] = true;
			}
		}

		foreach ( (array) ( $block['innerBlocks'] ?? array() ) as $inner_block ) {
			self::collect_saved_form_references( $inner_block, $wanted, $referenced );
		}
	}

	/**
	 * Note which saved forms are used through Jetpack's older contact-form shortcode.
	 *
	 * @param string          $content Post content.
	 * @param array<int,bool> $wanted Form IDs to look for.
	 * @param array<int,bool> $referenced Form IDs found so far.
	 * @return void
	 */
	private static function collect_saved_form_shortcode_references( string $content, array $wanted, array &$referenced ): void {
		$pattern = get_shortcode_regex( array( 'contact-form' ) );

		if ( ! preg_match_all( '/' . $pattern . '/', $content, $matches, PREG_SET_ORDER ) ) {
			return;
		}

		foreach ( $matches as $match ) {
			$attributes = shortcode_parse_atts( $match[3] ?? '' );
			$form_id    = absint( is_array( $attributes ) ? ( $attributes['ref'] ?? 0 ) : 0 );

			if ( isset( $wanted[ $form_id ] ) ) {
				$referenced[ $form_id ] = true;
			}
		}
	}

	/**
	 * Show the menu of EmailOctopus forms and lists.
	 *
	 * It asks EmailOctopus for them. If that fails, the saved choice stays in the menu.
	 *
	 * @param mixed $destination Saved destination, with a `type` and `id`.
	 * @return void
	 */
	private static function render_destination_choice( mixed $destination ): void {
		$destination = is_array( $destination ) ? $destination : array();
		$selected    = self::destination_value( $destination );
		$forms       = EmailOctopusApi::get_forms();
		$options     = array();

		/* translators: Shown in place of an EmailOctopus form or list name that is empty. */
		$untitled = __( 'Untitled', 'ran-emailoctopus-jetpack-forms' );

		if ( ! is_wp_error( $forms ) ) {
			foreach ( $forms as $form ) {
				$form_id = $form['id'];
				$list_id = $form['list_id'];
				if ( '' !== $form_id ) {
					$options[ 'form:' . $form_id ] = sprintf( /* translators: 1: form name, 2: form ID. */ __( 'Form: %1$s (%2$s)', 'ran-emailoctopus-jetpack-forms' ), '' !== $form['name'] ? $form['name'] : $untitled, $form_id );
				}
				if ( '' !== $list_id ) {
					$options[ 'list:' . $list_id ] = sprintf( /* translators: 1: list name, 2: list ID. */ __( 'List: %1$s (%2$s)', 'ran-emailoctopus-jetpack-forms' ), '' !== $form['list_name'] ? $form['list_name'] : $untitled, $list_id );
				}
			}
		}

		if ( '' !== $selected && ! isset( $options[ $selected ] ) ) {
			$options[ $selected ] = sprintf( /* translators: %s: stored destination value. */ __( 'Stored destination unavailable from API: %s', 'ran-emailoctopus-jetpack-forms' ), $selected );
		}
		?>
		<p><label for="ran-profile-destination"><strong><?php esc_html_e( 'EmailOctopus destination', 'ran-emailoctopus-jetpack-forms' ); ?></strong></label><br />
		<select id="ran-profile-destination" name="profile[destination_value]">
			<option value=""><?php esc_html_e( '— Not configured —', 'ran-emailoctopus-jetpack-forms' ); ?></option>
			<?php
			foreach ( $options as $value => $label ) :
				?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $selected, $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
		</select></p>
		<?php
		if ( is_wp_error( $forms ) ) :
			?>
			<p class="description"><?php echo esc_html( $forms->get_error_message() ); ?> <?php esc_html_e( 'The stored choice is preserved.', 'ran-emailoctopus-jetpack-forms' ); ?></p><?php endif; ?>
		<?php
	}

	/**
	 * Show a menu of form fields. A saved field that's no longer available stays in the menu.
	 *
	 * @param string                     $key Setting name.
	 * @param string                     $label Translated label.
	 * @param list<array<string,string>> $fields Fields to choose from.
	 * @param string                     $selected Key of the chosen field.
	 * @return void
	 */
	private static function render_source_select( string $key, $label, array $fields, string $selected ): void {
		$known = array_column( $fields, 'key' );
		?>
		<p><label for="ran-<?php echo esc_attr( $key ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label><br />
		<select id="ran-<?php echo esc_attr( $key ); ?>" name="profile[<?php echo esc_attr( $key ); ?>]">
			<option value=""><?php esc_html_e( '— Not configured —', 'ran-emailoctopus-jetpack-forms' ); ?></option>
			<?php
			if ( '' !== $selected && ! in_array( $selected, $known, true ) ) :
				?>
				<option selected value="<?php echo esc_attr( $selected ); ?>"><?php echo esc_html( sprintf( /* translators: %s: stale source key. */ __( 'Stored unavailable source: %s', 'ran-emailoctopus-jetpack-forms' ), $selected ) ); ?></option><?php endif; ?>
			<?php
			foreach ( $fields as $field ) :
				?>
				<option value="<?php echo esc_attr( (string) $field['key'] ); ?>" <?php selected( $selected, (string) $field['key'] ); ?>><?php echo esc_html( self::field_label( $field ) ); ?></option><?php endforeach; ?>
		</select></p>
		<?php
	}

	/**
	 * Show a pair of menus for each custom field in the EmailOctopus list.
	 *
	 * It asks EmailOctopus for them. Mappings already saved are shown even if that fails.
	 *
	 * @param string                     $profile_id Profile UUID.
	 * @param array<string,mixed>        $values Profile values being edited.
	 * @param list<array<string,string>> $source_fields Form fields to choose from.
	 * @return void
	 */
	private static function render_field_mapping( string $profile_id, array $values, array $source_fields ): void {
		$stored = is_array( $values['field_map'] ?? null ) ? $values['field_map'] : array();
		$remote = self::get_remote_custom_fields( $profile_id );
		$fields = is_wp_error( $remote ) ? array() : $remote;
		$tags   = array();

		foreach ( $fields as $field ) {
			$tag = (string) ( $field['tag'] ?? '' );
			if ( '' !== $tag ) {
				$tags[ $tag ] = (string) ( $field['label'] ?? $tag );
			}
		}
		foreach ( $stored as $tag => $mapping ) {
			if ( is_array( $mapping ) ) {
				$tags[ $tag ] = $tags[ $tag ] ?? $tag;
			}
		}
		?>
		<fieldset><legend><?php esc_html_e( 'Custom field mappings', 'ran-emailoctopus-jetpack-forms' ); ?></legend>
		<?php
		if ( is_wp_error( $remote ) ) :
			?>
			<p class="description"><?php echo esc_html( $remote->get_error_message() ); ?> <?php esc_html_e( 'Stored mappings remain available and will not be rewritten unless this stage is saved.', 'ran-emailoctopus-jetpack-forms' ); ?></p><?php endif; ?>
		<?php
		if ( empty( $tags ) ) :
			?>
			<p><?php esc_html_e( 'No custom EmailOctopus fields are available for this destination.', 'ran-emailoctopus-jetpack-forms' ); ?></p><?php endif; ?>
		<?php foreach ( $tags as $tag => $label ) : ?>
			<?php $mapping = is_array( $stored[ $tag ] ?? null ) ? $stored[ $tag ] : array(); ?>
			<p><strong><?php echo esc_html( sprintf( '%s (%s)', $label, $tag ) ); ?></strong><br />
			<select name="profile[field_map][<?php echo esc_attr( $tag ); ?>][source]">
				<option value=""><?php esc_html_e( '— Do not send —', 'ran-emailoctopus-jetpack-forms' ); ?></option>
				<?php $current = (string) ( $mapping['source'] ?? '' ); ?>
				<?php
				if ( '' !== $current && ! in_array( $current, array_column( $source_fields, 'key' ), true ) ) :
					?>
					<?php /* translators: %s: stale source key. */ ?>
					<option selected value="<?php echo esc_attr( $current ); ?>"><?php echo esc_html( sprintf( __( 'Stored unavailable source: %s', 'ran-emailoctopus-jetpack-forms' ), $current ) ); ?></option><?php endif; ?>
				<?php
				foreach ( $source_fields as $field ) :
					?>
					<option value="<?php echo esc_attr( (string) $field['key'] ); ?>" <?php selected( $current, (string) $field['key'] ); ?>><?php echo esc_html( self::field_label( $field ) ); ?></option><?php endforeach; ?>
			</select>
			<select aria-label="<?php echo esc_attr( sprintf( /* translators: %s: EmailOctopus field tag. */ __( 'Transform for %s', 'ran-emailoctopus-jetpack-forms' ), $tag ) ); ?>" name="profile[field_map][<?php echo esc_attr( $tag ); ?>][transform]">
				<?php
				foreach ( EmailOctopusFieldMapper::get_transform_options() as $value => $option_label ) :
					?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) ( $mapping['transform'] ?? 'as_is' ), $value ); ?>><?php echo esc_html( $option_label ); ?></option><?php endforeach; ?>
			</select></p>
		<?php endforeach; ?>
		</fieldset>
		<?php
	}

	/**
	 * Show a text box for each of the four visitor messages.
	 *
	 * @param mixed $messages Messages keyed by signup result.
	 * @return void
	 */
	private static function render_message_fields( mixed $messages ): void {
		$messages = is_array( $messages ) ? $messages : array();
		$labels   = array(
			'pending'    => __( 'Pending confirmation message', 'ran-emailoctopus-jetpack-forms' ),
			'subscribed' => __( 'Subscribed message', 'ran-emailoctopus-jetpack-forms' ),
			'existing'   => __( 'Existing subscriber message', 'ran-emailoctopus-jetpack-forms' ),
			'failed'     => __( 'Subscription failed message', 'ran-emailoctopus-jetpack-forms' ),
		);
		foreach ( $labels as $key => $label ) {
			?>
			<p><label for="ran-message-<?php echo esc_attr( $key ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label><br /><textarea class="large-text" id="ran-message-<?php echo esc_attr( $key ); ?>" name="profile[messages][<?php echo esc_attr( $key ); ?>]" rows="3"><?php echo esc_textarea( (string) ( $messages[ $key ] ?? '' ) ); ?></textarea></p>
			<?php
		}
	}

	/**
	 * Ask EmailOctopus for the custom fields in the profile's list.
	 *
	 * @param string $profile_id Profile UUID.
	 * @return list<array{tag:string,type:string,label:string}>|\WP_Error Custom fields, or why they couldn't be read.
	 */
	private static function get_remote_custom_fields( string $profile_id ): array|\WP_Error {
		$configuration = IntegrationResolver::get_profile( $profile_id );
		if ( null === $configuration ) {
			return array();
		}
		$config  = $configuration->get_configuration();
		$list_id = trim( (string) ( $config['emailoctopus_list_id'] ?? '' ) );
		$form_id = trim( (string) ( $config['emailoctopus_form_id'] ?? '' ) );

		if ( '' === $list_id && '' !== $form_id ) {
			$form = EmailOctopusApi::get_form( $form_id );
			if ( is_wp_error( $form ) ) {
				return $form;
			}
			$list_id = sanitize_text_field( (string) ( $form['list_id'] ?? '' ) );
		}
		if ( '' === $list_id ) {
			return array();
		}
		$list = EmailOctopusApi::get_list( $list_id );
		return is_wp_error( $list ) ? $list : EmailOctopusFieldMapper::get_custom_fields( $list );
	}

	/**
	 * Pick out the step 1 values, and split the destination menu's value into a type and ID.
	 *
	 * @param array<int|string,mixed> $input Submitted profile values, not yet sanitized.
	 * @return array{label:string,form_ids:mixed,destination:array{type:string,id:string}} Step 1 values.
	 */
	private static function identity_input( array $input ): array {
		$value = sanitize_text_field( (string) ( $input['destination_value'] ?? self::destination_value( $input['destination'] ?? array() ) ) );
		$type  = '';
		$id    = '';
		if ( preg_match( '/^(form|list):(.+)$/', $value, $matches ) ) {
			$type = $matches[1];
			$id   = sanitize_text_field( $matches[2] );
		}
		return array(
			'label'       => (string) ( $input['label'] ?? '' ),
			'form_ids'    => $input['form_ids'] ?? array(),
			'destination' => array(
				'type' => $type,
				'id'   => $id,
			),
		);
	}

	/**
	 * Get the transient key for the current user's rejected request.
	 *
	 * @return string Key, or an empty string without a valid token in the address.
	 */
	private static function rejected_state_key(): string {
		$token = isset( $_GET['state'] ) ? sanitize_key( wp_unslash( $_GET['state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Opaque admin-only display token.
		return preg_match( '/^[a-f0-9]{32}$/', $token ) ? self::INPUT_TRANSIENT_PREFIX . get_current_user_id() . '_' . $token : '';
	}

	/**
	 * Read the saved error message, leaving the record for the editor that restores its input.
	 *
	 * @return string Saved message, or a general one if there isn't one for this user.
	 */
	private static function rejected_message() {
		$key     = self::rejected_state_key();
		$state   = '' !== $key ? get_transient( $key ) : false;
		$message = is_array( $state ) ? ( $state['message'] ?? '' ) : '';
		return is_string( $message ) && '' !== $message ? $message : __( 'The change was not saved.', 'ran-emailoctopus-jetpack-forms' );
	}

	/**
	 * Get the values from a save that was refused, once, so they don't have to be typed again.
	 *
	 * @param string $profile_id Profile UUID, or an empty string for a new profile.
	 * @param string $section Step they belong to: `identity` or `behaviour`.
	 * @return array<int|string,mixed>|null Submitted values, not yet sanitized, or null if there are none.
	 */
	private static function rejected_input( string $profile_id, string $section ): ?array {
		$key = self::rejected_state_key();
		if ( '' === $key ) {
			return null;
		}
		$state = get_transient( $key );
		if ( ! is_array( $state ) || ( $state['profile_id'] ?? '' ) !== $profile_id || ( $state['section'] ?? '' ) !== $section ) {
			return null;
		}
		delete_transient( $key );
		return is_array( $state['input'] ?? null ) ? $state['input'] : null;
	}

	/**
	 * Keep a refused request for 10 minutes and go back to the page, without changing any settings.
	 *
	 * @param \WP_Error               $error Why it was refused.
	 * @param string                  $profile_id Profile UUID, or an empty string for a new profile.
	 * @param string                  $section Part of the page it came from.
	 * @param array<int|string,mixed> $input Submitted values, not yet sanitized.
	 * @param string                  $view View to return to.
	 * @return void
	 */
	private static function redirect_with_error( \WP_Error $error, string $profile_id, string $section, array $input, string $view ): void {
		$token = md5( wp_generate_uuid4() . wp_rand() );
		set_transient(
			self::INPUT_TRANSIENT_PREFIX . get_current_user_id() . '_' . $token,
			array(
				'profile_id' => $profile_id,
				'section'    => $section,
				'input'      => $input,
				'message'    => $error->get_error_message(),
			),
			10 * MINUTE_IN_SECONDS
		);
		self::redirect(
			array(
				'view'       => $view,
				'profile_id' => $profile_id,
				'notice'     => 'error',
				'state'      => $token,
			)
		);
	}

	/**
	 * Show the result of the last action. Text in the address is never shown.
	 *
	 * @return void
	 */
	private static function render_notice(): void {
		$notice   = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only admin notice.
		$messages = array(
			'created'         => __( 'Profile created. Dependent field choices have been refreshed from the saved forms.', 'ran-emailoctopus-jetpack-forms' ),
			'identity_saved'  => __( 'Identity and assignment saved. Dependent field choices have been refreshed.', 'ran-emailoctopus-jetpack-forms' ),
			'behaviour_saved' => __( 'Profile behavior saved.', 'ran-emailoctopus-jetpack-forms' ),
			'deleted'         => __( 'Profile deleted.', 'ran-emailoctopus-jetpack-forms' ),
			'health_complete' => __( 'Health check completed.', 'ran-emailoctopus-jetpack-forms' ),
		);
		if ( 'error' === $notice ) {
			self::render_error_box( self::rejected_message() );
		} elseif ( isset( $messages[ $notice ] ) ) {
			echo '<div class="notice notice-success is-dismissible inline"><p>' . esc_html( $messages[ $notice ] ) . '</p></div>';
		}
	}

	/**
	 * Get the submitted profile values. Settings sanitizes them before they're saved.
	 *
	 * @return array<int|string,mixed> Values, or an empty array if there are none.
	 */
	private static function posted_profile_input(): array {
		return isset( $_POST['profile'] ) && is_array( $_POST['profile'] ) ? wp_unslash( $_POST['profile'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Every caller verifies its action-specific nonce first.
	}

	/**
	 * Get the revision the submitted page was opened with.
	 *
	 * @return int Revision, or 0 if it isn't a positive whole number.
	 */
	private static function posted_revision(): int {
		$value = isset( $_POST['profile_revision'] ) ? wp_unslash( $_POST['profile_revision'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Every caller verifies its action-specific nonce first.
		return is_scalar( $value ) && preg_match( '/^[1-9]\d*$/', (string) $value ) ? (int) $value : 0;
	}

	/**
	 * Read the profile UUID from a request.
	 *
	 * @param array<int|string,mixed> $request `$_GET` or `$_POST`.
	 * @return string Lowercase UUID, or an empty string if it isn't valid.
	 */
	private static function request_profile_id( $request ): string {
		$value = is_array( $request ) && isset( $request['profile_id'] ) ? strtolower( sanitize_text_field( wp_unslash( $request['profile_id'] ) ) ) : '';
		return Settings::is_valid_profile_id( $value ) ? $value : '';
	}

	/**
	 * Stop with a 403 error unless the user can manage the site's options.
	 *
	 * @return void
	 */
	private static function require_capability(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'You are not allowed to manage integration profiles.', 'ran-emailoctopus-jetpack-forms' ),
				'',
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Go back to the settings page. This doesn't end the request, so callers must return next.
	 *
	 * @param array<string,string> $args Query arguments to add.
	 * @return void
	 */
	private static function redirect( array $args = array() ): void {
		wp_safe_redirect( self::page_url( $args ) );
	}

	/**
	 * Build an address on the settings page. It opens the Settings tab unless told otherwise.
	 *
	 * @param array<string,string> $args Query arguments to add.
	 * @return string Unescaped address.
	 */
	private static function page_url( array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::PAGE_SLUG,
					'tab'  => 'settings',
				),
				$args
			),
			admin_url( 'options-general.php' )
		);
	}

	/**
	 * Get the key that holds the current user's health result for a profile.
	 *
	 * @param string $profile_id Profile UUID.
	 * @return string Transient key.
	 */
	private static function health_transient_key( string $profile_id ): string {
		return self::HEALTH_TRANSIENT_PREFIX . get_current_user_id() . '_' . sanitize_key( $profile_id );
	}

	/**
	 * Turn a destination into the value the menu uses, such as `list:` and its ID.
	 *
	 * @param mixed $destination Destination with a `type` and `id`.
	 * @return string Menu value, or an empty string if none is chosen.
	 */
	private static function destination_value( mixed $destination ): string {
		$type = is_array( $destination ) ? (string) ( $destination['type'] ?? '' ) : '';
		$id   = is_array( $destination ) ? (string) ( $destination['id'] ?? '' ) : '';
		return in_array( $type, array( 'form', 'list' ), true ) && '' !== $id ? $type . ':' . $id : '';
	}

	/**
	 * Describe a profile's destination by name, or by ID if the name isn't known yet.
	 *
	 * @param array<string,mixed> $configuration Effective profile settings.
	 * @return string Translated description.
	 */
	private static function destination_label( array $configuration ) {
		$form_id = trim( (string) ( $configuration['emailoctopus_form_id'] ?? '' ) );
		$list_id = trim( (string) ( $configuration['emailoctopus_list_id'] ?? '' ) );
		$names   = EmailOctopusApi::get_known_names();
		if ( '' !== $list_id ) {
			/* translators: %s: EmailOctopus list name, or its ID when the name is not known. */
			return sprintf( __( 'List: %s', 'ran-emailoctopus-jetpack-forms' ), $names[ $list_id ] ?? $list_id );
		}
		if ( '' !== $form_id ) {
			/* translators: %s: EmailOctopus form name, or its ID when the name is not known. */
			return sprintf( __( 'Form: %s', 'ran-emailoctopus-jetpack-forms' ), $names[ $form_id ] ?? $form_id );
		}
		return __( 'Not configured', 'ran-emailoctopus-jetpack-forms' );
	}

	/**
	 * Name every assigned form, marking any that the profile editor would call unavailable.
	 *
	 * @param array<int,int> $form_ids Saved form IDs.
	 * @return string Names separated by commas, or a translated "None".
	 */
	private static function saved_forms_label( array $form_ids ) {
		$labels = array();
		foreach ( Settings::normalize_form_ids( $form_ids ) as $form_id ) {
			$form     = get_post( $form_id );
			$labels[] = $form instanceof \WP_Post && 'jetpack_form' === $form->post_type && 'publish' === $form->post_status
				? self::saved_form_label( $form )
				/* translators: %d: ID of a saved form that is deleted, in the Trash or not published. */
				: sprintf( __( 'Unavailable form (#%d)', 'ran-emailoctopus-jetpack-forms' ), $form_id );
		}
		return empty( $labels ) ? __( 'None', 'ran-emailoctopus-jetpack-forms' ) : implode( ', ', $labels );
	}

	/**
	 * Get a saved form's name and ID.
	 *
	 * @param \WP_Post $form Saved Jetpack form.
	 * @return string Name, followed by the ID.
	 */
	private static function saved_form_label( \WP_Post $form ): string {
		$name = '' !== trim( $form->post_title ) ? $form->post_title : __( 'Untitled saved form', 'ran-emailoctopus-jetpack-forms' );
		return sprintf( '%s (#%d)', $name, $form->ID );
	}

	/**
	 * Get a form field's label, followed by its type.
	 *
	 * @param array<string,string> $field Field found on a form.
	 * @return string Label for a menu.
	 */
	private static function field_label( array $field ): string {
		$label = (string) ( $field['label'] ?? $field['key'] ?? '' );
		$type  = (string) ( $field['type'] ?? '' );
		return '' !== $type ? sprintf( '%s (%s)', $label, $type ) : $label;
	}

	/**
	 * Show an error message on the page.
	 *
	 * @param string $message Message, escaped here.
	 * @return void
	 */
	private static function render_error_box( $message ): void {
		echo '<div class="notice notice-error inline"><p>' . esc_html( $message ) . '</p></div>';
	}
}

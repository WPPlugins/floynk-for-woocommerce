<?php
/**
 * Onboarding wizard page for new Floynk plugin installers.
 *
 * Guides new users through the minimum setup
 * required to get their first Bol.com offer repriced:
 *
 *   1. Connect Floynk (paste API key created on floynk.com)
 *   2. Connect Bol.com (verify credentials + configure account)
 *   3. Import Bol.com offers
 *   4. Pick a repricer strategy (preset applied to backend settings)
 *   5. Start hunting
 *
 * State is stored in the dedicated ``floynk_onboarding_state`` option
 * (NOT inside ``floynk_settings`` — the settings API sanitize callback
 * strips any field not in the registry) so the wizard is resumable on
 * return visits. A one-time transient (``floynk_show_welcome``) is set
 * during activation to trigger a redirect to this page the first time
 * the user loads wp-admin after activating.
 *
 * @package Floynk\Core\Admin
 * @since   1.3.0
 */
namespace Floynk\Core\Admin;

use Floynk\Core\Api\ApiClient;
use Floynk\Core\Capabilities;
use Floynk\Services\AccountDeletionI18n;
use Floynk\Services\AccountDeletionService;
use Floynk\Services\ConnectionTestService;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Exit if accessed directly.
/**
 * OnboardingPage Class
 *
 * Registers the hidden ``floynk-welcome`` submenu, handles the first-run
 * redirect, renders the wizard views, and processes the wizard-specific
 * AJAX calls that update onboarding progress.
 *
 * The wizard focuses on the WordPress-side setup. Users who already completed
 * setup in the Floynk app can skip it.
 *
 * @since 1.3.0
 */
class OnboardingPage {

	/**
	 * Hidden submenu slug for the wizard page.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'floynk-welcome';

	/**
	 * Option name for the wizard's persistent state.
	 *
	 * Kept in its own option (not inside ``floynk_settings``) because the
	 * main settings array is registered with a strict sanitize_callback
	 * that strips any field not in the settings registry. If we wrote
	 * ``onboarding_step`` into ``floynk_settings`` the Settings API would
	 * silently discard it on every ``update_option`` call.
	 *
	 * Shape:
	 *   [
	 *     'step'     => 'api_key'|'bolcom'|'import'|'strategy'|'done',
	 *     'strategy' => 'cautious'|'balanced'|'aggressive'|null,
	 *     'skipped'  => bool,
	 *   ]
	 *
	 * @var string
	 */
	const STATE_OPTION = 'floynk_onboarding_state';

	/**
	 * Transient name used as the one-time activation redirect flag.
	 *
	 * @var string
	 */
	const WELCOME_TRANSIENT = 'floynk_show_welcome';

	/**
	 * Nonce action for wizard AJAX requests.
	 *
	 * @var string
	 */
	const NONCE_ACTION = 'floynk_onboarding_nonce';

	/**
	 * Notice id for the persistent "setup incomplete" admin notice.
	 *
	 * @var string
	 */
	const INCOMPLETE_NOTICE_ID = 'floynk-onboarding-incomplete';

	/**
	 * Ordered list of wizard steps.
	 *
	 * @var string[]
	 */
	const STEPS = [ 'api_key', 'bolcom', 'import', 'strategy', 'done' ];

	/**
	 * Repricer strategy presets pushed to the backend via
	 * ``update_plugin_settings`` when the user picks one in step 3.
	 *
	 * Values are intentionally conservative on the Cautious end and
	 * aggressive on the high end. The middle preset is the default we
	 * expect most new users to pick.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	const STRATEGY_PRESETS = [
		'cautious'   => [
			'repricer_aggressive_factor'  => 20,
			'default_hunt_up_factor'      => 5,
			'default_hunt_up_interval'    => 120,
			'bol_repricer_basic_rounding' => '0.01',
		],
		'balanced'   => [
			'repricer_aggressive_factor'  => 50,
			'default_hunt_up_factor'      => 15,
			'default_hunt_up_interval'    => 60,
			'bol_repricer_basic_rounding' => '0.01',
		],
		'aggressive' => [
			'repricer_aggressive_factor'  => 80,
			'default_hunt_up_factor'      => 35,
			'default_hunt_up_interval'    => 30,
			'bol_repricer_basic_rounding' => '0.01',
		],
	];

	/**
	 * Singleton instance.
	 *
	 * @var OnboardingPage|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @since 1.3.0
	 * @return OnboardingPage
	 */
	public static function instance(): OnboardingPage {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor registers all hooks.
	 *
	 * @since 1.3.0
	 */
	private function __construct() {
		add_action( 'admin_menu', [ $this, 'register_page' ], 30 );
		add_action( 'admin_init', [ $this, 'maybe_redirect_after_activation' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'admin_notices', [ $this, 'maybe_queue_incomplete_notice' ], 5 );

		// Wizard-specific AJAX handlers.
		add_action( 'wp_ajax_floynk_onboarding_create_account', [ $this, 'ajax_create_account' ] );
		add_action( 'wp_ajax_floynk_onboarding_set_api_key', [ $this, 'ajax_set_api_key' ] );
		add_action( 'wp_ajax_floynk_onboarding_apply_strategy', [ $this, 'ajax_apply_strategy' ] );
		add_action( 'wp_ajax_floynk_onboarding_advance', [ $this, 'ajax_advance' ] );
		add_action( 'wp_ajax_floynk_onboarding_skip', [ $this, 'ajax_skip' ] );
		add_action( 'wp_ajax_floynk_trigger_import', [ $this, 'ajax_trigger_import' ] );
		add_action( 'wp_ajax_floynk_import_status', [ $this, 'ajax_import_status' ] );
	}

	/**
	 * Queue the "Floynk setup incomplete" warning notice when the user
	 * lands on any wp-admin page without having finished or skipped the
	 * wizard.
	 *
	 * We skip the notice when the user is already on the wizard page
	 * itself, or when they lack the capability to do anything about it.
	 *
	 * @since 1.3.0
	 */
	public function maybe_queue_incomplete_notice(): void {
		if ( self::is_complete() ) {
			return;
		}
		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			return;
		}

		// Don't nag on the wizard page itself — we're already asking the
		// user to do exactly this.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check.
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		if ( self::PAGE_SLUG === $page ) {
			return;
		}

		$step = self::get_current_step();
		$step_labels = [
			'api_key'  => __( 'Step 1 of 4: connect Floynk', 'floynk-for-woocommerce' ),
			'bolcom'   => __( 'Step 2 of 4: connect Bol.com', 'floynk-for-woocommerce' ),
			'import'   => __( 'Step 3 of 4: import Bol.com offers into Floynk', 'floynk-for-woocommerce' ),
			'strategy' => __( 'Step 4 of 4: pick a repricing strategy', 'floynk-for-woocommerce' ),
		];
		$label = $step_labels[ $step ] ?? __( 'Finish setup', 'floynk-for-woocommerce' );

		$message = sprintf(
			wp_kses(
				/* translators: 1: Current step label, 2: Resume link */
				__( '<strong>Floynk setup is not finished yet.</strong> %1$s &nbsp;&middot;&nbsp; %2$s', 'floynk-for-woocommerce' ),
				[ 'strong' => [] ]
			),
			esc_html( $label ),
			sprintf(
				'<a href="%s" class="button button-primary button-small">%s</a>',
				esc_url( self::get_url() ),
				esc_html__( 'Resume setup', 'floynk-for-woocommerce' )
			)
		);

		AdminNotices::instance()->add_warning( $message, true, self::INCOMPLETE_NOTICE_ID );
	}

	/**
	 * Prevent cloning.
	 *
	 * @since 1.3.0
	 */
	private function __clone() {}

	/**
	 * Prevent unserializing.
	 *
	 * @since 1.3.0
	 * @throws \Exception When trying to unserialize.
	 */
	public function __wakeup() {
		throw new \Exception( 'Cannot unserialize singleton' );
	}

	/**
	 * Register the hidden submenu page.
	 *
	 * Passing ``null`` as the parent slug makes the page accessible via
	 * ``admin.php?page=floynk-welcome`` without adding a visible menu entry.
	 *
	 * @since 1.3.0
	 */
	public function register_page(): void {
		add_submenu_page(
			'', // Hidden page — no parent menu.
			__( 'Welcome to Floynk', 'floynk-for-woocommerce' ),
			__( 'Welcome to Floynk', 'floynk-for-woocommerce' ),
			Capabilities::MANAGE_SETTINGS,
			self::PAGE_SLUG,
			[ $this, 'render' ]
		);
	}

	/**
	 * Redirect to the wizard once after plugin activation.
	 *
	 * Runs on ``admin_init``, checks the one-time transient set by
	 * ``Activator::activate()``, deletes it so the redirect only fires once,
	 * and sends the user to the wizard page. Skipped during AJAX, cron,
	 * REST requests, and bulk-activation so we never interrupt multi-plugin
	 * flows.
	 *
	 * @since 1.3.0
	 */
	public function maybe_redirect_after_activation(): void {
		if ( ! get_transient( self::WELCOME_TRANSIENT ) ) {
			return;
		}

		// Only act on a regular admin page load by the activating user.
		if ( wp_doing_ajax() || wp_doing_cron() || defined( 'REST_REQUEST' ) ) {
			return;
		}

		// Bail if user triggered a bulk plugin activation — they are on the
		// plugins screen managing multiple plugins at once.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check.
		if ( isset( $_GET['activate-multi'] ) ) {
			delete_transient( self::WELCOME_TRANSIENT );
			return;
		}

		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			return;
		}

		delete_transient( self::WELCOME_TRANSIENT );

		wp_safe_redirect( self::get_url() );
		exit;
	}

	/**
	 * Enqueue the wizard JS and CSS only on the wizard page.
	 *
	 * @since 1.3.0
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( string $hook ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check.
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		if ( self::PAGE_SLUG !== $page ) {
			return;
		}

		$plugin_url = defined( 'FLOYNK_PLUGIN_URL' ) ? FLOYNK_PLUGIN_URL : '';
		$version    = defined( 'FLOYNK_VERSION' ) ? FLOYNK_VERSION : '1.0.0';

		wp_enqueue_style(
			'floynk-admin-onboarding',
			$plugin_url . 'assets/css/admin-onboarding.css',
			[],
			$this->asset_version( 'css/admin-onboarding.css', $version )
		);

		wp_enqueue_script(
			'floynk-admin-account-deletion',
			$plugin_url . 'assets/js/admin-account-deletion.js',
			[ 'jquery' ],
			$this->asset_version( 'js/admin-account-deletion.js', $version ),
			true
		);

		wp_enqueue_script(
			'floynk-admin-onboarding',
			$plugin_url . 'assets/js/admin-onboarding.js',
			[ 'jquery', 'floynk-admin-account-deletion' ],
			$this->asset_version( 'js/admin-onboarding.js', $version ),
			true
		);

		wp_localize_script(
			'floynk-admin-account-deletion',
			'floynkAccountDeletion',
			AccountDeletionI18n::get_script_localization()
		);

		wp_localize_script(
			'floynk-admin-onboarding',
			'floynkOnboarding',
			[
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( self::NONCE_ACTION ),
				'bolcomNonce'  => wp_create_nonce( BolComPage::NONCE_ACTION ),
				'dashboardUrl' => AdminMenu::get_dashboard_url(),
				'settingsUrl'  => AdminMenu::get_settings_url(),
				'currentStep'  => self::get_current_step(),
				'i18n'         => [
					'creating'         => __( 'Creating account...', 'floynk-for-woocommerce' ),
					'saved'            => __( 'Connected!', 'floynk-for-woocommerce' ),
					'verifying'        => __( 'Verifying credentials...', 'floynk-for-woocommerce' ),
					'saving'           => __( 'Saving...', 'floynk-for-woocommerce' ),
					'applying'         => __( 'Applying strategy...', 'floynk-for-woocommerce' ),
					'networkError'     => __( 'Network error. Please try again.', 'floynk-for-woocommerce' ),
					'missingCreds'     => __( 'Please enter both Client ID and Client Secret.', 'floynk-for-woocommerce' ),
					'missingName'      => __( 'Please enter an account name.', 'floynk-for-woocommerce' ),
					'copied'           => __( 'Copied to clipboard!', 'floynk-for-woocommerce' ),
					'copyFailed'       => __( 'Could not copy — please select and copy manually.', 'floynk-for-woocommerce' ),
					'importing'        => __( 'Importing...', 'floynk-for-woocommerce' ),
					'startImport'      => __( 'Start Import', 'floynk-for-woocommerce' ),
					'importStarting'   => __( 'Starting import...', 'floynk-for-woocommerce' ),
					'importProgress'   => __( 'Imported {processed} of {total} offers...', 'floynk-for-woocommerce' ),
					'importComplete'   => __( 'Successfully imported {total} offers.', 'floynk-for-woocommerce' ),
					'importFailed'     => __( 'Import failed. Please try again.', 'floynk-for-woocommerce' ),
					'retryImport'      => __( 'Retry Import', 'floynk-for-woocommerce' ),
				],
			]
		);
	}

	/**
	 * Render the wizard page.
	 *
	 * @since 1.3.0
	 */
	public function render(): void {
		if ( ! Capabilities::can_manage_settings() ) {
			wp_die(
				esc_html__( 'You do not have permission to access this page.', 'floynk-for-woocommerce' ),
				esc_html__( 'Permission Denied', 'floynk-for-woocommerce' ),
				[ 'response' => 403, 'back_link' => true ]
			);
		}

		$step = self::get_current_step();
		// Allow explicit navigation via query string (e.g. from the
		// "Resume setup" admin notice link).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only.
		if ( isset( $_GET['step'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only.
			$requested = sanitize_key( wp_unslash( $_GET['step'] ) );
			if ( in_array( $requested, self::STEPS, true ) ) {
				$step = $requested;
			}
		}

		?>
		<div class="wrap floynk-onboarding">
			<div class="floynk-onboarding__header">
				<h1 class="floynk-onboarding__title">
					<?php esc_html_e( 'Welcome to Floynk', 'floynk-for-woocommerce' ); ?>
				</h1>
				<p class="floynk-onboarding__subtitle">
					<?php esc_html_e( 'Get your first Bol.com offer repriced in about 3 minutes.', 'floynk-for-woocommerce' ); ?>
				</p>
			</div>

			<?php $this->render_stepper( $step ); ?>

			<div class="floynk-onboarding__body">
				<div class="floynk-onboarding__step <?php echo 'api_key' === $step ? 'is-active' : ''; ?>" data-step="api_key">
					<?php $this->render_step_api_key(); ?>
				</div>
				<div class="floynk-onboarding__step <?php echo 'bolcom' === $step ? 'is-active' : ''; ?>" data-step="bolcom">
					<?php $this->render_step_bolcom(); ?>
				</div>
				<div class="floynk-onboarding__step <?php echo 'import' === $step ? 'is-active' : ''; ?>" data-step="import">
					<?php $this->render_step_import(); ?>
				</div>
				<div class="floynk-onboarding__step <?php echo 'strategy' === $step ? 'is-active' : ''; ?>" data-step="strategy">
					<?php $this->render_step_strategy(); ?>
				</div>
				<div class="floynk-onboarding__step <?php echo 'done' === $step ? 'is-active' : ''; ?>" data-step="done">
					<?php $this->render_step_done(); ?>
				</div>
			</div>

			<p class="floynk-onboarding__skip">
				<a href="#" class="floynk-onboarding__skip-link" data-onboarding-skip>
					<?php esc_html_e( 'I\'ll finish setup later', 'floynk-for-woocommerce' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Render the 5-step progress indicator at the top of the wizard.
	 *
	 * @since 1.3.0
	 * @param string $current_step The active step slug.
	 */
	private function render_stepper( string $current_step ): void {
		$labels = [
			'api_key'  => __( 'Connect Floynk', 'floynk-for-woocommerce' ),
			'bolcom'   => __( 'Connect Bol.com', 'floynk-for-woocommerce' ),
			'import'   => __( 'Import offers', 'floynk-for-woocommerce' ),
			'strategy' => __( 'Pick strategy', 'floynk-for-woocommerce' ),
			'done'     => __( 'Start hunting', 'floynk-for-woocommerce' ),
		];

		$current_index = array_search( $current_step, self::STEPS, true );
		if ( false === $current_index ) {
			$current_index = 0;
		}

		?>
		<ol class="floynk-onboarding__stepper">
			<?php
			$number = 1;
			foreach ( $labels as $slug => $label ) :
				$index = array_search( $slug, self::STEPS, true );
				$is_current = $slug === $current_step;
				$is_done    = false !== $index && false !== $current_index && $index < $current_index;
				$class      = 'floynk-onboarding__stepper-item';
				if ( $is_current ) {
					$class .= ' is-current';
				}
				if ( $is_done ) {
					$class .= ' is-done';
				}
				?>
				<li class="<?php echo esc_attr( $class ); ?>" data-step="<?php echo esc_attr( $slug ); ?>">
					<span class="floynk-onboarding__stepper-number">
						<?php if ( $is_done ) : ?>
							<span class="dashicons dashicons-yes"></span>
						<?php else : ?>
							<?php echo esc_html( (string) $number ); ?>
						<?php endif; ?>
					</span>
					<span class="floynk-onboarding__stepper-label"><?php echo esc_html( $label ); ?></span>
				</li>
				<?php
				$number++;
			endforeach;
			?>
		</ol>
		<?php
	}

	/**
	 * Render step 1: Connect Floynk (create or paste API key).
	 *
	 * @since 1.3.0
	 */
	private function render_step_api_key(): void {
		$settings = get_option( 'floynk_settings', [] );
		$has_key  = ! empty( $settings['floynk_api_key'] );
		?>
		<h2><?php esc_html_e( 'Step 1: Connect to Floynk', 'floynk-for-woocommerce' ); ?></h2>
		<p class="floynk-onboarding__lede">
			<?php esc_html_e( 'Floynk is the brain that talks to Bol.com and keeps your offers priced competitively. You need an API key to continue.', 'floynk-for-woocommerce' ); ?>
		</p>

		<?php if ( $has_key ) : ?>
			<div class="notice notice-success inline">
				<p>
					<?php esc_html_e( 'You\'re already connected to Floynk. Continue to the next step.', 'floynk-for-woocommerce' ); ?>
				</p>
			</div>
			<p>
				<button type="button" class="button button-primary" data-onboarding-next="bolcom">
					<?php esc_html_e( 'Continue to Bol.com setup', 'floynk-for-woocommerce' ); ?>
				</button>
			</p>
		<?php else : ?>
			<div class="floynk-onboarding__choices">
				<div class="floynk-onboarding__choice">
					<h3><?php esc_html_e( 'Create a free account', 'floynk-for-woocommerce' ); ?></h3>
					<p><?php esc_html_e( 'One click — we create a free Floynk account for this site and connect it automatically. No signup form, no leaving WordPress.', 'floynk-for-woocommerce' ); ?></p>
					<button type="button" class="button button-primary button-hero" id="floynk-onboarding-create-account">
						<?php esc_html_e( 'Get free API key', 'floynk-for-woocommerce' ); ?>
					</button>
					<p class="floynk-onboarding__result" id="floynk-onboarding-create-result"></p>
				</div>

				<?php OnboardingRecoveryPanel::render(); ?>

				<div class="floynk-onboarding__choice">
					<h3><?php esc_html_e( 'I already have an API key', 'floynk-for-woocommerce' ); ?></h3>
					<p><?php esc_html_e( 'Paste an existing Floynk API key to connect this site to an account you already created.', 'floynk-for-woocommerce' ); ?></p>
					<input type="password" id="floynk-onboarding-existing-key" class="regular-text" autocomplete="off" placeholder="<?php esc_attr_e( 'Paste your API key', 'floynk-for-woocommerce' ); ?>" />
					<br />
					<button type="button" class="button" id="floynk-onboarding-save-key" style="margin-top: 8px;">
						<?php esc_html_e( 'Connect with this key', 'floynk-for-woocommerce' ); ?>
					</button>
					<p class="floynk-onboarding__result" id="floynk-onboarding-save-key-result"></p>
				</div>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render step 2: Connect Bol.com seller account.
	 *
	 * @since 1.3.0
	 */
	private function render_step_bolcom(): void {
		// Detect whether the user already connected a Bol.com account in
		// any earlier flow (the wizard, the BolComPage tab, or a previous
		// install). One API call here is fine — wizard renders are rare.
		$existing_accounts = $this->fetch_existing_bolcom_accounts();
		?>
		<h2><?php esc_html_e( 'Step 2: Connect your Bol.com account', 'floynk-for-woocommerce' ); ?></h2>

		<?php if ( ! empty( $existing_accounts ) ) : ?>
			<p class="floynk-onboarding__lede">
				<?php esc_html_e( 'Good news — you\'ve already linked a Bol.com account to Floynk. You can continue to the next step.', 'floynk-for-woocommerce' ); ?>
			</p>
			<div class="notice notice-success inline">
				<p>
					<?php
					$names = array_map(
						function ( $account ) {
							return isset( $account['name'] ) ? (string) $account['name'] : '';
						},
						$existing_accounts
					);
					$names = array_filter( $names );
					echo esc_html(
						sprintf(
							/* translators: %s: comma-separated list of account names */
							_n(
								'Connected account: %s',
								'Connected accounts: %s',
								count( $existing_accounts ),
								'floynk-for-woocommerce'
							),
							implode( ', ', $names ) ?: '—'
						)
					);
					?>
				</p>
			</div>
			<p>
				<button type="button" class="button button-primary" data-onboarding-next="import">
					<?php esc_html_e( 'Continue to offer import', 'floynk-for-woocommerce' ); ?>
				</button>
			</p>
			<?php
			return;
		endif;
		?>

		<p class="floynk-onboarding__lede">
			<?php esc_html_e( 'Floynk needs read and write access to your Bol.com seller account so it can see your offers and update prices. You create the credentials yourself in the Bol.com seller dashboard — it takes about a minute.', 'floynk-for-woocommerce' ); ?>
		</p>

		<div class="notice notice-info inline">
			<p>
				<?php
				printf(
					wp_kses(
						/* translators: %s: Bol.com partner URL */
						__( 'Open <a href="%s" target="_blank" rel="noopener noreferrer">Bol.com Partner &rarr; Settings &rarr; API Settings</a> in a new tab, click <em>New API key</em>, and copy the Client ID and Client Secret into the fields below.', 'floynk-for-woocommerce' ),
						[
							'a'  => [ 'href' => [], 'target' => [], 'rel' => [] ],
							'em' => [],
						]
					),
					esc_url( 'https://partner.bol.com/sdd/settings/api' )
				);
				?>
			</p>
		</div>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row">
					<label for="floynk-onb-bol-client-id"><?php esc_html_e( 'Client ID', 'floynk-for-woocommerce' ); ?></label>
				</th>
				<td>
					<input type="text" id="floynk-onb-bol-client-id" class="regular-text"
						placeholder="<?php esc_attr_e( 'Paste Client ID from Bol.com', 'floynk-for-woocommerce' ); ?>" />
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="floynk-onb-bol-client-secret"><?php esc_html_e( 'Client Secret', 'floynk-for-woocommerce' ); ?></label>
				</th>
				<td>
					<input type="password" id="floynk-onb-bol-client-secret" class="regular-text"
						autocomplete="off"
						placeholder="<?php esc_attr_e( 'Paste Client Secret from Bol.com', 'floynk-for-woocommerce' ); ?>" />
				</td>
			</tr>
		</table>

		<p>
			<button type="button" class="button button-primary" id="floynk-onb-verify-bolcom">
				<?php esc_html_e( 'Verify credentials', 'floynk-for-woocommerce' ); ?>
			</button>
			<span id="floynk-onb-verify-result" class="floynk-onboarding__result"></span>
		</p>

		<div id="floynk-onb-bolcom-configure" style="display: none;">
			<h3><?php esc_html_e( 'Configure your Bol.com account', 'floynk-for-woocommerce' ); ?></h3>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="floynk-onb-bol-name"><?php esc_html_e( 'Account name', 'floynk-for-woocommerce' ); ?></label>
					</th>
					<td>
						<input type="text" id="floynk-onb-bol-name" class="regular-text" />
						<p class="description"><?php esc_html_e( 'Used to identify this account inside Floynk. You can change it later.', 'floynk-for-woocommerce' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="floynk-onb-bol-country"><?php esc_html_e( 'Offering country', 'floynk-for-woocommerce' ); ?></label>
					</th>
					<td>
						<select id="floynk-onb-bol-country">
							<option value="NL"><?php esc_html_e( 'Netherlands (NL)', 'floynk-for-woocommerce' ); ?></option>
							<option value="BE"><?php esc_html_e( 'Belgium (BE)', 'floynk-for-woocommerce' ); ?></option>
							<option value="ALL"><?php esc_html_e( 'Both (NL & BE)', 'floynk-for-woocommerce' ); ?></option>
						</select>
					</td>
				</tr>
				<tr id="floynk-onb-bol-focus-row" style="display: none;">
					<th scope="row">
						<label for="floynk-onb-bol-focus"><?php esc_html_e( 'Repricer focus country', 'floynk-for-woocommerce' ); ?></label>
					</th>
					<td>
						<select id="floynk-onb-bol-focus">
							<option value="NL"><?php esc_html_e( 'Netherlands', 'floynk-for-woocommerce' ); ?></option>
							<option value="BE"><?php esc_html_e( 'Belgium', 'floynk-for-woocommerce' ); ?></option>
						</select>
					</td>
				</tr>
			</table>
			<p>
				<button type="button" class="button button-primary" id="floynk-onb-save-bolcom">
					<?php esc_html_e( 'Save and continue', 'floynk-for-woocommerce' ); ?>
				</button>
				<span id="floynk-onb-save-result" class="floynk-onboarding__result"></span>
			</p>
		</div>
		<?php
	}

	/**
	 * Render step 3: Import Bol.com offers.
	 *
	 * @since 1.4.0
	 */
	private function render_step_import(): void {
		?>
		<h2><?php esc_html_e( 'Import your Bol.com offers into Floynk', 'floynk-for-woocommerce' ); ?></h2>
		<p><?php esc_html_e(
			'Floynk needs a copy of your current Bol.com offers to prepare the repricer. This imports offer data into Floynk — nothing is changed in your WooCommerce store or on Bol.com.',
			'floynk-for-woocommerce'
		); ?></p>
		<p><?php esc_html_e(
			'After the import you choose which products to reprice. No repricing happens until you explicitly activate it per product.',
			'floynk-for-woocommerce'
		); ?></p>

		<div class="floynk-import-section">
			<button type="button" class="button button-primary" id="floynk-start-import">
				<?php esc_html_e( 'Start Import', 'floynk-for-woocommerce' ); ?>
			</button>

			<div class="floynk-import-progress" style="display: none;">
				<div class="floynk-progress-bar">
					<div class="floynk-progress-bar__fill" style="width: 0%;"></div>
				</div>
				<p class="floynk-import-status-text"></p>
			</div>

			<div class="floynk-import-done" style="display: none;">
				<span class="dashicons dashicons-yes-alt" style="color: #46b450; font-size: 20px; vertical-align: middle;"></span>
				<span class="floynk-import-result-text"></span>
			</div>
		</div>

		<div class="floynk-onboarding__actions" style="margin-top: 24px;">
			<button type="button" class="button button-primary floynk-onboarding__next" disabled>
				<?php esc_html_e( 'Continue', 'floynk-for-woocommerce' ); ?>
			</button>
		</div>
		<?php
	}

	/**
	 * Render step 4: Pick a repricer strategy preset.
	 *
	 * @since 1.3.0
	 */
	private function render_step_strategy(): void {
		$state           = self::get_state();
		$picked_strategy = isset( $state['strategy'] ) ? (string) $state['strategy'] : '';
		?>
		<h2><?php esc_html_e( 'Step 4: Pick a repricing strategy', 'floynk-for-woocommerce' ); ?></h2>

		<?php if ( $picked_strategy && isset( self::STRATEGY_PRESETS[ $picked_strategy ] ) ) : ?>
			<p class="floynk-onboarding__lede">
				<?php
				$labels = [
					'cautious'   => __( 'Cautious', 'floynk-for-woocommerce' ),
					'balanced'   => __( 'Balanced', 'floynk-for-woocommerce' ),
					'aggressive' => __( 'Aggressive', 'floynk-for-woocommerce' ),
				];
				printf(
					/* translators: %s: Strategy preset name */
					esc_html__( 'You already picked the %s strategy. You can continue, or pick a different preset below.', 'floynk-for-woocommerce' ),
					'<strong>' . esc_html( $labels[ $picked_strategy ] ?? $picked_strategy ) . '</strong>'
				);
				?>
			</p>
			<p>
				<button type="button" class="button button-primary" data-onboarding-next="done">
					<?php esc_html_e( 'Continue to the final step', 'floynk-for-woocommerce' ); ?>
				</button>
			</p>
			<hr style="margin: 24px 0;" />
		<?php endif; ?>

		<p class="floynk-onboarding__lede">
			<?php esc_html_e( 'Pick a starting strategy for your repricer. You can fine-tune everything later in Settings &rarr; Repricer.', 'floynk-for-woocommerce' ); ?>
		</p>

		<div class="floynk-onboarding__strategies">
			<button type="button" class="floynk-onboarding__strategy" data-strategy="cautious">
				<span class="floynk-onboarding__strategy-title"><?php esc_html_e( 'Cautious', 'floynk-for-woocommerce' ); ?></span>
				<span class="floynk-onboarding__strategy-desc">
					<?php esc_html_e( 'Small price moves, long delays between hunts. Safest — you keep margin, you win fewer buy boxes.', 'floynk-for-woocommerce' ); ?>
				</span>
			</button>

			<button type="button" class="floynk-onboarding__strategy is-recommended" data-strategy="balanced">
				<span class="floynk-onboarding__strategy-badge"><?php esc_html_e( 'Recommended', 'floynk-for-woocommerce' ); ?></span>
				<span class="floynk-onboarding__strategy-title"><?php esc_html_e( 'Balanced', 'floynk-for-woocommerce' ); ?></span>
				<span class="floynk-onboarding__strategy-desc">
					<?php esc_html_e( 'Medium price moves, regular hunts. A good starting point for most sellers.', 'floynk-for-woocommerce' ); ?>
				</span>
			</button>

			<button type="button" class="floynk-onboarding__strategy" data-strategy="aggressive">
				<span class="floynk-onboarding__strategy-title"><?php esc_html_e( 'Aggressive', 'floynk-for-woocommerce' ); ?></span>
				<span class="floynk-onboarding__strategy-desc">
					<?php esc_html_e( 'Larger price moves, frequent hunts. Wins more buy boxes but puts more pressure on margin.', 'floynk-for-woocommerce' ); ?>
				</span>
			</button>
		</div>

		<p id="floynk-onb-strategy-result" class="floynk-onboarding__result"></p>
		<?php
	}

	/**
	 * Render step 5: Success screen with next actions.
	 *
	 * @since 1.3.0
	 */
	private function render_step_done(): void {
		?>
		<h2>
			<span class="dashicons dashicons-yes-alt" style="color:#00a32a;"></span>
			<?php esc_html_e( 'You\'re all set up', 'floynk-for-woocommerce' ); ?>
		</h2>
		<p class="floynk-onboarding__lede">
			<?php esc_html_e( 'Floynk is connected, Bol.com is linked, and your repricer strategy is active. From here on out, Floynk will automatically reprice your offers on a schedule.', 'floynk-for-woocommerce' ); ?>
		</p>

		<div class="floynk-onboarding__next-cards">
			<div class="floynk-onboarding__next-card">
				<h3><?php esc_html_e( 'See it running', 'floynk-for-woocommerce' ); ?></h3>
				<p><?php esc_html_e( 'Open the Floynk dashboard to see connection status and your Bol.com accounts.', 'floynk-for-woocommerce' ); ?></p>
				<a class="button button-primary" href="<?php echo esc_url( AdminMenu::get_dashboard_url() ); ?>">
					<?php esc_html_e( 'Open dashboard', 'floynk-for-woocommerce' ); ?>
				</a>
			</div>
			<div class="floynk-onboarding__next-card">
				<h3><?php esc_html_e( 'Sync products', 'floynk-for-woocommerce' ); ?></h3>
				<p><?php esc_html_e( 'Want Floynk to also track your WooCommerce products? Kick off a sync from the products page.', 'floynk-for-woocommerce' ); ?></p>
				<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=product' ) ); ?>">
					<?php esc_html_e( 'Go to products', 'floynk-for-woocommerce' ); ?>
				</a>
			</div>
			<div class="floynk-onboarding__next-card">
				<h3><?php esc_html_e( 'Fine-tune', 'floynk-for-woocommerce' ); ?></h3>
				<p><?php esc_html_e( 'Change stock handling, notifications, or repricer defaults in Settings.', 'floynk-for-woocommerce' ); ?></p>
				<a class="button" href="<?php echo esc_url( AdminMenu::get_settings_url() ); ?>">
					<?php esc_html_e( 'Open settings', 'floynk-for-woocommerce' ); ?>
				</a>
			</div>
		</div>
		<?php
	}

	/**
	 * AJAX: create a free Floynk account for this site.
	 *
	 * Calls the backend registration endpoint, stores the returned API key,
	 * runs a connection test to persist floynk_connection_status, and
	 * advances the wizard to step 2.
	 *
	 * @since 1.3.0
	 */
	public function ajax_create_account(): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( [ 'message' => __( 'Security verification failed. Please refresh the page and try again.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to perform this action.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		$settings = get_option( 'floynk_settings', [] );
		if ( ! empty( $settings['floynk_api_key'] ) ) {
			wp_send_json_error( [
				'message' => __( 'Already connected. Disconnect first before creating a new account.', 'floynk-for-woocommerce' ),
			] );
		}

		$api_client = new ApiClient();
		$result     = $api_client->register_site();

		if ( empty( $result['success'] ) ) {
			$error = $result['error_message']
				?? __( 'Registration failed. Please try again.', 'floynk-for-woocommerce' );

			if ( isset( $result['status_code'] ) && 409 === (int) $result['status_code'] ) {
				$error_code = isset( $result['data']['code'] ) ? sanitize_key( $result['data']['code'] ) : 'site_already_registered';
				$error      = __( 'A Floynk account already exists for this site.', 'floynk-for-woocommerce' );

				wp_send_json_error(
					[
						'message'  => $error,
						'code'     => $error_code,
						'site_url' => home_url(),
					]
				);
			}

			wp_send_json_error( [ 'message' => $error ] );
		}

		$api_key = isset( $result['data']['api_key'] ) ? sanitize_text_field( $result['data']['api_key'] ) : '';
		if ( empty( $api_key ) ) {
			wp_send_json_error( [
				'message' => __( 'Registration succeeded but no API key was returned.', 'floynk-for-woocommerce' ),
			] );
		}

		if ( isset( $result['data']['plan_level'] ) ) {
			AccountDeletionService::persist_plan_level( (int) $result['data']['plan_level'] );
		}

		// Persist the key.
		$settings['floynk_api_key'] = $api_key;
		update_option( 'floynk_settings', $settings );

		// Run a full connection test so floynk_connection_status is set.
		$test_service = new ConnectionTestService( new ApiClient( [ 'api_key' => $api_key ] ) );
		$test_service->test_connection();

		// Advance the wizard.
		self::update_state( [ 'step' => 'bolcom' ] );

		$masked_key = substr( $api_key, 0, 8 ) . str_repeat( '*', max( 0, strlen( $api_key ) - 8 ) );

		wp_send_json_success( [
			'message' => sprintf(
				/* translators: %s: Masked API key */
				__( 'Account created! API key: %s', 'floynk-for-woocommerce' ),
				$masked_key
			),
			'step' => 'bolcom',
		] );
	}

	/**
	 * AJAX: save a manually-entered API key and run a comprehensive
	 * connection test.
	 *
	 * Uses ``ConnectionTestService`` (not ``ApiClient::test_connection``)
	 * because the service persists the result into ``floynk_connection_status``
	 * — which is what the Settings page, the Bol.com tab and the dashboard
	 * widget all read to decide whether the plugin is "connected". Without
	 * this persist step the wizard would happily save a key while every
	 * other admin surface still says "Disconnected".
	 *
	 * The service reads the API key from ``floynk_settings`` directly via
	 * its private ``check_credentials()`` helper, so we must save the key
	 * first and roll back if the test fails.
	 *
	 * @since 1.3.0
	 */
	public function ajax_set_api_key(): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( [ 'message' => __( 'Security verification failed. Please refresh the page and try again.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to perform this action.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by check_ajax_referer() above.
		$api_key = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';
		if ( empty( $api_key ) ) {
			wp_send_json_error( [ 'message' => __( 'Please enter an API key.', 'floynk-for-woocommerce' ) ] );
		}

		// Persist the key BEFORE testing — ConnectionTestService reads it
		// from the floynk_settings option, not from any injected client.
		$settings              = get_option( 'floynk_settings', [] );
		$previous_api_key      = isset( $settings['floynk_api_key'] ) ? (string) $settings['floynk_api_key'] : '';
		$settings['floynk_api_key'] = $api_key;
		update_option( 'floynk_settings', $settings );

		// Run the full test, which also persists floynk_connection_status
		// via store_connection_status().
		$test_service = new ConnectionTestService( new ApiClient( [ 'api_key' => $api_key ] ) );
		$test         = $test_service->test_connection();

		if ( empty( $test['connected'] ) ) {
			// Rollback the key so the next attempt starts clean and the
			// "Disconnected" state isn't backed by a junk credential.
			$settings['floynk_api_key'] = $previous_api_key;
			update_option( 'floynk_settings', $settings );

			$error = ! empty( $test['message'] )
				? $test['message']
				: __( 'This API key could not be verified. Double-check it and try again.', 'floynk-for-woocommerce' );
			wp_send_json_error( [ 'message' => $error ] );
		}

		// Connection good — advance the wizard. Onboarding state lives
		// in its own option (see STATE_OPTION docblock for why).
		self::update_state( [ 'step' => 'bolcom' ] );

		wp_send_json_success( [
			'message' => __( 'API key saved.', 'floynk-for-woocommerce' ),
			'step'    => 'bolcom',
		] );
	}

	/**
	 * AJAX: apply a strategy preset locally and push it to the backend.
	 *
	 * @since 1.3.0
	 */
	public function ajax_apply_strategy(): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( [ 'message' => __( 'Security verification failed. Please refresh the page and try again.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to perform this action.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by check_ajax_referer() above.
		$strategy = isset( $_POST['strategy'] ) ? sanitize_key( wp_unslash( $_POST['strategy'] ) ) : '';
		if ( ! isset( self::STRATEGY_PRESETS[ $strategy ] ) ) {
			wp_send_json_error( [ 'message' => __( 'Unknown strategy preset.', 'floynk-for-woocommerce' ) ] );
		}

		$preset = self::STRATEGY_PRESETS[ $strategy ];

		// Push to the backend first. If that fails, surface the error so
		// the user can retry — local state stays on the strategy step.
		$api_client = new ApiClient();
		$result     = $api_client->update_plugin_settings( $preset );
		if ( empty( $result['success'] ) ) {
			// Surface the failure in the WP error log so we can debug
			// silent backend rejections (e.g. validation
			// errors on individual preset fields).
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( sprintf(
					'Floynk onboarding: apply_strategy failed. strategy=%s code=%s status=%s message=%s',
					$strategy,
					$result['error_code'] ?? 'unknown',
					isset( $result['status_code'] ) ? (string) $result['status_code'] : 'n/a',
					$result['error_message'] ?? 'no message'
				) );
			}

			$error = $result['error_message'] ?? __( 'Could not save the strategy to Floynk. Please try again.', 'floynk-for-woocommerce' );
			wp_send_json_error( [
				'message'    => $error,
				'error_code' => $result['error_code'] ?? 'apply_strategy_failed',
			] );
		}

		// Remember the picked preset + advance the wizard.
		self::update_state( [
			'strategy' => $strategy,
			'step'     => 'done',
		] );

		wp_send_json_success( [
			'message' => __( 'Strategy applied.', 'floynk-for-woocommerce' ),
			'step'    => 'done',
		] );
	}

	/**
	 * AJAX: move the wizard to a different step.
	 *
	 * Used by the "Continue" buttons on steps that don't need server work
	 * (e.g. after the Bol.com account is already saved via its own AJAX).
	 *
	 * @since 1.3.0
	 */
	public function ajax_advance(): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( [ 'message' => __( 'Security verification failed. Please refresh the page and try again.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to perform this action.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by check_ajax_referer() above.
		$step = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
		if ( ! in_array( $step, self::STEPS, true ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid step.', 'floynk-for-woocommerce' ) ] );
		}

		self::update_state( [ 'step' => $step ] );

		// Drop the bolcom-account cache so the next wizard render reflects
		// any account that was just created in the previous step.
		delete_transient( 'floynk_onboarding_bolcom_count' );

		wp_send_json_success( [ 'step' => $step ] );
	}

	/**
	 * AJAX: mark the wizard as skipped.
	 *
	 * Skipping sets the step to 'done' so the wizard isn't shown again on
	 * next page load, and dismisses the "setup incomplete" banner.
	 *
	 * @since 1.3.0
	 */
	public function ajax_skip(): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( [ 'message' => __( 'Security verification failed. Please refresh the page and try again.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to perform this action.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		self::update_state( [ 'skipped' => true ] );

		AdminNotices::instance()->dismiss_notice( self::INCOMPLETE_NOTICE_ID );

		wp_send_json_success( [ 'redirect' => AdminMenu::get_dashboard_url() ] );
	}

	/**
	 * AJAX: trigger Bol.com offer import.
	 *
	 * @since 1.4.0
	 */
	public function ajax_trigger_import(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		$api    = floynk_get_api_client();
		$result = $api->trigger_offer_import();

		if ( $result['success'] ) {
			wp_send_json_success( $result['data'] );
		} else {
			wp_send_json_error( [
				'message' => $result['error_message'] ?? __( 'Failed to start import.', 'floynk-for-woocommerce' ),
			] );
		}
	}

	/**
	 * AJAX: poll offer import status.
	 *
	 * @since 1.4.0
	 */
	public function ajax_import_status(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$task_id = isset( $_GET['task_id'] ) ? sanitize_text_field( wp_unslash( $_GET['task_id'] ) ) : '';

		$api    = floynk_get_api_client();
		$result = $api->get_import_status( $task_id );

		if ( $result['success'] ) {
			wp_send_json_success( $result['data'] );
		} else {
			wp_send_json_error( [
				'message' => $result['error_message'] ?? __( 'Failed to check status.', 'floynk-for-woocommerce' ),
			] );
		}
	}

	/**
	 * Determine the wizard step to show based on persisted state.
	 *
	 * Falls back to the earliest incomplete step so refreshes and the
	 * "Resume setup" banner always land the user in a useful place. Also
	 * auto-advances past any step whose prerequisite is already met — for
	 * example if the user registered an API key from the Settings tab
	 * without going through the wizard, the next resume should land them
	 * on the Bol.com step instead of making them redo step 1.
	 *
	 * @since 1.3.0
	 * @return string One of the step slugs in ``self::STEPS``.
	 */
	public static function get_current_step(): string {
		$state    = self::get_state();
		$stored   = $state['step'];
		$settings = get_option( 'floynk_settings', [] );

		// Auto-advance past step 1 if an API key is already present.
		// Checking bol.com completion requires an API call, so we leave
		// that to the wizard's explicit "continue" flow (render_step_bolcom
		// calls list_bolcom_accounts and shows a Continue button).
		if ( 'api_key' === $stored && ! empty( $settings['floynk_api_key'] ) ) {
			$stored = 'bolcom';
		}

		return $stored;
	}

	/**
	 * Whether the user has finished or skipped the onboarding wizard.
	 *
	 * Returns true for any of:
	 *
	 *   1. The user explicitly skipped.
	 *   2. The wizard recorded a ``done`` step.
	 *   3. A strategy preset was applied — only ``ajax_apply_strategy``
	 *      writes the strategy, so its presence is proof the wizard
	 *      reached the end successfully.
	 *
	 * @since 1.3.0
	 * @return bool
	 */
	public static function is_complete(): bool {
		$state = self::get_state();
		if ( $state['skipped'] ) {
			return true;
		}
		if ( 'done' === $state['step'] ) {
			return true;
		}
		if ( ! empty( $state['strategy'] ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Fetch the list of Bol.com accounts known to the backend, with a
	 * short transient cache so we don't hammer the API on every wizard
	 * render or admin page hit.
	 *
	 * Returns an empty array on failure, which the caller treats as
	 * "user has no accounts yet" — the same UX path the form was already
	 * built for.
	 *
	 * @since 1.3.0
	 * @return array<int, array<string, mixed>>
	 */
	private function fetch_existing_bolcom_accounts(): array {
		$settings = get_option( 'floynk_settings', [] );
		if ( empty( $settings['floynk_api_key'] ) ) {
			return [];
		}

		$cache_key = 'floynk_onboarding_bolcom_count';
		$cached    = get_transient( $cache_key );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$api_client = new ApiClient();
		$result     = $api_client->list_bolcom_accounts();
		$accounts   = ( ! empty( $result['success'] ) && is_array( $result['data'] ) ) ? $result['data'] : [];

		// Cache for one minute — long enough to make multiple wizard
		// renders cheap, short enough to pick up changes from the
		// BolComPage tab quickly.
		set_transient( $cache_key, $accounts, 60 );

		return $accounts;
	}

	/**
	 * Read the wizard state, transparently migrating legacy keys that
	 * used to live inside ``floynk_settings``.
	 *
	 * @since 1.3.0
	 * @return array{step:string,strategy:?string,skipped:bool}
	 */
	public static function get_state(): array {
		$stored = get_option( self::STATE_OPTION, null );

		if ( is_array( $stored ) ) {
			return [
				'step'     => isset( $stored['step'] ) && in_array( $stored['step'], self::STEPS, true )
					? (string) $stored['step']
					: 'api_key',
				'strategy' => isset( $stored['strategy'] ) ? (string) $stored['strategy'] : null,
				'skipped'  => ! empty( $stored['skipped'] ),
			];
		}

		// Migration path: earlier builds of this plugin wrote the
		// onboarding keys into ``floynk_settings``, which was dropping
		// them on every save because of the settings sanitize callback.
		// Rehydrate once and persist into the new option.
		$legacy = get_option( 'floynk_settings', [] );
		$state  = [
			'step'     => isset( $legacy['onboarding_step'] ) && in_array( $legacy['onboarding_step'], self::STEPS, true )
				? (string) $legacy['onboarding_step']
				: 'api_key',
			'strategy' => isset( $legacy['onboarding_strategy'] ) ? (string) $legacy['onboarding_strategy'] : null,
			'skipped'  => ! empty( $legacy['onboarding_skipped'] ),
		];

		// Legacy installs without any wizard state but WITH an api_key
		// are treated as already-onboarded so they never see the banner.
		if ( 'api_key' === $state['step'] && ! isset( $legacy['onboarding_step'] ) && ! empty( $legacy['floynk_api_key'] ) ) {
			$state['step'] = 'done';
		}

		update_option( self::STATE_OPTION, $state );

		// Scrub the now-dead keys from floynk_settings so we don't leave
		// stale data in the blob.
		$dirty = false;
		foreach ( [ 'onboarding_step', 'onboarding_strategy', 'onboarding_skipped' ] as $key ) {
			if ( isset( $legacy[ $key ] ) ) {
				unset( $legacy[ $key ] );
				$dirty = true;
			}
		}
		if ( $dirty ) {
			update_option( 'floynk_settings', $legacy );
		}

		return $state;
	}

	/**
	 * Merge partial updates into the wizard state and persist.
	 *
	 * @since 1.3.0
	 * @param array $updates Keys: step, strategy, skipped.
	 * @return array Updated state.
	 */
	public static function update_state( array $updates ): array {
		$current = self::get_state();
		$next    = array_merge( $current, $updates );

		// Normalise the step so we never persist garbage.
		if ( isset( $next['step'] ) && ! in_array( $next['step'], self::STEPS, true ) ) {
			$next['step'] = 'api_key';
		}
		$next['skipped'] = ! empty( $next['skipped'] );

		update_option( self::STATE_OPTION, $next );
		return $next;
	}

	/**
	 * Build the admin URL for the wizard, optionally deep-linking to a step.
	 *
	 * @since 1.3.0
	 * @param string $step Optional step slug.
	 * @return string Admin URL.
	 */
	public static function get_url( string $step = '' ): string {
		$args = [ 'page' => self::PAGE_SLUG ];
		if ( $step && in_array( $step, self::STEPS, true ) ) {
			$args['step'] = $step;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Compute the asset version for cache busting.
	 *
	 * Uses file mtime in debug mode so local development picks up edits
	 * immediately, and falls back to the plugin version in production.
	 *
	 * @since 1.3.0
	 * @param string $relative_path Asset path relative to the assets directory.
	 * @param string $fallback      Version to use when the file is missing.
	 * @return string
	 */
	private function asset_version( string $relative_path, string $fallback ): string {
		if ( defined( 'FLOYNK_DEBUG' ) && FLOYNK_DEBUG && defined( 'FLOYNK_PLUGIN_DIR' ) ) {
			$file_path = FLOYNK_PLUGIN_DIR . 'assets/' . ltrim( $relative_path, '/' );
			if ( file_exists( $file_path ) ) {
				return (string) filemtime( $file_path );
			}
		}
		return $fallback;
	}
}

<?php
/**
 * Bol.com management page for Floynk plugin.
 *
 * Provides a setup wizard for connecting Bol.com seller accounts:
 * verifying credentials, saving them via the Floynk API, listing
 * connected accounts, and removing them.
 *
 * @package Floynk\Core\Admin
 * @since   1.2.0
 */

namespace Floynk\Core\Admin;

use Floynk\Core\Capabilities;
use Floynk\Core\Api\ApiClient;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * BolComPage Class
 *
 * Renders the Bol.com tab content within the Floynk admin page,
 * including the add/verify/list/delete wizard for Bol.com accounts.
 *
 * @since 1.2.0
 */
class BolComPage {

	/**
	 * Nonce action for Bol.com AJAX requests.
	 *
	 * @var string
	 */
	const NONCE_ACTION = 'floynk_bolcom_nonce';

	/**
	 * Constructor.
	 *
	 * Registers AJAX handlers for Bol.com operations.
	 *
	 * @since 1.2.0
	 */
	public function __construct() {
		add_action( 'wp_ajax_floynk_verify_bolcom', [ $this, 'ajax_verify_bolcom' ] );
		add_action( 'wp_ajax_floynk_create_bolcom', [ $this, 'ajax_create_bolcom' ] );
		add_action( 'wp_ajax_floynk_delete_bolcom', [ $this, 'ajax_delete_bolcom' ] );
		add_action( 'wp_ajax_floynk_list_bolcom', [ $this, 'ajax_list_bolcom' ] );
		add_action( 'wp_ajax_floynk_bolcom_trigger_import', [ $this, 'ajax_trigger_import' ] );
		add_action( 'wp_ajax_floynk_bolcom_import_status', [ $this, 'ajax_import_status' ] );
	}

	/**
	 * Render the Bol.com page.
	 *
	 * Shows a "not connected" prompt when the store isn't linked to
	 * Floynk yet; otherwise renders the account-management wizard.
	 *
	 * @since 1.2.0
	 */
	public function render(): void {
		$connection_status = get_option( 'floynk_connection_status', [ 'status' => 'unknown' ] );
		$is_connected = isset( $connection_status['status'] ) && $connection_status['status'] === 'success';

		if ( ! $is_connected ) {
			$this->render_not_connected();
			return;
		}

		// Fetch existing accounts
		$api_client = new ApiClient();
		$accounts_result = $api_client->list_bolcom_accounts();
		$accounts = ( $accounts_result['success'] && is_array( $accounts_result['data'] ) ) ? $accounts_result['data'] : [];

		$this->render_wizard_page( $accounts );
	}

	/**
	 * Render message when not connected.
	 *
	 * @since 1.2.0
	 */
	private function render_not_connected(): void {
		?>
		<div class="floynk-bolcom-page">
			<div class="floynk-card">
				<h2><?php esc_html_e( 'Bol.com', 'floynk-for-woocommerce' ); ?></h2>
				<div class="floynk-status-indicator status-disconnected" style="margin-bottom: 15px;">
					<span class="dashicons dashicons-dismiss"></span>
					<?php esc_html_e( 'Not Connected', 'floynk-for-woocommerce' ); ?>
				</div>
				<p class="description">
					<?php
					printf(
						wp_kses(
							/* translators: %s: Settings page URL */
							__( 'Please connect your store to Floynk first. <a href="%s">Go to Settings</a>', 'floynk-for-woocommerce' ),
							[ 'a' => [ 'href' => [] ] ]
						),
						esc_url( admin_url( 'admin.php?page=floynk&tab=settings' ) )
					);
					?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the full Bol.com wizard (add, verify, delete accounts).
	 *
	 * @since 1.2.0
	 *
	 * @param array $accounts Existing Bol.com accounts.
	 */
	private function render_wizard_page( array $accounts ): void {
		?>
		<div class="floynk-bolcom-page">
			<!-- Existing accounts -->
			<div class="floynk-card">
				<h2><?php esc_html_e( 'Your Bol.com Accounts', 'floynk-for-woocommerce' ); ?></h2>
				<?php $this->render_accounts_table( $accounts, true ); ?>
			</div>

			<?php if ( ! empty( $accounts ) ) : ?>
			<!-- Manual offer refresh -->
			<div class="floynk-card" style="margin-top: 20px;">
				<h2><?php esc_html_e( 'Refresh Bol.com Offers', 'floynk-for-woocommerce' ); ?></h2>
				<p class="description" style="margin-bottom: 15px;">
					<?php esc_html_e( 'Floynk imports your Bol.com offers automatically every hour. Use this button to trigger an immediate refresh — useful right after you list a new product on Bol.com.', 'floynk-for-woocommerce' ); ?>
				</p>
				<div class="floynk-import-section">
					<button type="button" class="button button-primary" id="floynk-bolcom-refresh-import">
						<?php esc_html_e( 'Refresh offers now', 'floynk-for-woocommerce' ); ?>
					</button>
					<div class="floynk-import-progress" style="display: none; margin-top: 16px;">
						<div class="floynk-progress-bar">
							<div class="floynk-progress-bar__fill" style="width: 0%;"></div>
						</div>
						<p class="floynk-import-status-text"></p>
					</div>
					<div class="floynk-import-done" style="display: none;">
						<p class="floynk-import-result-text"></p>
					</div>
				</div>
			</div>
			<?php endif; ?>

			<!-- Add new account wizard -->
			<div class="floynk-card" style="margin-top: 20px;">
				<h2><?php esc_html_e( 'Add Bol.com Account', 'floynk-for-woocommerce' ); ?></h2>
				<p class="description" style="margin-bottom: 15px;">
					<?php
					printf(
						wp_kses(
							/* translators: %s: Bol.com partner dashboard API settings URL */
							__( 'Enter your Bol.com Retailer API credentials to connect your account. Create them in the <a href="%s" target="_blank" rel="noopener noreferrer">Bol.com Partner dashboard &rarr; Settings &rarr; API Settings</a> (click <em>New API key</em>).', 'floynk-for-woocommerce' ),
							[
								'a'  => [ 'href' => [], 'target' => [], 'rel' => [] ],
								'em' => [],
							]
						),
						esc_url( 'https://partner.bol.com/sdd/settings/api' )
					);
					?>
				</p>

				<div id="floynk-bolcom-wizard">
					<!-- Step 1: Verify credentials -->
					<div id="bolcom-step-verify">
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row">
									<label for="bol-client-id"><?php esc_html_e( 'Client ID', 'floynk-for-woocommerce' ); ?></label>
								</th>
								<td>
									<input type="text" id="bol-client-id" class="regular-text"
										   placeholder="<?php esc_attr_e( 'Enter your Bol.com Client ID', 'floynk-for-woocommerce' ); ?>" />
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="bol-client-secret"><?php esc_html_e( 'Client Secret', 'floynk-for-woocommerce' ); ?></label>
								</th>
								<td>
									<input type="password" id="bol-client-secret" class="regular-text"
										   placeholder="<?php esc_attr_e( 'Enter your Bol.com Client Secret', 'floynk-for-woocommerce' ); ?>"
										   autocomplete="off" />
								</td>
							</tr>
						</table>
						<p>
							<button type="button" id="floynk-verify-bolcom" class="button button-primary">
								<?php esc_html_e( 'Verify Credentials', 'floynk-for-woocommerce' ); ?>
							</button>
							<span id="floynk-verify-result" style="margin-left: 10px;"></span>
						</p>
					</div>

					<!-- Step 2: Configure account (hidden until verify succeeds) -->
					<div id="bolcom-step-configure" style="display: none; margin-top: 20px; padding-top: 20px; border-top: 1px solid #f0f0f1;">
						<h3><?php esc_html_e( 'Configure Account', 'floynk-for-woocommerce' ); ?></h3>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row">
									<label for="bol-account-name"><?php esc_html_e( 'Account Name', 'floynk-for-woocommerce' ); ?></label>
								</th>
								<td>
									<input type="text" id="bol-account-name" class="regular-text" />
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="bol-seller-id"><?php esc_html_e( 'Seller ID', 'floynk-for-woocommerce' ); ?></label>
								</th>
								<td>
									<input type="text" id="bol-seller-id" class="regular-text" disabled />
									<p class="description"><?php esc_html_e( 'Automatically detected from your Bol.com account.', 'floynk-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="bol-offering-country"><?php esc_html_e( 'Offering Country', 'floynk-for-woocommerce' ); ?></label>
								</th>
								<td>
									<select id="bol-offering-country">
										<option value="NL"><?php esc_html_e( 'Netherlands (NL)', 'floynk-for-woocommerce' ); ?></option>
										<option value="BE"><?php esc_html_e( 'Belgium (BE)', 'floynk-for-woocommerce' ); ?></option>
										<option value="ALL"><?php esc_html_e( 'Both (NL & BE)', 'floynk-for-woocommerce' ); ?></option>
									</select>
									<p class="description"><?php esc_html_e( 'Select which Bol.com country marketplace to sell on.', 'floynk-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr id="bol-focus-country-row" style="display: none;">
								<th scope="row">
									<label for="bol-focus-country"><?php esc_html_e( 'Repricer Focus Country', 'floynk-for-woocommerce' ); ?></label>
								</th>
								<td>
									<select id="bol-focus-country">
										<option value="NL"><?php esc_html_e( 'Netherlands', 'floynk-for-woocommerce' ); ?></option>
										<option value="BE"><?php esc_html_e( 'Belgium', 'floynk-for-woocommerce' ); ?></option>
									</select>
									<p class="description"><?php esc_html_e( 'When selling in both countries, choose which marketplace the repricer should focus on.', 'floynk-for-woocommerce' ); ?></p>
								</td>
							</tr>
						</table>
						<p>
							<button type="button" id="floynk-save-bolcom" class="button button-primary">
								<?php esc_html_e( 'Save Account', 'floynk-for-woocommerce' ); ?>
							</button>
							<button type="button" id="floynk-cancel-bolcom" class="button" style="margin-left: 5px;">
								<?php esc_html_e( 'Cancel', 'floynk-for-woocommerce' ); ?>
							</button>
							<span id="floynk-save-result" style="margin-left: 10px;"></span>
						</p>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the accounts table.
	 *
	 * @since 1.2.0
	 *
	 * @param array $accounts    Array of Bol.com account data.
	 * @param bool  $show_actions Whether to show action buttons (delete).
	 */
	private function render_accounts_table( array $accounts, bool $show_actions ): void {
		if ( empty( $accounts ) ) {
			?>
			<p class="description">
				<?php esc_html_e( 'No Bol.com accounts connected yet.', 'floynk-for-woocommerce' ); ?>
			</p>
			<?php
			return;
		}
		?>
		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Name', 'floynk-for-woocommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Seller ID', 'floynk-for-woocommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Country', 'floynk-for-woocommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'floynk-for-woocommerce' ); ?></th>
					<?php if ( $show_actions ) : ?>
						<th scope="col"><?php esc_html_e( 'Actions', 'floynk-for-woocommerce' ); ?></th>
					<?php endif; ?>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $accounts as $account ) : ?>
					<tr>
						<td><?php echo esc_html( $account['name'] ?? '-' ); ?></td>
						<td><?php echo esc_html( $account['seller_id'] ?? '-' ); ?></td>
						<td><?php echo esc_html( $this->get_country_label( $account['offering_country'] ?? '' ) ); ?></td>
						<td>
							<?php if ( ! empty( $account['active'] ) ) : ?>
								<span style="color: #00a32a;">
									<span class="dashicons dashicons-yes-alt" style="vertical-align: middle; font-size: 16px; width: 16px; height: 16px;"></span>
									<?php esc_html_e( 'Active', 'floynk-for-woocommerce' ); ?>
								</span>
							<?php else : ?>
								<span style="color: #646970;">
									<span class="dashicons dashicons-minus" style="vertical-align: middle; font-size: 16px; width: 16px; height: 16px;"></span>
									<?php esc_html_e( 'Inactive', 'floynk-for-woocommerce' ); ?>
								</span>
							<?php endif; ?>
						</td>
						<?php if ( $show_actions ) : ?>
							<td>
								<button type="button"
										class="button button-small floynk-delete-bolcom"
										style="color: #d63638; border-color: #d63638;"
										data-uuid="<?php echo esc_attr( $account['uuid'] ?? '' ); ?>"
										data-name="<?php echo esc_attr( $account['name'] ?? '' ); ?>">
									<?php esc_html_e( 'Delete', 'floynk-for-woocommerce' ); ?>
								</button>
							</td>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Get human-readable country label.
	 *
	 * @since 1.2.0
	 *
	 * @param string $code Country code (NL, BE, ALL).
	 * @return string Country label.
	 */
	private function get_country_label( string $code ): string {
		$labels = [
			'NL'  => __( 'Netherlands (NL)', 'floynk-for-woocommerce' ),
			'BE'  => __( 'Belgium (BE)', 'floynk-for-woocommerce' ),
			'ALL' => __( 'Both (NL & BE)', 'floynk-for-woocommerce' ),
		];
		return $labels[ strtoupper( $code ) ] ?? $code;
	}

	// =========================================================================
	// AJAX Handlers
	// =========================================================================

	/**
	 * AJAX handler for verifying Bol.com credentials.
	 *
	 * @since 1.2.0
	 */
	public function ajax_verify_bolcom(): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( [ 'message' => __( 'Security verification failed. Please refresh the page and try again.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to perform this action.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via check_ajax_referer().
		$client_id = isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via check_ajax_referer().
		$client_secret = isset( $_POST['client_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['client_secret'] ) ) : '';

		if ( empty( $client_id ) || empty( $client_secret ) ) {
			wp_send_json_error( [
				'message' => __( 'Both Client ID and Client Secret are required.', 'floynk-for-woocommerce' ),
			] );
			return;
		}

		$api_client = new ApiClient();
		$result = $api_client->verify_bolcom( $client_id, $client_secret );

		if ( $result['success'] ) {
			wp_send_json_success( [
				'seller_name' => isset( $result['data']['name'] ) ? sanitize_text_field( $result['data']['name'] ) : '',
				'seller_id'   => isset( $result['data']['seller_id'] ) ? sanitize_text_field( $result['data']['seller_id'] ) : '',
				'message'     => __( 'Credentials verified successfully.', 'floynk-for-woocommerce' ),
			] );
		} else {
			wp_send_json_error( [
				'message' => $result['error_message'] ?? __( 'Failed to verify Bol.com credentials.', 'floynk-for-woocommerce' ),
			] );
		}
	}

	/**
	 * AJAX handler for creating a Bol.com account.
	 *
	 * @since 1.2.0
	 */
	public function ajax_create_bolcom(): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( [ 'message' => __( 'Security verification failed. Please refresh the page and try again.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to perform this action.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified above via check_ajax_referer().
		$data = [
			'bol_client_id'     => isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : '',
			'bol_client_secret' => isset( $_POST['client_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['client_secret'] ) ) : '',
			'name'              => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
			'seller_id'         => isset( $_POST['seller_id'] ) ? sanitize_text_field( wp_unslash( $_POST['seller_id'] ) ) : '',
			'offering_country'  => isset( $_POST['offering_country'] ) ? sanitize_text_field( wp_unslash( $_POST['offering_country'] ) ) : 'NL',
		];

		// Add focus country if offering both
		if ( $data['offering_country'] === 'ALL' && isset( $_POST['repricer_focus_country'] ) ) {
			$data['repricer_focus_country'] = sanitize_text_field( wp_unslash( $_POST['repricer_focus_country'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		// Validate required fields
		if ( empty( $data['bol_client_id'] ) || empty( $data['bol_client_secret'] ) || empty( $data['name'] ) ) {
			wp_send_json_error( [
				'message' => __( 'Client ID, Client Secret, and Account Name are required.', 'floynk-for-woocommerce' ),
			] );
			return;
		}

		// Validate offering country
		if ( ! in_array( $data['offering_country'], [ 'NL', 'BE', 'ALL' ], true ) ) {
			wp_send_json_error( [
				'message' => __( 'Invalid offering country.', 'floynk-for-woocommerce' ),
			] );
			return;
		}

		// Validate focus country when offering both NL and BE
		if ( $data['offering_country'] === 'ALL' ) {
			if ( empty( $data['repricer_focus_country'] ) || ! in_array( $data['repricer_focus_country'], [ 'NL', 'BE' ], true ) ) {
				wp_send_json_error( [
					'message' => __( 'Repricer focus country must be NL or BE when offering country is ALL.', 'floynk-for-woocommerce' ),
				] );
				return;
			}
		}

		$api_client = new ApiClient();
		$result = $api_client->create_bolcom_account( $data );

		if ( $result['success'] ) {
			wp_send_json_success( [
				'message' => __( 'Bol.com account created successfully.', 'floynk-for-woocommerce' ),
				'account' => $result['data'],
			] );
		} else {
			wp_send_json_error( [
				'message' => $result['error_message'] ?? __( 'Failed to create Bol.com account.', 'floynk-for-woocommerce' ),
			] );
		}
	}

	/**
	 * AJAX handler for deleting a Bol.com account.
	 *
	 * @since 1.2.0
	 */
	public function ajax_delete_bolcom(): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( [ 'message' => __( 'Security verification failed. Please refresh the page and try again.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to perform this action.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via check_ajax_referer().
		$uuid = isset( $_POST['uuid'] ) ? sanitize_text_field( wp_unslash( $_POST['uuid'] ) ) : '';

		if ( empty( $uuid ) ) {
			wp_send_json_error( [
				'message' => __( 'Account identifier is required.', 'floynk-for-woocommerce' ),
			] );
			return;
		}

		$api_client = new ApiClient();
		$result = $api_client->delete_bolcom_account( $uuid );

		if ( $result['success'] ) {
			wp_send_json_success( [
				'message' => __( 'Bol.com account deleted successfully.', 'floynk-for-woocommerce' ),
			] );
		} else {
			wp_send_json_error( [
				'message' => $result['error_message'] ?? __( 'Failed to delete Bol.com account.', 'floynk-for-woocommerce' ),
			] );
		}
	}

	/**
	 * AJAX handler for listing Bol.com accounts.
	 *
	 * @since 1.2.0
	 */
	public function ajax_list_bolcom(): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( [ 'message' => __( 'Security verification failed. Please refresh the page and try again.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to perform this action.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		$api_client = new ApiClient();
		$result = $api_client->list_bolcom_accounts();

		if ( $result['success'] ) {
			wp_send_json_success( [
				'accounts' => $result['data'] ?? [],
			] );
		} else {
			wp_send_json_error( [
				'message' => $result['error_message'] ?? __( 'Failed to load Bol.com accounts.', 'floynk-for-woocommerce' ),
			] );
		}
	}

	/**
	 * AJAX handler to trigger an ad-hoc Bol.com offer import on the Floynk
	 * backend. The backend also runs this hourly on its own; this endpoint
	 * exists so the merchant can force an immediate refresh (e.g. right
	 * after listing a new product on Bol.com).
	 *
	 * @since 1.5.0
	 */
	public function ajax_trigger_import(): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( [ 'message' => __( 'Security verification failed. Please refresh the page and try again.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to perform this action.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		$api_client = new ApiClient();
		$result     = $api_client->trigger_offer_import();

		if ( $result['success'] ) {
			wp_send_json_success( $result['data'] );
		} else {
			wp_send_json_error( [
				'message' => $result['error_message'] ?? __( 'Failed to start import.', 'floynk-for-woocommerce' ),
			] );
		}
	}

	/**
	 * AJAX handler to poll the status of a running Bol.com offer import.
	 *
	 * @since 1.5.0
	 */
	public function ajax_import_status(): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( [ 'message' => __( 'Security verification failed. Please refresh the page and try again.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to perform this action.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified above via check_ajax_referer().
		$task_id = isset( $_GET['task_id'] ) ? sanitize_text_field( wp_unslash( $_GET['task_id'] ) ) : '';

		$api_client = new ApiClient();
		$result     = $api_client->get_import_status( $task_id );

		if ( $result['success'] ) {
			wp_send_json_success( $result['data'] );
		} else {
			wp_send_json_error( [
				'message' => $result['error_message'] ?? __( 'Failed to check status.', 'floynk-for-woocommerce' ),
			] );
		}
	}
}

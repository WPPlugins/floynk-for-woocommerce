<?php
/**
 * Floynk account deletion, local cleanup, and plan-level persistence.
 *
 * Owns DELETE /plugin/deregister/, local data wipe, and the delete-account
 * AJAX handler used by Settings and onboarding recovery.
 *
 * @package Floynk\Services
 * @since   1.4.0
 */

namespace Floynk\Services;

use Floynk\Core\Api\ApiClient;
use Floynk\Core\Capabilities;
use Floynk\Core\Constants;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AccountDeletionService
 *
 * @since 1.4.0
 */
class AccountDeletionService {

	/**
	 * Floynk plan level for the free WordPress plugin tier.
	 *
	 * @var int
	 */
	public const PLAN_LEVEL_FREE = 2;

	/**
	 * Persist plan level from register or auth/status responses.
	 *
	 * @since 1.4.0
	 *
	 * @param int|null $plan_level Plan level integer from the Floynk API.
	 */
	public static function persist_plan_level( ?int $plan_level ): void {
		if ( null === $plan_level || $plan_level < 1 ) {
			return;
		}

		update_option( Constants::get_option_name( 'plan_level' ), $plan_level );
	}

	/**
	 * Read the cached plan level for this site.
	 *
	 * @since 1.4.0
	 *
	 * @return int|null Plan level, or null when never stored.
	 */
	public static function get_plan_level(): ?int {
		$option = Constants::get_option_name( 'plan_level' );
		$level  = get_option( $option, null );

		if ( null === $level || '' === $level ) {
			return null;
		}

		return (int) $level;
	}

	/**
	 * Whether the cached plan level is the free (Level 2) tier.
	 *
	 * @since 1.4.0
	 */
	public static function is_free_plan(): bool {
		return self::PLAN_LEVEL_FREE === self::get_plan_level();
	}

	/**
	 * Register WordPress hooks for account deletion.
	 *
	 * @since 1.4.0
	 */
	public static function register_hooks(): void {
		add_action( 'wp_ajax_floynk_delete_account', [ self::class, 'ajax_delete_account' ] );
	}

	/**
	 * AJAX: delete Floynk backend account and wipe local plugin data.
	 *
	 * @since 1.4.0
	 */
	public static function ajax_delete_account(): void {
		if ( ! check_ajax_referer( AccountDeletionI18n::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( [ 'message' => __( 'Security verification failed. Please refresh the page and try again.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_send_json_error( [ 'message' => __( 'You do not have permission to perform this action.', 'floynk-for-woocommerce' ) ], 403 );
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		$api_key = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';

		if ( '' === $api_key ) {
			$settings = get_option( 'floynk_settings', [] );
			$api_key  = isset( $settings['floynk_api_key'] ) ? (string) $settings['floynk_api_key'] : '';
		}

		$result = self::delete_account( $api_key );

		if ( ! empty( $result['success'] ) ) {
			wp_send_json_success( [ 'message' => $result['message'] ] );
			return;
		}

		$payload = [ 'message' => $result['message'] ];
		if ( ! empty( $result['code'] ) ) {
			$payload['code'] = $result['code'];
		}

		wp_send_json_error( $payload );
	}

	/**
	 * Delete the Floynk backend account and wipe all local plugin data.
	 *
	 * @since 1.4.0
	 *
	 * @param string         $api_key   Raw plugin API key.
	 * @param ApiClient|null $api_client Optional client (for tests).
	 * @return array{success:bool, message:string, code?:string}
	 */
	public static function delete_account( string $api_key, ?ApiClient $api_client = null ): array {
		$api_key = trim( $api_key );
		if ( '' === $api_key ) {
			return [
				'success' => false,
				'code'    => 'missing_api_key',
				'message' => __( 'Please enter your Floynk API key to delete the account.', 'floynk-for-woocommerce' ),
			];
		}

		$client = $api_client ?? new ApiClient( [ 'api_key' => $api_key ] );
		$result = $client->deregister();

		if ( ! empty( $result['success'] ) ) {
			self::clear_local_data();

			return [
				'success' => true,
				'message' => __( 'Floynk account deleted. You can create a new free account or connect a paid account.', 'floynk-for-woocommerce' ),
			];
		}

		$status_code = isset( $result['status_code'] ) ? (int) $result['status_code'] : 0;

		if ( 403 === $status_code ) {
			return [
				'success' => false,
				'code'    => 'paid_account',
				'message' => sprintf(
					/* translators: %s: Floynk app URL */
					__( 'Paid accounts must be managed at %s. Do not delete your account from WordPress.', 'floynk-for-woocommerce' ),
					Constants::get_app_url()
				),
			];
		}

		if ( 401 === $status_code ) {
			return [
				'success' => false,
				'code'    => 'invalid_api_key',
				'message' => sprintf(
					/* translators: %s: support URL */
					__( 'Invalid API key. If you lost it, contact Floynk support at %s with your site URL.', 'floynk-for-woocommerce' ),
					'https://floynk.com/support'
				),
			];
		}

		$error_message = $result['error_message']
			?? __( 'Could not delete Floynk account. Please try again or contact support.', 'floynk-for-woocommerce' );

		return [
			'success' => false,
			'code'    => $result['error_code'] ?? 'deregister_failed',
			'message' => $error_message,
		];
	}

	/**
	 * Best-effort backend deregister when the free plugin is deactivated.
	 *
	 * @since 1.4.0
	 *
	 * @param ApiClient|null $api_client Optional client (for tests).
	 */
	public static function attempt_level2_deregister_on_deactivation( ?ApiClient $api_client = null ): void {
		if ( ! self::is_free_plan() ) {
			return;
		}

		$settings = get_option( 'floynk_settings', [] );
		$api_key  = isset( $settings['floynk_api_key'] ) ? (string) $settings['floynk_api_key'] : '';

		if ( '' === $api_key ) {
			return;
		}

		$client = $api_client ?? new ApiClient( [ 'api_key' => $api_key ] );
		$result = $client->deregister();

		if ( empty( $result['success'] ) && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log(
				'Floynk: Level 2 deregister on deactivation failed (local data will still be cleared): '
				. ( $result['error_message'] ?? 'unknown error' )
			);
		}
	}

	/**
	 * Remove all Floynk data from WordPress.
	 *
	 * @since 1.4.0
	 */
	public static function clear_local_data(): void {
		delete_option( 'floynk_settings' );
		delete_option( 'floynk_api_key' );
		delete_option( 'floynk_store_name' );
		delete_option( 'floynk_connection_status' );
		delete_option( 'floynk_onboarding_state' );
		delete_option( Constants::get_option_name( 'plan_level' ) );

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin cleanup.
		$wpdb->query(
			"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '_floynk_%'"
		);

		self::clear_transients();
	}

	/**
	 * Clear cached plan level after a local-only disconnect.
	 *
	 * @since 1.4.0
	 */
	public static function clear_plan_level(): void {
		delete_option( Constants::get_option_name( 'plan_level' ) );
	}

	/**
	 * Clear all Floynk transients.
	 */
	private static function clear_transients(): void {
		global $wpdb;
		$transient_prefix         = '_transient_floynk_';
		$transient_timeout_prefix = '_transient_timeout_floynk_';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin cleanup.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM $wpdb->options WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( $transient_prefix ) . '%',
				$wpdb->esc_like( $transient_timeout_prefix ) . '%'
			)
		);
	}
}

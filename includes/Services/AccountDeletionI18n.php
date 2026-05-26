<?php
/**
 * Shared i18n and AJAX config for Floynk account deletion UI.
 *
 * Single source for delete-account strings used on Settings and onboarding.
 *
 * @package Floynk\Services
 * @since   1.4.0
 */

namespace Floynk\Services;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AccountDeletionI18n
 *
 * @since 1.4.0
 */
class AccountDeletionI18n {

	/**
	 * Nonce action for floynk_delete_account AJAX.
	 *
	 * @var string
	 */
	public const NONCE_ACTION = 'floynk_delete_account';

	/**
	 * Translated strings for the shared admin-account-deletion.js script.
	 *
	 * @since 1.4.0
	 *
	 * @return array<string, string>
	 */
	public static function get_strings(): array {
		return [
			'deleteAccount'        => __( 'Delete Floynk account (removes data on Floynk servers)', 'floynk-for-woocommerce' ),
			'deletingAccount'      => __( 'Deleting account...', 'floynk-for-woocommerce' ),
			'confirmDeleteAccount' => __( 'This permanently deletes your Floynk account and all repricer/Bol.com data on Floynk servers. This cannot be undone and is only available for free (Level 2) accounts. Continue?', 'floynk-for-woocommerce' ),
			'deleteAccountSuccess' => __( 'Floynk account deleted. Reloading...', 'floynk-for-woocommerce' ),
			'enterKeyToDelete'     => __( 'Please enter your Floynk API key to delete the account.', 'floynk-for-woocommerce' ),
			'error'                => __( 'Connection failed', 'floynk-for-woocommerce' ),
		];
	}

	/**
	 * Localization payload for wp_localize_script( ..., 'floynkAccountDeletion', ... ).
	 *
	 * @since 1.4.0
	 *
	 * @return array<string, mixed>
	 */
	public static function get_script_localization(): array {
		return [
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
			'i18n'    => self::get_strings(),
		];
	}
}

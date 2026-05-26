<?php
/**
 * Onboarding wizard panel for orphaned-site recovery (HTTP 409).
 *
 * @package Floynk\Core\Admin
 * @since   1.4.0
 */

namespace Floynk\Core\Admin;

use Floynk\Core\Constants;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OnboardingRecoveryPanel
 *
 * @since 1.4.0
 */
class OnboardingRecoveryPanel {

	/**
	 * Render the hidden recovery panel shown after site_already_registered.
	 *
	 * @since 1.4.0
	 */
	public static function render(): void {
		?>
		<div id="floynk-onboarding-recovery" class="floynk-onboarding__recovery" style="display: none;">
			<div class="notice notice-warning inline">
				<p><strong><?php esc_html_e( 'A Floynk account already exists for this site.', 'floynk-for-woocommerce' ); ?></strong></p>
				<p><?php esc_html_e( 'If you set this up before:', 'floynk-for-woocommerce' ); ?></p>
				<ul style="list-style: disc; margin-left: 1.5em;">
					<li><?php esc_html_e( 'Still have your API key? Paste it below and choose "Delete account & start over".', 'floynk-for-woocommerce' ); ?></li>
					<li>
						<?php
						printf(
							wp_kses(
								/* translators: %s: Floynk app URL */
								__( 'Upgraded to a paid Floynk plan? Get your API key from <a href="%s" target="_blank" rel="noopener noreferrer">app.floynk.com</a> (do not create a new account).', 'floynk-for-woocommerce' ),
								[
									'a' => [
										'href'   => [],
										'target' => [],
										'rel'    => [],
									],
								]
							),
							esc_url( Constants::get_app_url() )
						);
						?>
					</li>
					<li>
						<?php
						printf(
							wp_kses(
								/* translators: 1: support URL, 2: site URL */
								__( 'Lost your API key? Contact support at <a href="%1$s" target="_blank" rel="noopener noreferrer">floynk.com/support</a> with your site URL: %2$s', 'floynk-for-woocommerce' ),
								[
									'a' => [
										'href'   => [],
										'target' => [],
										'rel'    => [],
									],
								]
							),
							esc_url( 'https://floynk.com/support' ),
							esc_html( home_url() )
						);
						?>
					</li>
				</ul>
			</div>
			<p>
				<label for="floynk-onboarding-recovery-key"><strong><?php esc_html_e( 'API key', 'floynk-for-woocommerce' ); ?></strong></label><br />
				<input type="password" id="floynk-onboarding-recovery-key" class="regular-text" autocomplete="off" placeholder="<?php esc_attr_e( 'Paste your API key', 'floynk-for-woocommerce' ); ?>" />
			</p>
			<p>
				<button type="button" class="button button-secondary" id="floynk-onboarding-delete-account" style="color: #d63638; border-color: #d63638;">
					<?php esc_html_e( 'Delete account & start over', 'floynk-for-woocommerce' ); ?>
				</button>
			</p>
			<p class="floynk-onboarding__result" id="floynk-onboarding-recovery-result"></p>
		</div>
		<?php
	}
}

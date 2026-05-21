<?php
/**
 * Connection Status Widget for Floynk Plugin.
 *
 * Provides a reusable widget that displays real-time connection status
 * with color-coded indicators (green for connected, red for disconnected)
 * and last connection attempt timestamp.
 *
 * @package Floynk\Core\Admin
 * @since   1.0.0
 */

namespace Floynk\Core\Admin;

use Floynk\Services\ConnectionTestService;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ConnectionStatusWidget Class
 *
 * Renders a connection status indicator widget for the admin interface.
 * Shows connection state with visual indicators and timestamps.
 *
 * Features:
 * - Color-coded status indicators (green/yellow/red)
 * - Last connection attempt timestamp
 * - Detailed status messages
 * - Auto-refresh capability via JavaScript
 *
 * @since 1.0.0
 */
class ConnectionStatusWidget {

    /**
     * ConnectionTestService instance.
     *
     * @var ConnectionTestService
     */
    private $connection_service;

    /**
     * Constructor.
     *
     * @param ConnectionTestService|null $connection_service Optional connection service instance.
     */
    public function __construct( ?ConnectionTestService $connection_service = null ) {
        $this->connection_service = $connection_service ?? new ConnectionTestService();
    }

    /**
     * Render the connection status widget.
     *
     * Outputs HTML for the connection status indicator with color-coded
     * visual feedback and timestamp information.
     *
     * @since 1.0.0
     *
     * @param array $args Optional arguments:
     *                    - 'show_details' (bool) Show detailed connection info (default: true)
     *                    - 'show_timestamp' (bool) Show last check timestamp (default: true)
     *                    - 'compact' (bool) Use compact layout (default: false)
     *                    - 'auto_refresh' (bool) Enable auto-refresh (default: false)
     *                    - 'refresh_interval' (int) Refresh interval in seconds (default: 60)
     * @return void
     */
    public function render( array $args = [] ): void {
        $defaults = [
            'show_details'     => true,
            'show_timestamp'   => true,
            'compact'          => false,
            'auto_refresh'     => false,
            'refresh_interval' => 60,
        ];

        $args = wp_parse_args( $args, $defaults );
        $status = $this->get_connection_status();

        // Determine CSS classes based on status
        $status_class = $this->get_status_css_class( $status['status'] );
        $indicator_class = $this->get_indicator_css_class( $status['status'] );
        $icon_class = ConnectionTestService::get_status_icon( $status['status'] );

        // Build widget attributes
        $widget_attrs = [
            'class' => 'floynk-connection-status-widget ' . ( $args['compact'] ? 'compact' : '' ),
            'data-status' => $status['status'],
        ];

        if ( $args['auto_refresh'] ) {
            $widget_attrs['data-auto-refresh'] = 'true';
            $widget_attrs['data-refresh-interval'] = (int) $args['refresh_interval'];
        }

        ?>
        <div
            class="<?php echo esc_attr( $widget_attrs['class'] ); ?>"
            data-status="<?php echo esc_attr( $widget_attrs['data-status'] ); ?>"
            <?php if ( isset( $widget_attrs['data-auto-refresh'] ) ) : ?>
                data-auto-refresh="<?php echo esc_attr( $widget_attrs['data-auto-refresh'] ); ?>"
                data-refresh-interval="<?php echo esc_attr( (string) $widget_attrs['data-refresh-interval'] ); ?>"
            <?php endif; ?>
        >
            <div class="floynk-status-indicator-container">
                <span class="floynk-status-indicator <?php echo esc_attr( $indicator_class ); ?>">
                    <span class="floynk-status-dot"></span>
                    <span class="floynk-status-text"><?php echo esc_html( $this->get_status_label( $status ) ); ?></span>
                </span>
                <?php if ( $args['show_timestamp'] && ! empty( $status['timestamp'] ) ) : ?>
                    <span class="floynk-status-timestamp">
                        <span class="dashicons dashicons-clock"></span>
                        <?php echo esc_html( $this->format_timestamp( $status['timestamp'] ) ); ?>
                    </span>
                <?php endif; ?>
            </div>

            <?php if ( $args['show_details'] && ! $args['compact'] ) : ?>
                <div class="floynk-status-details">
                    <?php if ( ! empty( $status['message'] ) ) : ?>
                        <p class="floynk-status-message">
                            <span class="dashicons <?php echo esc_attr( $icon_class ); ?>"></span>
                            <?php echo esc_html( $status['message'] ); ?>
                        </p>
                    <?php endif; ?>

                    <?php if ( ! empty( $status['error_code'] ) ) : ?>
                        <p class="floynk-status-error-code">
                            <?php esc_html_e( 'Error Code:', 'floynk-for-woocommerce' ); ?>
                            <code><?php echo esc_html( $status['error_code'] ); ?></code>
                        </p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="floynk-status-actions">
                <button type="button" class="button floynk-refresh-status" title="<?php esc_attr_e( 'Refresh connection status', 'floynk-for-woocommerce' ); ?>">
                    <span class="dashicons dashicons-update"></span>
                    <span class="button-text"><?php esc_html_e( 'Refresh', 'floynk-for-woocommerce' ); ?></span>
                </button>
            </div>
        </div>
        <?php
    }

    /**
     * Render a compact inline status indicator.
     *
     * Outputs a minimal status indicator suitable for inline display
     * in headers, navigation, or other compact spaces.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function render_inline(): void {
        $status = $this->get_connection_status();
        $indicator_class = $this->get_indicator_css_class( $status['status'] );
        ?>
        <span class="floynk-inline-status <?php echo esc_attr( $indicator_class ); ?>"
              title="<?php echo esc_attr( $this->get_status_label( $status ) ); ?>">
            <span class="floynk-status-dot"></span>
        </span>
        <?php
    }

    /**
     * Get the current connection status.
     *
     * Retrieves the last stored connection status from the database.
     *
     * @since 1.0.0
     *
     * @return array Connection status array with keys:
     *               - 'status' (string) Status code (success, warning, error, unknown)
     *               - 'connected' (bool) Whether connected
     *               - 'message' (string) Status message
     *               - 'error_code' (string|null) Error code if failed
     *               - 'timestamp' (int|null) Unix timestamp of last check
     */
    public function get_connection_status(): array {
        $default = [
            'status'     => ConnectionTestService::STATUS_UNKNOWN,
            'connected'  => false,
            'message'    => __( 'Connection status unknown. Click "Test Connection" to check.', 'floynk-for-woocommerce' ),
            'error_code' => null,
            'timestamp'  => null,
        ];

        $stored_status = $this->connection_service->get_last_status();

        if ( ! $stored_status ) {
            return $default;
        }

        return wp_parse_args( $stored_status, $default );
    }

    /**
     * Get human-readable status label.
     *
     * @since 1.0.0
     *
     * @param array $status Status array.
     * @return string Human-readable status label.
     */
    private function get_status_label( array $status ): string {
        switch ( $status['status'] ) {
            case ConnectionTestService::STATUS_SUCCESS:
                return __( 'Connected', 'floynk-for-woocommerce' );
            case ConnectionTestService::STATUS_WARNING:
                return __( 'Connected (with warnings)', 'floynk-for-woocommerce' );
            case ConnectionTestService::STATUS_ERROR:
                return __( 'Disconnected', 'floynk-for-woocommerce' );
            case ConnectionTestService::STATUS_UNKNOWN:
            default:
                return __( 'Unknown', 'floynk-for-woocommerce' );
        }
    }

    /**
     * Get CSS class for status container.
     *
     * @since 1.0.0
     *
     * @param string $status Status code.
     * @return string CSS class name.
     */
    private function get_status_css_class( string $status ): string {
        $classes = [
            ConnectionTestService::STATUS_SUCCESS => 'status-connected',
            ConnectionTestService::STATUS_WARNING => 'status-warning',
            ConnectionTestService::STATUS_ERROR   => 'status-disconnected',
            ConnectionTestService::STATUS_UNKNOWN => 'status-unknown',
        ];

        return $classes[ $status ] ?? 'status-unknown';
    }

    /**
     * Get CSS class for status indicator dot.
     *
     * @since 1.0.0
     *
     * @param string $status Status code.
     * @return string CSS class name.
     */
    private function get_indicator_css_class( string $status ): string {
        $classes = [
            ConnectionTestService::STATUS_SUCCESS => 'indicator-green',
            ConnectionTestService::STATUS_WARNING => 'indicator-yellow',
            ConnectionTestService::STATUS_ERROR   => 'indicator-red',
            ConnectionTestService::STATUS_UNKNOWN => 'indicator-gray',
        ];

        return $classes[ $status ] ?? 'indicator-gray';
    }

    /**
     * Format timestamp for display.
     *
     * Shows relative time for recent timestamps and absolute time for older ones.
     *
     * @since 1.0.0
     *
     * @param int $timestamp Unix timestamp.
     * @return string Formatted timestamp string.
     */
    private function format_timestamp( int $timestamp ): string {
        $now = time();
        $diff = $now - $timestamp;

        // Less than 1 minute ago
        if ( $diff < 60 ) {
            return __( 'Just now', 'floynk-for-woocommerce' );
        }

        // Less than 1 hour ago
        if ( $diff < HOUR_IN_SECONDS ) {
            $minutes = floor( $diff / MINUTE_IN_SECONDS );
            return sprintf(
                /* translators: %d: Number of minutes */
                _n( '%d minute ago', '%d minutes ago', $minutes, 'floynk-for-woocommerce' ),
                $minutes
            );
        }

        // Less than 24 hours ago
        if ( $diff < DAY_IN_SECONDS ) {
            $hours = floor( $diff / HOUR_IN_SECONDS );
            return sprintf(
                /* translators: %d: Number of hours */
                _n( '%d hour ago', '%d hours ago', $hours, 'floynk-for-woocommerce' ),
                $hours
            );
        }

        // More than 24 hours ago - show date/time
        return sprintf(
            /* translators: %s: Date and time */
            __( 'Last checked: %s', 'floynk-for-woocommerce' ),
            wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp )
        );
    }

    /**
     * Get connection status for AJAX response.
     *
     * Returns connection status data formatted for JSON response.
     *
     * @since 1.0.0
     *
     * @return array Status data for JSON response.
     */
    public function get_status_for_ajax(): array {
        $status = $this->get_connection_status();

        return [
            'status'          => $status['status'],
            'connected'       => $status['connected'],
            'statusLabel'     => $this->get_status_label( $status ),
            'statusClass'     => $this->get_status_css_class( $status['status'] ),
            'indicatorClass'  => $this->get_indicator_css_class( $status['status'] ),
            'iconClass'       => ConnectionTestService::get_status_icon( $status['status'] ),
            'message'         => $status['message'],
            'errorCode'       => $status['error_code'],
            'timestamp'       => $status['timestamp'],
            'timestampFormatted' => $status['timestamp'] ? $this->format_timestamp( $status['timestamp'] ) : null,
        ];
    }

    /**
     * Check if connection is currently active.
     *
     * @since 1.0.0
     *
     * @return bool True if connected, false otherwise.
     */
    public function is_connected(): bool {
        return $this->connection_service->is_connected();
    }
}

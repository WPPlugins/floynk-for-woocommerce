<?php
namespace Floynk\Core\Admin;

use Floynk\Core\Capabilities;
use Floynk\Services\ConnectionTestService;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The admin settings class.
 *
 * Handles plugin settings pages, API connection management,
 * and global configuration options.
 *
 * Uses the WordPress Settings API with proper sections, fields,
 * and sanitization callbacks for configuration management.
 *
 * Uses Capabilities class for permission validation.
 *
 * @package Floynk\Core\Admin
 * @since   1.0.0
 */
class Settings {
    /**
     * Option group name.
     * @var string
     */
    private $option_group = 'floynk_settings';

    /**
     * Settings page slug.
     * @var string
     */
    private $page_slug = 'floynk-settings';

	/**
	 * WooCommerce parent slug.
	 * @var string
	 */
	private $parent_slug = 'woocommerce';

    /**
     * Option name for site credentials.
     * @var string
     */
    private $credentials_option = 'floynk_site_credentials';

    /**
     * Option name for connection status.
     * @var string
     */
    private $connection_status_option = 'floynk_connection_status';

    /**
     * WP option key → API field name mapping for repricer settings.
     * Used by sync_settings_to_floynk() and (via array_flip) by
     * merge_floynk_response_into_settings().
     */
    private const REPRICER_FIELD_MAP = [
        'floynk_default_hunt_up_factor'                => 'default_hunt_up_factor',
        'floynk_repricer_manual_down_factor'           => 'repricer_manual_down_factor',
        'floynk_repricer_manual_up_factor'             => 'repricer_manual_up_factor',
        'floynk_default_hunt_up_interval'              => 'default_hunt_up_interval',
        'floynk_default_hunt_up_interval_lost_buy_box' => 'default_hunt_up_interval_lost_buy_box',
        'floynk_bol_repricer_basic_rounding'           => 'bol_repricer_basic_rounding',
        'floynk_bol_repricer_advanced_rounding'        => 'bol_repricer_advanced_rounding',
        'floynk_default_min_price'                     => 'default_min_price',
        'floynk_default_max_price'                     => 'default_max_price',
        'floynk_default_price_marketplace'             => 'default_price_marketplace',
        'floynk_min_price_calculation_formula'          => 'min_price_calculation_formula',
        'floynk_no_competitors_hunt_up_max_price'      => 'no_competitors_hunt_up_max_price',
    ];

    /**
     * Settings Registry instance.
     *
     * @var SettingsRegistry
     */
    private $registry;

    /**
     * Initialize the class and set its properties.
     *
     * Note: Menu registration is handled by AdminMenu class.
     * This class focuses on settings registration and rendering.
     */
    public function __construct() {
        $this->registry = SettingsRegistry::instance();

        add_action('admin_init', [$this, 'register_settings']);
        add_action('wp_ajax_floynk_test_connection', [$this, 'ajax_test_connection']);
        add_action('wp_ajax_floynk_get_connection_status', [$this, 'ajax_get_connection_status']);
        add_action('wp_ajax_floynk_export_settings', [$this, 'ajax_export_settings']);
        add_action('wp_ajax_floynk_import_settings', [$this, 'ajax_import_settings']);
        add_action('wp_ajax_floynk_reset_settings', [$this, 'ajax_reset_settings']);
        add_action('wp_ajax_floynk_disconnect', [$this, 'ajax_disconnect']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_scripts']);
    }

    /**
     * Register plugin settings, sections, and fields.
     *
     * This method uses the WordPress Settings API to register all settings
     * with proper sanitization callbacks. Settings are organized into logical
     * sections for better user experience.
     *
     * @since 1.0.0
     */
    public function register_settings() {
        // Register the main setting group with a validation callback
        register_setting(
            $this->option_group,
            $this->option_group, // Store all settings in one array option
            [
                'type'              => 'array',
                'description'       => __( 'Floynk plugin settings', 'floynk-for-woocommerce' ),
                'sanitize_callback' => [$this, 'sanitize_and_validate_settings'],
                'show_in_rest'      => false,
                'default'           => $this->registry->get_defaults(),
            ]
        );

        // Register all sections from the registry
        $this->register_sections_from_registry();

        // Register all fields from the registry
        $this->register_fields_from_registry();
    }

    /**
     * Register all sections from the SettingsRegistry.
     *
     * @since 1.0.0
     */
    private function register_sections_from_registry(): void {
        $sections = $this->registry->get_sections();

        // Sort sections by priority
        uasort($sections, function($a, $b) {
            return ($a['priority'] ?? 50) <=> ($b['priority'] ?? 50);
        });

        foreach ($sections as $section_id => $section) {
            // Skip sections excluded from the Settings tab (e.g. Repricer tab only)
            if ( isset( $section['settings_tab'] ) && false === $section['settings_tab'] ) {
                continue;
            }

            // Determine callback method for section description
            $callback = $this->get_section_callback($section_id);

            add_settings_section(
                $section_id,
                $section['title'],
                $callback,
                $this->page_slug
            );
        }
    }

    /**
     * Get the callback function for a section.
     *
     * @param string $section_id The section ID.
     * @return callable The callback function.
     */
    private function get_section_callback(string $section_id): callable {
        if ($section_id === 'floynk_auth_section') {
            return [$this, 'render_auth_section_description'];
        }

        // Default callback - render description from registry
        return function($args) {
            $section = $this->registry->get_section($args['id']);
            if ($section && !empty($section['description'])) {
                echo '<p>' . esc_html($section['description']) . '</p>';
            }
        };
    }

    /**
     * Register all fields from the SettingsRegistry.
     *
     * @since 1.0.0
     */
    private function register_fields_from_registry(): void {
        $fields = $this->registry->get_fields();

        // Build list of visible section IDs.
        $visible_sections = $this->get_visible_section_ids();

        foreach ($fields as $field_id => $field) {
            // Skip fields belonging to hidden sections
            if ( ! in_array( $field['section'], $visible_sections, true ) ) {
                continue;
            }

            // Get custom render callback or use generic renderer
            $callback = $this->get_field_callback($field_id, $field);

            add_settings_field(
                $field_id,
                $field['title'],
                $callback,
                $this->page_slug,
                $field['section'],
                [
                    'label_for'   => $field_id,
                    'class'       => 'floynk-settings-row floynk-settings-row--' . $field['type'],
                    'field'       => $field,
                ]
            );
        }
    }

    /**
     * Get section IDs visible on the Settings tab.
     *
     * @since 1.4.0
     * @return string[] Visible section IDs.
     */
    private function get_visible_section_ids(): array {
        $sections = $this->registry->get_sections();

        $visible = [];
        foreach ( $sections as $section_id => $section ) {
            if ( isset( $section['settings_tab'] ) && false === $section['settings_tab'] ) {
                continue;
            }
            $visible[] = $section_id;
        }
        return $visible;
    }

    /**
     * Get the callback function for a field.
     *
     * @param string $field_id The field ID.
     * @param array  $field    The field configuration.
     * @return callable The callback function.
     */
    private function get_field_callback(string $field_id, array $field): callable {
        // Map field IDs to custom render callbacks
        $custom_callbacks = [
            'floynk_api_key' => [$this, 'render_api_key_field'],
        ];

        if (isset($custom_callbacks[$field_id])) {
            return $custom_callbacks[$field_id];
        }

        // Use generic field renderer based on type
        return function($args) use ($field_id, $field) {
            $this->render_field($field_id, $field);
        };
    }

    /**
     * Generic field renderer based on field type.
     *
     * @param string $field_id The field ID.
     * @param array  $field    The field configuration.
     */
    private function render_field(string $field_id, array $field): void {
        $value = $this->registry->get_value($field_id);
        $name = $this->option_group . '[' . $field_id . ']';
        $args = $field['args'] ?? [];

        switch ($field['type']) {
            case 'text':
            case 'email':
            case 'url':
            case 'password':
            case 'number':
                $this->render_input_field($field_id, $field, $value, $name, $args);
                break;

            case 'textarea':
                $this->render_textarea_field($field_id, $field, $value, $name, $args);
                break;

            case 'select':
                $this->render_select_field($field_id, $field, $value, $name);
                break;

            case 'checkbox':
                $this->render_checkbox_field($field_id, $field, $value, $name);
                break;

            case 'radio':
                $this->render_radio_field($field_id, $field, $value, $name);
                break;

            default:
                $this->render_input_field($field_id, $field, $value, $name, $args);
        }
    }

    /**
     * Render an input field (text, email, url, password, number).
     *
     * @param string $field_id The field ID.
     * @param array  $field    The field configuration.
     * @param mixed  $value    The current value.
     * @param string $name     The input name.
     * @param array  $args     Additional arguments.
     */
    private function render_input_field(string $field_id, array $field, $value, string $name, array $args): void {
        $type = $field['type'] ?? 'text';
        $class = $args['class'] ?? 'regular-text';
        $placeholder = $args['placeholder'] ?? '';
        $suffix = $args['suffix'] ?? '';

        $attributes = [
            'type'        => $type,
            'id'          => $field_id,
            'name'        => $name,
            'value'       => $value,
            'class'       => $class,
            'placeholder' => $placeholder,
        ];

        // Add number-specific attributes
        if ($type === 'number') {
            if (isset($args['min'])) {
                $attributes['min'] = $args['min'];
            }
            if (isset($args['max'])) {
                $attributes['max'] = $args['max'];
            }
            if (isset($args['step'])) {
                $attributes['step'] = $args['step'];
            }
        }

        // Add autocomplete for password fields
        if ($type === 'password') {
            $attributes['autocomplete'] = 'off';
        }

        echo '<input';
        foreach ($attributes as $key => $val) {
            printf(' %s="%s"', esc_attr( $key ), esc_attr( $val ));
        }
        echo ' />';

        if (!empty($suffix)) {
            echo ' ' . esc_html($suffix);
        }

        if (!empty($field['description'])) {
            echo '<p class="description">' . esc_html($field['description']) . '</p>';
        }
    }

    /**
     * Render a textarea field.
     *
     * @param string $field_id The field ID.
     * @param array  $field    The field configuration.
     * @param mixed  $value    The current value.
     * @param string $name     The input name.
     * @param array  $args     Additional arguments.
     */
    private function render_textarea_field(string $field_id, array $field, $value, string $name, array $args): void {
        $class = $args['class'] ?? 'large-text';
        $rows = $args['rows'] ?? 5;
        $cols = $args['cols'] ?? 50;
        $placeholder = $args['placeholder'] ?? '';

        printf(
            '<textarea id="%s" name="%s" class="%s" rows="%d" cols="%d" placeholder="%s">%s</textarea>',
            esc_attr($field_id),
            esc_attr($name),
            esc_attr($class),
            (int) $rows,
            (int) $cols,
            esc_attr($placeholder),
            esc_textarea($value)
        );

        if (!empty($field['description'])) {
            echo '<p class="description">' . esc_html($field['description']) . '</p>';
        }
    }

    /**
     * Render a select field.
     *
     * @param string $field_id The field ID.
     * @param array  $field    The field configuration.
     * @param mixed  $value    The current value.
     * @param string $name     The input name.
     */
    private function render_select_field(string $field_id, array $field, $value, string $name): void {
        $options = $field['options'] ?? [];

        printf(
            '<select id="%s" name="%s">',
            esc_attr($field_id),
            esc_attr($name)
        );

        foreach ($options as $option_value => $option_label) {
            printf(
                '<option value="%s"%s>%s</option>',
                esc_attr($option_value),
                selected($value, $option_value, false),
                esc_html($option_label)
            );
        }

        echo '</select>';

        if (!empty($field['description'])) {
            echo '<p class="description">' . esc_html($field['description']) . '</p>';
        }
    }

    /**
     * Render a checkbox field.
     *
     * @param string $field_id The field ID.
     * @param array  $field    The field configuration.
     * @param mixed  $value    The current value.
     * @param string $name     The input name.
     */
    private function render_checkbox_field(string $field_id, array $field, $value, string $name): void {
        printf(
            '<input type="checkbox" id="%s" name="%s" value="1"%s />',
            esc_attr($field_id),
            esc_attr($name),
            checked($value, true, false)
        );

        if (!empty($field['description'])) {
            echo '<label for="' . esc_attr($field_id) . '" class="description" style="margin-left: 5px;">';
            echo esc_html($field['description']);
            echo '</label>';
        }
    }

    /**
     * Render a radio field.
     *
     * @param string $field_id The field ID.
     * @param array  $field    The field configuration.
     * @param mixed  $value    The current value.
     * @param string $name     The input name.
     */
    private function render_radio_field(string $field_id, array $field, $value, string $name): void {
        $options = $field['options'] ?? [];

        echo '<fieldset>';
        foreach ($options as $option_value => $option_label) {
            printf(
                '<label><input type="radio" name="%s" value="%s"%s /> %s</label><br>',
                esc_attr($name),
                esc_attr($option_value),
                checked($value, $option_value, false),
                esc_html($option_label)
            );
        }
        echo '</fieldset>';

        if (!empty($field['description'])) {
            echo '<p class="description">' . esc_html($field['description']) . '</p>';
        }
    }

    /**
     * Render the settings page wrapper.
     *
     * Uses Capabilities class to verify settings management permission.
     * When called from AdminMenu, the wrapper elements are already provided.
     *
     * @param bool $include_wrapper Whether to include the page wrapper (default true for backward compatibility).
     */
    public function render_settings_page( $include_wrapper = false ) {
        // Check if user has permission to manage settings
        if (!Capabilities::can_manage_settings()) {
            wp_die(
                esc_html__('You do not have permission to access this page.', 'floynk-for-woocommerce'),
                esc_html__('Permission Denied', 'floynk-for-woocommerce'),
                ['response' => 403, 'back_link' => true]
            );
        }

        // Pull settings from Floynk if connected, so the page shows
        // authoritative Floynk values for synced fields.
        $this->pull_settings_from_floynk();

        settings_errors($this->option_group . '_messages'); // Use a specific group for our messages

        if ( $include_wrapper ) {
            echo '<div class="wrap">';
            echo '<h1>' . esc_html(get_admin_page_title()) . '</h1>';
        }
        ?>
        <form action="options.php" method="post">
            <?php
            settings_fields($this->option_group);
            do_settings_sections($this->page_slug);
            submit_button(__('Save Settings', 'floynk-for-woocommerce'));
            ?>
        </form>
        <?php
        if ( $include_wrapper ) {
            echo '</div>';
        }
    }

    /**
     * Render the Repricer settings tab.
     *
     * Displays all repricer configuration fields grouped by function.
     *
     * @since 1.3.0
     */
    public function render_repricer_tab(): void {
        if (!Capabilities::can_manage_settings()) {
            wp_die(
                esc_html__('You do not have permission to access this page.', 'floynk-for-woocommerce'),
                esc_html__('Permission Denied', 'floynk-for-woocommerce'),
                ['response' => 403, 'back_link' => true]
            );
        }

        // Pull latest values from Floynk
        $this->pull_settings_from_floynk();

        if (isset($_POST['floynk_repricer_nonce'])) {
            check_admin_referer('floynk_save_repricer', 'floynk_repricer_nonce');

            $settings_input = [];
            if (isset($_POST[$this->option_group]) && is_array($_POST[$this->option_group])) {
                $settings_input = map_deep(wp_unslash($_POST[$this->option_group]), 'sanitize_text_field');
            }

            $this->save_repricer_settings($settings_input);
        }

        settings_errors($this->option_group . '_messages');

        $options = get_option($this->option_group, []);
        ?>
        <form method="post" action="">
            <?php wp_nonce_field('floynk_save_repricer', 'floynk_repricer_nonce'); ?>

            <h2><?php esc_html_e('Hunt Behavior', 'floynk-for-woocommerce'); ?></h2>
            <table class="form-table" role="presentation">
                <?php $this->render_repricer_field_row('floynk_repricer_aggressive_factor', $options); ?>
                <?php $this->render_repricer_field_row('floynk_default_hunt_up_factor', $options); ?>
                <?php $this->render_repricer_field_row('floynk_repricer_manual_down_factor', $options); ?>
                <?php $this->render_repricer_field_row('floynk_repricer_manual_up_factor', $options); ?>
            </table>

            <h2><?php esc_html_e('Hunt Timing', 'floynk-for-woocommerce'); ?></h2>
            <table class="form-table" role="presentation">
                <?php $this->render_repricer_field_row('floynk_default_hunt_up_interval', $options); ?>
                <?php $this->render_repricer_field_row('floynk_default_hunt_up_interval_lost_buy_box', $options); ?>
            </table>

            <h2><?php esc_html_e('Price Rounding', 'floynk-for-woocommerce'); ?></h2>
            <table class="form-table" role="presentation">
                <?php $this->render_repricer_field_row('floynk_bol_repricer_basic_rounding', $options); ?>
                <?php $this->render_repricer_field_row('floynk_bol_repricer_advanced_rounding', $options); ?>
            </table>

            <h2><?php esc_html_e('Default Prices', 'floynk-for-woocommerce'); ?></h2>
            <table class="form-table" role="presentation">
                <?php $this->render_repricer_field_row('floynk_default_min_price', $options); ?>
                <?php $this->render_repricer_field_row('floynk_default_max_price', $options); ?>
                <?php $this->render_repricer_field_row('floynk_default_price_marketplace', $options); ?>
                <?php $this->render_repricer_field_row('floynk_min_price_calculation_formula', $options); ?>
                <?php $this->render_repricer_field_row('floynk_no_competitors_hunt_up_max_price', $options); ?>
            </table>

            <h2><?php esc_html_e('Purchase Price Source', 'floynk-for-woocommerce'); ?></h2>
            <p class="description"><?php esc_html_e('These settings are stored locally and control where the purchase price is read from for min-price calculations.', 'floynk-for-woocommerce'); ?></p>
            <table class="form-table" role="presentation">
                <?php $this->render_repricer_field_row('floynk_purchase_price_source', $options); ?>
                <?php $this->render_repricer_field_row('floynk_purchase_price_custom_meta_key', $options); ?>
            </table>

            <?php submit_button(__('Save Repricer Settings', 'floynk-for-woocommerce')); ?>
        </form>
        <?php
    }

    /**
     * Render a single field row in the repricer tab form-table.
     *
     * @since 1.3.0
     *
     * @param string $field_id The field ID from the registry.
     * @param array  $options  Current saved options.
     */
    private function render_repricer_field_row(string $field_id, array $options): void {
        $field = $this->registry->get_field($field_id);
        if (!$field) {
            return;
        }

        $value = $options[$field_id] ?? $this->registry->get_default($field_id);
        $name = $this->option_group . '[' . $field_id . ']';
        ?>
        <tr>
            <th scope="row">
                <label for="<?php echo esc_attr($field_id); ?>">
                    <?php echo esc_html($field['title']); ?>
                </label>
            </th>
            <td>
                <?php $this->render_field($field_id, $field); ?>
            </td>
        </tr>
        <?php
    }

    /**
     * Save repricer settings from the dedicated repricer tab.
     *
     * Handles both backend-synced and local-only fields.
     *
     * @since 1.3.0
     *
     * @param array $input Submitted repricer settings from the option group.
     */
    private function save_repricer_settings(array $input): void {
        $output = get_option($this->option_group, []);

        // Repricer section field IDs
        $repricer_fields = $this->registry->get_fields_for_section('floynk_repricer_section');

        // Sanitize and validate only repricer fields
        foreach ($repricer_fields as $field_id => $field) {
            if (isset($input[$field_id])) {
                $output[$field_id] = $this->registry->sanitize_field($field_id, $input[$field_id]);
            } elseif ($field['type'] === 'checkbox') {
                $output[$field_id] = false;
            }
        }

        // Validate
        $validation_errors = [];
        foreach ($repricer_fields as $field_id => $field) {
            if (isset($output[$field_id])) {
                $result = $this->registry->validate_field($field_id, $output[$field_id]);
                if (is_wp_error($result)) {
                    $validation_errors[$field_id] = $result;
                }
            }
        }

        foreach ($validation_errors as $field_id => $error) {
            add_settings_error(
                $this->option_group . '_messages',
                'floynk_' . $field_id . '_error',
                $error->get_error_message(),
                'error'
            );
        }

        if (empty($validation_errors)) {
            // Sync backend fields to Floynk
            $output = $this->sync_settings_to_floynk($output);

            update_option($this->option_group, $output);

            add_settings_error(
                $this->option_group . '_messages',
                'floynk_repricer_saved',
                __('Repricer settings saved.', 'floynk-for-woocommerce'),
                'updated'
            );
        } else {
            // Revert invalid fields to previous values before saving
            $previous = get_option( $this->option_group, [] );
            foreach ( array_keys( $validation_errors ) as $field_id ) {
                if ( isset( $previous[ $field_id ] ) ) {
                    $output[ $field_id ] = $previous[ $field_id ];
                } else {
                    unset( $output[ $field_id ] );
                }
            }
            update_option( $this->option_group, $output );
        }
    }

    // --- Section Description Callbacks ---

    /**
     * Render the authentication section description with connection status widget.
     *
     * Displays a real-time connection status indicator with color-coded
     * visual feedback (green=connected, red=disconnected) and timestamp.
     *
     * @param array $args Section arguments.
     */
    public function render_auth_section_description($args) {
        ?>
        <p><?php esc_html_e('Configure your Floynk API connection.', 'floynk-for-woocommerce'); ?></p>
        <?php
        // Render the connection status widget
        $widget = new ConnectionStatusWidget();
        $widget->render([
            'show_details'   => true,
            'show_timestamp' => true,
            'compact'        => false,
            'auto_refresh'   => false, // Manual refresh via button
        ]);
    }

    /**
     * Render the synchronization section description.
     *
     * @param array $args Section arguments.
     */
    // --- Field Render Callbacks ---

    /**
     * Render the API Key field.
     */
    public function render_api_key_field($args) {
        $options = get_option($this->option_group);
        $api_key = isset($options['floynk_api_key']) ? $options['floynk_api_key'] : '';
        $connection_status = get_option($this->connection_status_option, ['status' => 'unknown']);
        $is_connected = isset($connection_status['status']) && $connection_status['status'] === 'success';
        ?>
        <input type="password"
               id="floynk_api_key"
               name="<?php echo esc_attr($this->option_group); ?>[floynk_api_key]"
               value="<?php echo esc_attr($api_key); ?>"
               class="regular-text"
               placeholder="<?php esc_attr_e('Enter your Floynk API Key', 'floynk-for-woocommerce'); ?>"
               autocomplete="off"
        />
        <?php // Keep the Test Connection button enabled even before an API key is typed:
              // the click handler validates the field and shows a clear error, which
              // is more discoverable than a permanently-greyed-out button on first visit. ?>
        <button type="button" id="floynk-test-connection" class="button button-secondary" style="margin-left: 5px;">
            <?php esc_html_e( 'Test Connection', 'floynk-for-woocommerce' ); ?>
        </button>
        <?php if ( ! empty( $api_key ) ) : ?>
        <button type="button" id="floynk-disconnect" class="button" style="margin-left: 5px; color: #d63638; border-color: #d63638;">
            <?php esc_html_e( 'Disconnect (remove API key from WordPress only)', 'floynk-for-woocommerce' ); ?>
        </button>
        <button type="button" id="floynk-delete-account" class="button" style="margin-left: 5px; color: #d63638; border-color: #d63638;">
            <?php esc_html_e( 'Delete Floynk account (removes data on Floynk servers)', 'floynk-for-woocommerce' ); ?>
        </button>
        <?php endif; ?>
        <span id="floynk-test-result" style="margin-left: 10px;"></span>
        <span id="floynk-delete-account-result" style="margin-left: 10px;"></span>

        <p class="description" style="margin-top: 10px;">
            <?php esc_html_e('You can find your API Key in your Floynk account settings.', 'floynk-for-woocommerce'); ?>
        </p>
        <p class="description">
            <?php esc_html_e( 'Disconnect only removes the API key from WordPress. Delete Floynk account permanently removes your free Floynk account and all repricer/Bol.com data on Floynk servers (Level 2 only).', 'floynk-for-woocommerce' ); ?>
        </p>
        <?php
    }

    // =============================================================================
    // SANITIZATION & VALIDATION
    // =============================================================================

    /**
     * Sanitize and validate settings before saving.
     *
     * This method handles:
     * - API key validation and site registration
     * - Field-specific sanitization using the SettingsRegistry
     * - Field-specific validation with error messages
     * - Cross-field validation (e.g., min/max percentages)
     *
     * @since 1.0.0
     * @param array $input Submitted settings values.
     * @return array Validated and sanitized settings array.
     */
    public function sanitize_and_validate_settings($input) {
        $output = get_option($this->option_group, []); // Get existing options

        // Handle API key separately (has side effects like registration)
        $output = $this->handle_api_key_change($input, $output);

        // Sanitize all fields using the registry
        $sanitized = $this->registry->sanitize_all($input);

        // Validate all sanitized fields
        $validation_errors = $this->registry->validate_all($sanitized);

        // Process validation errors
        foreach ($validation_errors as $field_id => $error) {
            add_settings_error(
                $this->option_group . '_messages',
                'floynk_' . $field_id . '_error',
                $error->get_error_message(),
                'error'
            );
            // Keep old value for invalid fields
            if (isset($output[$field_id])) {
                $sanitized[$field_id] = $output[$field_id];
            }
        }

        // Merge sanitized values with output
        foreach ($sanitized as $field_id => $value) {
            $output[$field_id] = $value;
        }

        // Fire action for extensions to hook into
        $output = apply_filters('floynk_sanitize_settings', $output, $input);

        // Push syncable settings to Floynk if connected
        $output = $this->sync_settings_to_floynk($output);

        return $output;
    }

    /**
     * Push syncable settings to the Floynk API after saving locally.
     *
     * Only runs when the connection status is 'success'. Maps WP field
     * names to API field names and merges any API response back (Floynk
     * wins on conflict).
     *
     * @since 1.1.0
     *
     * @param array $output Current settings output array.
     * @return array Settings array, potentially updated from Floynk response.
     */
    private function sync_settings_to_floynk(array $output): array {
        $connection_status = get_option(
            $this->connection_status_option,
            ['status' => 'unknown']
        );

        if (
            ! isset($connection_status['status'])
            || $connection_status['status'] !== 'success'
        ) {
            return $output;
        }

        // Map WP fields to API fields
        $mapped = [];

        foreach (self::REPRICER_FIELD_MAP as $wp_key => $api_key) {
            if (array_key_exists($wp_key, $output) && $output[$wp_key] !== '') {
                $mapped[$api_key] = $output[$wp_key];
            }
        }

        if (empty($mapped)) {
            return $output;
        }

        $api_client = new \Floynk\Core\Api\ApiClient();
        $result = $api_client->update_plugin_settings($mapped);

        // If the API returns updated values, merge back (Floynk wins)
        if ($result['success'] && is_array($result['data'])) {
            $output = $this->merge_floynk_response_into_settings(
                $output,
                $result['data']
            );
        }

        return $output;
    }

    /**
     * Merge Floynk API response values back into local WP settings.
     *
     * Only the syncable fields are overwritten. Floynk is authoritative.
     *
     * @since 1.1.0
     *
     * @param array $output Local WP settings array.
     * @param array $api_data Response data from the Floynk settings API.
     * @return array Updated settings array.
     */
    private function merge_floynk_response_into_settings(
        array $output,
        array $api_data
    ): array {
        $api_to_wp = array_flip( self::REPRICER_FIELD_MAP );
        $api_to_wp['repricer_aggressive_factor'] = 'floynk_repricer_aggressive_factor';

        foreach ($api_to_wp as $api_key => $wp_key) {
            if (array_key_exists($api_key, $api_data)) {
                $output[$wp_key] = $api_data[$api_key];
            }
        }

        return $output;
    }

    /**
     * Pull settings from the Floynk API and merge into local WP options.
     *
     * Called before rendering the settings page so the form always shows
     * the authoritative Floynk values for synced fields.
     *
     * @since 1.1.0
     */
    private function pull_settings_from_floynk(): void {
        $connection_status = get_option(
            $this->connection_status_option,
            ['status' => 'unknown']
        );

        if (
            ! isset($connection_status['status'])
            || $connection_status['status'] !== 'success'
        ) {
            return;
        }

        $api_client = new \Floynk\Core\Api\ApiClient();
        $result = $api_client->get_plugin_settings();

        if (! $result['success'] || ! is_array($result['data'])) {
            return;
        }

        $current = get_option($this->option_group, []);
        $updated = $this->merge_floynk_response_into_settings(
            $current,
            $result['data']
        );

        if ($updated !== $current) {
            update_option($this->option_group, $updated);
        }
    }

    /**
     * Handle API key changes with registration side effects.
     *
     * @param array $input  Submitted settings values.
     * @param array $output Current output array.
     * @return array Updated output array.
     */
    private function handle_api_key_change(array $input, array $output): array {
        $new_api_key = isset($input['floynk_api_key']) ? sanitize_text_field($input['floynk_api_key']) : '';
        $old_api_key = isset($output['floynk_api_key']) ? $output['floynk_api_key'] : '';

        // Always update the API key field in the output array
        $output['floynk_api_key'] = $new_api_key;

        // Handle API key changes
        if ($new_api_key !== $old_api_key && !empty($new_api_key)) {
            $this->process_new_api_key($new_api_key);
        } elseif (empty($new_api_key) && !empty($old_api_key)) {
            $this->process_api_key_removal();
        }

        return $output;
    }

    /**
     * Process a new API key by testing the connection.
     *
     * @param string $api_key The new API key.
     */
    private function process_new_api_key(string $api_key): void {
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( 'Floynk: New API Key detected. Testing connection...' );
        }

        $api_client = new \Floynk\Core\Api\ApiClient(['api_key' => $api_key]);
        $test_service = new ConnectionTestService($api_client);
        $result = $test_service->test_connection();

        if ($result['connected']) {
            add_settings_error(
                $this->option_group . '_messages',
                'floynk_api_success',
                $result['message'],
                'updated'
            );
        } else {
            add_settings_error(
                $this->option_group . '_messages',
                'floynk_api_error',
                sprintf(
                    /* translators: %s: error message from the API connection test */
                    __('API key validation failed: %s', 'floynk-for-woocommerce'),
                    $result['message']
                ),
                'error'
            );
        }
    }

    /**
     * Process API key removal.
     */
    private function process_api_key_removal(): void {
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( 'Floynk: API Key removed.' );
        }
        delete_option($this->connection_status_option);
        add_settings_error(
            $this->option_group . '_messages',
            'floynk_api_removed',
            __('API Key removed. Connection disabled.', 'floynk-for-woocommerce'),
            'warning'
        );
    }

    // =============================================================================
    // AJAX HANDLERS FOR SETTINGS MANAGEMENT
    // =============================================================================

    /**
     * AJAX handler for exporting settings.
     *
     * @since 1.0.0
     */
    public function ajax_export_settings(): void {
        if (!check_ajax_referer('floynk_settings_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => __('Security verification failed. Please refresh the page and try again.', 'floynk-for-woocommerce')], 403);
            return;
        }

        if (!current_user_can(Capabilities::MANAGE_SETTINGS)) {
            wp_send_json_error(['message' => __('You do not have permission to perform this action.', 'floynk-for-woocommerce')], 403);
            return;
        }

        $settings = $this->registry->export_settings();

        // Remove sensitive data from export
        unset($settings['floynk_api_key']);

        wp_send_json_success([
            'settings' => $settings,
            'exported_at' => current_time('mysql'),
            'plugin_version' => FLOYNK_VERSION,
        ]);
    }

    /**
     * AJAX handler for importing settings.
     *
     * @since 1.0.0
     */
    public function ajax_import_settings(): void {
        if (!check_ajax_referer('floynk_settings_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => __('Security verification failed. Please refresh the page and try again.', 'floynk-for-woocommerce')], 403);
            return;
        }

        if (!current_user_can(Capabilities::MANAGE_SETTINGS)) {
            wp_send_json_error(['message' => __('You do not have permission to perform this action.', 'floynk-for-woocommerce')], 403);
            return;
        }

        $settings_json = (isset($_POST['settings']) && is_string($_POST['settings']))
            ? sanitize_textarea_field(wp_unslash($_POST['settings']))
            : '';

        if (empty($settings_json)) {
            wp_send_json_error([
                'message' => __('No settings data provided.', 'floynk-for-woocommerce'),
                'code'    => 'empty_settings',
            ]);
            return;
        }

        $settings = json_decode($settings_json, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            wp_send_json_error([
                'message' => __('Invalid settings format. Please provide valid JSON.', 'floynk-for-woocommerce'),
                'code'    => 'invalid_json',
            ]);
            return;
        }

        if (!is_array($settings)) {
            wp_send_json_error([
                'message' => __('Invalid settings format. Please provide a JSON object.', 'floynk-for-woocommerce'),
                'code'    => 'invalid_settings',
            ]);
            return;
        }

        // Don't allow importing API key
        unset($settings['floynk_api_key']);

        $settings = $this->registry->sanitize_all($settings);

        $result = $this->registry->import_settings($settings);

        if (is_wp_error($result)) {
            wp_send_json_error([
                'message' => $result->get_error_message(),
                'code'    => $result->get_error_code(),
                'errors'  => $result->get_error_data(),
            ]);
            return;
        }

        wp_send_json_success([
            'message'     => __('Settings imported successfully.', 'floynk-for-woocommerce'),
            'imported_at' => current_time('mysql'),
        ]);
    }

    /**
     * AJAX handler for resetting settings to defaults.
     *
     * @since 1.0.0
     */
    public function ajax_reset_settings(): void {
        if (!check_ajax_referer('floynk_settings_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => __('Security verification failed. Please refresh the page and try again.', 'floynk-for-woocommerce')], 403);
            return;
        }

        if (!current_user_can(Capabilities::MANAGE_SETTINGS)) {
            wp_send_json_error(['message' => __('You do not have permission to perform this action.', 'floynk-for-woocommerce')], 403);
            return;
        }

        $field_ids = null;
        if (isset($_POST['field_ids'])) {
            $field_ids = array_map('sanitize_key', (array) wp_unslash($_POST['field_ids']));
        }

        // If specific fields requested, filter out API key
        if ($field_ids !== null) {
            $field_ids = array_diff($field_ids, ['floynk_api_key']);

            if (empty($field_ids)) {
                wp_send_json_error([
                    'message' => __('No valid fields to reset.', 'floynk-for-woocommerce'),
                    'code'    => 'no_fields',
                ]);
                return;
            }
        } else {
            // When resetting all, preserve API key
            $current_options = get_option($this->option_group, []);
            $api_key = $current_options['floynk_api_key'] ?? '';

            $this->registry->reset_to_defaults();

            // Restore API key
            if (!empty($api_key)) {
                $options = get_option($this->option_group, []);
                $options['floynk_api_key'] = $api_key;
                update_option($this->option_group, $options);
            }

            wp_send_json_success([
                'message'  => __('Settings reset to defaults successfully.', 'floynk-for-woocommerce'),
                'reset_at' => current_time('mysql'),
            ]);
            return;
        }

        $result = $this->registry->reset_to_defaults($field_ids);

        if ($result) {
            wp_send_json_success([
                'message'  => __('Selected settings reset to defaults successfully.', 'floynk-for-woocommerce'),
                'fields'   => $field_ids,
                'reset_at' => current_time('mysql'),
            ]);
        } else {
            wp_send_json_error([
                'message' => __('Failed to reset settings.', 'floynk-for-woocommerce'),
                'code'    => 'reset_failed',
            ]);
        }
    }

    /**
     * AJAX handler for disconnecting from Floynk.
     *
     * Clears the API key, connection status, and all synced settings.
     */
    public function ajax_disconnect(): void {
        if (!check_ajax_referer('floynk_settings_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => __('Security verification failed. Please refresh the page and try again.', 'floynk-for-woocommerce')], 403);
            return;
        }

        if (!current_user_can(Capabilities::MANAGE_SETTINGS)) {
            wp_send_json_error(['message' => __('You do not have permission to perform this action.', 'floynk-for-woocommerce')], 403);
            return;
        }

        // Clear API key from settings
        $settings = get_option( $this->option_group, [] );
        $settings['floynk_api_key'] = '';
        update_option( $this->option_group, $settings );

        // Clear connection status and cached plan level (local unlink only).
        delete_option( $this->connection_status_option );
        \Floynk\Services\AccountDeletionService::clear_plan_level();

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( 'Floynk: Disconnected. API key and connection data cleared.' );
        }

        wp_send_json_success( [
            'message' => __( 'Disconnected from Floynk. Your Floynk account still exists on Floynk servers.', 'floynk-for-woocommerce' ),
        ] );
    }

    /**
     * Get the SettingsRegistry instance.
     *
     * @since 1.0.0
     * @return SettingsRegistry
     */
    public function get_registry(): SettingsRegistry {
        return $this->registry;
    }

    /**
     * Enqueue admin scripts for the settings page.
     *
     * This method is now a compatibility shim. Asset management is handled
     * by the AdminAssets class for centralized control with proper
     * dependencies, versioning, and localization.
     *
     * @since 1.0.0
     * @deprecated 1.1.0 Use AdminAssets class instead.
     * @param string $hook Current admin page hook.
     */
    public function enqueue_admin_scripts($hook) {
        // Asset management is now handled centrally by AdminAssets class.
        // This method is kept for backward compatibility but the actual
        // enqueuing is handled by AdminAssets::enqueue_settings_assets().
        //
        // @see \Floynk\Core\Admin\AdminAssets::enqueue_settings_assets()
    }

    /**
     * AJAX handler for testing the connection.
     *
     * Uses Capabilities class for permission validation.
     * Provides comprehensive connection testing with detailed status
     * indicators and error messages for troubleshooting.
     */
    public function ajax_test_connection() {
        if (!check_ajax_referer('floynk_settings_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => __('Security verification failed. Please refresh the page and try again.', 'floynk-for-woocommerce')], 403);
            return;
        }

        if (!current_user_can(Capabilities::MANAGE_SETTINGS)) {
            wp_send_json_error(['message' => __('You do not have permission to perform this action.', 'floynk-for-woocommerce')], 403);
            return;
        }

        // Determine test type (full or quick)
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by check_ajax_referer() above.
        $test_type = isset($_POST['test_type']) ? sanitize_text_field( wp_unslash( $_POST['test_type'] ) ) : 'full';

        // Use the ConnectionTestService for comprehensive testing
        $test_service = new ConnectionTestService();

        if ($test_type === 'quick') {
            $result = $test_service->quick_test();

            if ($result['connected']) {
                wp_send_json_success([
                    'status'    => $result['status'],
                    'message'   => $result['message'],
                    'connected' => true,
                ]);
            } else {
                wp_send_json_error([
                    'status'  => $result['status'],
                    'message' => $result['message'],
                ]);
            }
            return;
        }

        // Full connection test
        $result = $test_service->test_connection();

        if ($result['connected']) {
            $response_data = [
                'status'          => $result['status'],
                'message'         => $result['message'],
                'connected'       => true,
                'account'         => isset($result['account_info']['account_name']) ? $result['account_info']['account_name'] : '',
                'details'         => $result['details'],
                'account_info'    => $result['account_info'],
            ];

            // Include warnings if present
            if ($result['status'] === ConnectionTestService::STATUS_WARNING && !empty($result['details']['warnings'])) {
                $response_data['warnings'] = $result['details']['warnings'];
            }

            wp_send_json_success($response_data);
        } else {
            wp_send_json_error([
                'status'          => $result['status'],
                'message'         => $result['message'],
                'error_code'      => $result['error_code'],
                'details'         => $result['details'],
                'troubleshooting' => $result['troubleshooting'],
            ]);
        }
    }

    /**
     * AJAX handler for getting current connection status.
     *
     * Returns the current connection status data for the status widget
     * without performing a new connection test. Used for real-time
     * status updates in the admin interface.
     *
     * @since 1.0.0
     */
    public function ajax_get_connection_status() {
        if (!check_ajax_referer('floynk_settings_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => __('Security verification failed. Please refresh the page and try again.', 'floynk-for-woocommerce')], 403);
            return;
        }

        if (!current_user_can(Capabilities::MANAGE_SETTINGS)) {
            wp_send_json_error(['message' => __('You do not have permission to perform this action.', 'floynk-for-woocommerce')], 403);
            return;
        }

        // Get the connection status widget data
        $widget = new ConnectionStatusWidget();
        $status_data = $widget->get_status_for_ajax();

        wp_send_json_success($status_data);
    }

}

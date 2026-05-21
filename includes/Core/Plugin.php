<?php
namespace Floynk\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * The core plugin class.
 *
 * This class serves as the main singleton entry point for the plugin,
 * initializing hooks and coordinating core functionality.
 *
 * @since      1.0.0
 * @package    Floynk
 * @subpackage Floynk/Core
 */
class Plugin {

    /**
     * The single instance of the class.
     *
     * @since 1.0.0
     * @var Plugin|null
     */
    protected static $instance = null;

    /**
     * Plugin version.
     *
     * @since 1.0.0
     * @var string
     */
    public $version;

    /**
     * Main Plugin Instance.
     *
     * Ensures only one instance of the plugin is loaded or can be loaded.
     *
     * @since 1.0.0
     * @static
     * @return Plugin Main instance.
     */
    public static function instance() {
        if (is_null(self::$instance)) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Cloning is forbidden.
     *
     * @since 1.0.0
     */
    public function __clone() {
        _doing_it_wrong(__FUNCTION__, esc_html__('Cloning is forbidden.', 'floynk-for-woocommerce'), '1.0.0');
    }

    /**
     * Unserializing instances of this class is forbidden.
     *
     * @since 1.0.0
     */
    public function __wakeup() {
        _doing_it_wrong(__FUNCTION__, esc_html__('Unserializing instances is forbidden.', 'floynk-for-woocommerce'), '1.0.0');
    }

    /**
     * Plugin Constructor.
     *
     * @since 1.0.0
     */
    public function __construct() {
        $this->version = FLOYNK_VERSION;
        $this->init_hooks();
    }

    /**
     * Initialize plugin hooks.
     *
     * @since 1.0.0
     */
    private function init_hooks() {
        // Initialize REST API
        add_action('rest_api_init', [$this, 'register_rest_routes']);

        // Note: Text domain loading is handled by the I18n class which is initialized early
        // in floynk.php via \Floynk\Core\I18n::instance()

        // Fire action for additional hooks
        do_action('floynk_plugin_init', $this);
    }

    /**
     * Register REST API routes.
     *
     * Routes are registered by their respective controllers.
     *
     * @since 1.0.0
     */
    public function register_rest_routes() {
        // Routes are registered by their respective controllers
        // This hook is available for adding additional routes
        do_action('floynk_register_rest_routes');
    }

    /**
     * Get the plugin URL.
     *
     * @since 1.0.0
     * @param string $path Optional path to append.
     * @return string Plugin URL.
     */
    public function plugin_url($path = '') {
        return FLOYNK_PLUGIN_URL . ltrim($path, '/');
    }

    /**
     * Get the plugin path.
     *
     * @since 1.0.0
     * @param string $path Optional path to append.
     * @return string Plugin path.
     */
    public function plugin_path($path = '') {
        return FLOYNK_PLUGIN_DIR . ltrim($path, '/');
    }

    /**
     * Get the API URL.
     *
     * @since 1.0.0
     * @param string $endpoint Optional endpoint to append.
     * @return string API URL.
     */
    public function api_url($endpoint = '') {
        return rtrim(FLOYNK_API_URL, '/') . '/' . ltrim($endpoint, '/');
    }
}

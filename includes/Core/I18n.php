<?php
/**
 * Internationalization (i18n) Handler
 *
 * Defines the internationalization functionality for the plugin.
 * Loads and defines the text domain and translation files.
 *
 * @package    Floynk
 * @subpackage Floynk/Core
 * @since      1.0.0
 */

namespace Floynk\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * I18n Class
 *
 * Defines the plugin text domain and loads bundled translation files.
 * All translatable strings in the plugin use the 'floynk-for-woocommerce' text domain.
 *
 * @since 1.0.0
 */
class I18n {

    /**
     * The text domain for the plugin.
     *
     * @since 1.0.0
     * @var string
     */
    const TEXT_DOMAIN = 'floynk-for-woocommerce';

    /**
     * The relative path to the languages directory.
     *
     * @since 1.0.0
     * @var string
     */
    const LANGUAGES_DIR = '/languages/';

    /**
     * Singleton instance.
     *
     * @since 1.0.0
     * @var I18n|null
     */
    private static $instance = null;

    /**
     * Whether the plugin text domain has been loaded.
     *
     * @since 1.0.0
     * @var bool
     */
    private $loaded = false;

    /**
     * Get singleton instance.
     *
     * @since 1.0.0
     * @return I18n
     */
    public static function instance(): I18n {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Initialize the i18n handler.
     *
     * @since 1.0.0
     */
    private function __construct() {
        $this->init_hooks();
    }

    /**
     * Prevent cloning.
     *
     * @since 1.0.0
     */
    private function __clone() {}

    /**
     * Prevent unserializing.
     *
     * @since 1.0.0
     * @throws \Exception
     */
    public function __wakeup() {
        throw new \Exception( esc_html__( 'Cannot unserialize singleton', 'floynk-for-woocommerce' ) );
    }

    /**
     * Initialize WordPress hooks.
     *
     * @since 1.0.0
     */
    private function init_hooks(): void {
        // WP 6.7+ requires translations to be loaded on `init` or later.
        // Loading on `plugins_loaded` triggers a "_load_textdomain_just_in_time
        // was called incorrectly" notice.
        add_action( 'init', [ $this, 'load_textdomain' ], 1 );
    }

    /**
     * Load the plugin text domain for translation.
     *
     * Bundled MO files in languages/ are not picked up automatically. Even for
     * WordPress.org plugins, translate.wordpress.org language packs only appear
     * after GlotPress imports — until then load_plugin_textdomain() is required
     * so the shipped nl_NL file is used at runtime.
     *
     * @since 1.0.0
     */
    public function load_textdomain(): void {
        if ( $this->loaded ) {
            return;
        }

        // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Required for bundled MO lookup alongside wp.org language packs.
        load_plugin_textdomain(
            self::TEXT_DOMAIN,
            false,
            dirname( plugin_basename( FLOYNK_PLUGIN_FILE ) ) . self::LANGUAGES_DIR
        );

        $this->loaded = true;

        /**
         * Fires after the plugin text domain is loaded.
         *
         * @since 1.0.0
         *
         * @param string $text_domain The text domain.
         */
        do_action( 'floynk_textdomain_loaded', self::TEXT_DOMAIN );
    }

    /**
     * Check if the text domain has been loaded.
     *
     * @since 1.0.0
     * @return bool
     */
    public function is_loaded(): bool {
        return $this->loaded;
    }

    /**
     * Get the text domain.
     *
     * @since 1.0.0
     * @return string
     */
    public static function get_text_domain(): string {
        return self::TEXT_DOMAIN;
    }

    /**
     * Get the path to the languages directory.
     *
     * @since 1.0.0
     * @return string Full path to the languages directory.
     */
    public static function get_languages_path(): string {
        return FLOYNK_PLUGIN_DIR . 'languages/';
    }

    /**
     * Get the relative path to the languages directory.
     *
     * @since 1.0.0
     * @return string Relative path suitable for load_plugin_textdomain().
     */
    public static function get_languages_dir(): string {
        return dirname( FLOYNK_PLUGIN_BASENAME ) . self::LANGUAGES_DIR;
    }
}

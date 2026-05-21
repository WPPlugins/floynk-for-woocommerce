<?php
/**
 * PSR-4 Autoloader for Floynk Plugin
 *
 * This class provides a standards-compliant PSR-4 autoloader that can be used
 * as a fallback when Composer is not available, or to supplement Composer's
 * autoloading.
 *
 * @package    Floynk
 * @subpackage Floynk/Core
 * @since      1.0.0
 */

namespace Floynk\Core;

/**
 * Class Autoloader
 *
 * Implements PSR-4 autoloading standard for the Floynk plugin.
 * Provides a fallback mechanism for environments without Composer.
 *
 * @since 1.0.0
 */
class Autoloader {

    /**
     * An associative array where the key is a namespace prefix and the value
     * is an array of base directories for classes in that namespace.
     *
     * @var array
     */
    protected static $prefixes = [];

    /**
     * Whether the autoloader has been registered.
     *
     * @var bool
     */
    protected static $registered = false;

    /**
     * Cache of resolved class file paths.
     *
     * @var array
     */
    protected static $class_map_cache = [];

    /**
     * Whether to use the class map cache.
     *
     * @var bool
     */
    protected static $use_cache = true;

    /**
     * Register the autoloader with SPL autoload stack.
     *
     * @since 1.0.0
     * @param bool $prepend If true, prepend to autoload stack.
     * @return void
     */
    public static function register($prepend = true) {
        if (self::$registered) {
            return;
        }

        spl_autoload_register([__CLASS__, 'loadClass'], true, $prepend);
        self::$registered = true;

        // Register the default Floynk namespace if not already registered
        if (empty(self::$prefixes)) {
            self::addNamespace(
                'Floynk\\',
                dirname(__DIR__) . DIRECTORY_SEPARATOR
            );
        }
    }

    /**
     * Unregister the autoloader from SPL autoload stack.
     *
     * @since 1.0.0
     * @return void
     */
    public static function unregister() {
        if (!self::$registered) {
            return;
        }

        spl_autoload_unregister([__CLASS__, 'loadClass']);
        self::$registered = false;
    }

    /**
     * Add a base directory for a namespace prefix.
     *
     * @since 1.0.0
     * @param string $prefix   The namespace prefix.
     * @param string $base_dir A base directory for class files in the namespace.
     * @param bool   $prepend  If true, prepend the base directory to the stack.
     * @return void
     */
    public static function addNamespace($prefix, $base_dir, $prepend = false) {
        // Normalize namespace prefix
        $prefix = trim($prefix, '\\') . '\\';

        // Normalize the base directory with a trailing separator
        $base_dir = rtrim($base_dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

        // Initialize the namespace prefix array if needed
        if (!isset(self::$prefixes[$prefix])) {
            self::$prefixes[$prefix] = [];
        }

        // Add base directory to namespace prefix
        if ($prepend) {
            array_unshift(self::$prefixes[$prefix], $base_dir);
        } else {
            self::$prefixes[$prefix][] = $base_dir;
        }
    }

    /**
     * Load the class file for a given class name.
     *
     * @since 1.0.0
     * @param string $class The fully-qualified class name.
     * @return bool|string The mapped file name on success, or false on failure.
     */
    public static function loadClass($class) {
        // Check cache first
        if (self::$use_cache && isset(self::$class_map_cache[$class])) {
            $file = self::$class_map_cache[$class];
            if ($file !== false && file_exists($file)) {
                require_once $file;
                return $file;
            }
        }

        // Traverse namespace prefixes from longest to shortest
        $prefix = $class;

        while (false !== ($pos = strrpos($prefix, '\\'))) {
            // Retain the trailing namespace separator in the prefix
            $prefix = substr($class, 0, $pos + 1);

            // The rest is the relative class name
            $relative_class = substr($class, $pos + 1);

            // Try to load a mapped file for the prefix and relative class
            $mapped_file = self::loadMappedFile($prefix, $relative_class);

            if ($mapped_file) {
                // Cache the result
                if (self::$use_cache) {
                    self::$class_map_cache[$class] = $mapped_file;
                }
                return $mapped_file;
            }

            // Move to the next prefix
            $prefix = rtrim($prefix, '\\');
        }

        // Cache the failure to prevent repeated lookups
        if (self::$use_cache) {
            self::$class_map_cache[$class] = false;
        }

        return false;
    }

    /**
     * Load the mapped file for a namespace prefix and relative class.
     *
     * @since 1.0.0
     * @param string $prefix         The namespace prefix.
     * @param string $relative_class The relative class name.
     * @return bool|string False if no mapped file found, or the file path.
     */
    protected static function loadMappedFile($prefix, $relative_class) {
        // Check if namespace prefix is registered
        if (!isset(self::$prefixes[$prefix])) {
            return false;
        }

        // Look through base directories for this namespace prefix
        foreach (self::$prefixes[$prefix] as $base_dir) {
            // Replace namespace separators with directory separators
            $file = $base_dir
                . str_replace('\\', DIRECTORY_SEPARATOR, $relative_class)
                . '.php';

            // If the file exists, require it
            if (self::requireFile($file)) {
                return $file;
            }
        }

        return false;
    }

    /**
     * Require a file if it exists.
     *
     * @since 1.0.0
     * @param string $file The file to require.
     * @return bool True if the file exists, false otherwise.
     */
    protected static function requireFile($file) {
        if (file_exists($file)) {
            require_once $file;
            return true;
        }
        return false;
    }

    /**
     * Get all registered namespaces and their base directories.
     *
     * @since 1.0.0
     * @return array The registered namespaces.
     */
    public static function getNamespaces() {
        return self::$prefixes;
    }

    /**
     * Clear the class map cache.
     *
     * @since 1.0.0
     * @return void
     */
    public static function clearCache() {
        self::$class_map_cache = [];
    }

    /**
     * Enable or disable caching.
     *
     * @since 1.0.0
     * @param bool $enable Whether to enable caching.
     * @return void
     */
    public static function setCacheEnabled($enable) {
        self::$use_cache = (bool) $enable;
    }

    /**
     * Check if a class exists using the autoloader.
     *
     * @since 1.0.0
     * @param string $class The fully-qualified class name.
     * @return bool True if class can be loaded, false otherwise.
     */
    public static function canLoad($class) {
        // Check cache first
        if (self::$use_cache && isset(self::$class_map_cache[$class])) {
            return self::$class_map_cache[$class] !== false;
        }

        // Traverse namespace prefixes
        $prefix = $class;

        while (false !== ($pos = strrpos($prefix, '\\'))) {
            $prefix = substr($class, 0, $pos + 1);
            $relative_class = substr($class, $pos + 1);

            if (isset(self::$prefixes[$prefix])) {
                foreach (self::$prefixes[$prefix] as $base_dir) {
                    $file = $base_dir
                        . str_replace('\\', DIRECTORY_SEPARATOR, $relative_class)
                        . '.php';

                    if (file_exists($file)) {
                        if (self::$use_cache) {
                            self::$class_map_cache[$class] = $file;
                        }
                        return true;
                    }
                }
            }

            $prefix = rtrim($prefix, '\\');
        }

        if (self::$use_cache) {
            self::$class_map_cache[$class] = false;
        }

        return false;
    }

    /**
     * Check if the autoloader is registered.
     *
     * @since 1.0.0
     * @return bool True if registered.
     */
    public static function isRegistered() {
        return self::$registered;
    }

    /**
     * Reset the autoloader state.
     *
     * Primarily used for testing.
     *
     * @since 1.0.0
     * @return void
     */
    public static function reset() {
        self::unregister();
        self::$prefixes = [];
        self::$class_map_cache = [];
        self::$use_cache = true;
    }

    /**
     * Get debug information about the autoloader state.
     *
     * @since 1.0.0
     * @return array Debug information.
     */
    public static function getDebugInfo() {
        return [
            'registered'         => self::$registered,
            'prefixes'           => self::$prefixes,
            'cache_enabled'      => self::$use_cache,
            'cached_classes'     => count(self::$class_map_cache),
            'resolved_classes'   => array_filter(self::$class_map_cache, function($v) {
                return $v !== false;
            }),
            'failed_lookups'     => array_keys(array_filter(self::$class_map_cache, function($v) {
                return $v === false;
            })),
        ];
    }
}

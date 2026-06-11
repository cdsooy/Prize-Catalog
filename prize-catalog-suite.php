<?php
/**
 * Plugin Name: Prize Catalog Suite
 * Description: Multi-catalog prize redemption with codes, cart, orders, exports, and packing slips.
 * Version: 0.7.1
 * Author: cdsooy
 * Text Domain: prize-catalog-suite
 */

if (!defined('ABSPATH')) exit;

// Constants
define('PSC_VERSION', '0.7.1');
define('PSC_DB_VERSION', '0.4.7');
define('PSC_FILE', __FILE__);
define('PSC_DIR', plugin_dir_path(__FILE__));
define('PSC_URL', plugin_dir_url(__FILE__));

/**
 * Autoloader — supports hyphens and underscores.
 */
spl_autoload_register(function ($class) {
    if (strpos($class, 'PSC_') !== 0) return;

    // Remove prefix
    $file = substr($class, 4);

    // Normalize class to file name: PSC_Foo_Bar => class-foo-bar.php
    $file = strtolower(str_replace('_', '-', $file));

    $path = PSC_DIR . "includes/class-{$file}.php";

    if (file_exists($path)) {
        require_once $path;
    }
});

register_activation_hook(__FILE__, ['PSC_Core', 'activate_plugin']);

/**
 * Boot plugin
 */
add_action('plugins_loaded', function () {
    if (class_exists('PSC_Core')) {
        PSC_Core::instance();
    }
});

/**
 * WPBakery Page Builder (js_composer)
 */
add_action('init', function() {
    load_plugin_textdomain('prize-catalog-suite', false, dirname(plugin_basename(__FILE__)) . '/languages/');
});

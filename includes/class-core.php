<?php
if (!defined('ABSPATH')) exit;

/**
 * Core plugin loader.
 */
class PSC_Core {

    private static $instance = null;

    public static function instance() {
        if (!self::$instance) self::$instance = new self();
        return self::$instance;
    }

    public static function activate_plugin() {
        $core = new self(true);
        $core->activate();
    }

    private function __construct($activation_only = false) {
        if ($activation_only) {
            return;
        }

        // Upgrade check (existing installs)
        add_action('admin_init', [$this, 'maybe_upgrade']);
        add_action('admin_init', [$this, 'maybe_flush_rewrites']);

        // Load submodules
        $this->load_modules();

        // Init hooks
        add_action('init', [$this, 'register_image_size']);
    }

    /**
     * Load all feature classes.
     */
    private function load_modules() {

        $modules = [
            'PSC_Assets',
            'PSC_CPTs',
            'PSC_Metaboxes',
            'PSC_Shortcodes',
            'PSC_Cart',
            'PSC_Ajax',
            'PSC_Orders',
            'PSC_Codes',
            'PSC_Admin_Columns',
            'PSC_Settings',
            'PSC_Packing_Slip',
        ];

        foreach ($modules as $class) {
            if (class_exists($class)) {
                new $class();
            }
        }
    }

    /**
     * Plugin activation: create DB tables and flush rewrites.
     */
    public function activate() {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        global $wpdb;

        $charset = $wpdb->get_charset_collate();

        // Codes table
        $codes = $wpdb->prefix . 'psc_codes';
        $sql_codes = "CREATE TABLE $codes (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            code VARCHAR(64) NOT NULL UNIQUE,
            status ENUM('unused','used','void') NOT NULL DEFAULT 'unused',
            dollars_earned DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            assigned_name VARCHAR(191) NULL,
            account_number VARCHAR(191) NULL,
            first_name VARCHAR(191) NULL,
            last_name VARCHAR(191) NULL,
            company_name VARCHAR(191) NULL,
            address1 VARCHAR(191) NULL,
            address2 VARCHAR(191) NULL,
            city VARCHAR(191) NULL,
            state VARCHAR(191) NULL,
            postal_code VARCHAR(32) NULL,
            country VARCHAR(64) NULL,
            phone VARCHAR(64) NULL,
            email VARCHAR(191) NULL,
            catalog_id BIGINT UNSIGNED NULL,
            preferred_branch VARCHAR(191) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL,
            used_at DATETIME NULL,
            notes TEXT NULL,
            meta LONGTEXT NULL,
            PRIMARY KEY (id),
            KEY status (status),
            KEY email (email),
            KEY catalog_id (catalog_id)
        ) $charset;";

        // Order items table
        $items = $wpdb->prefix . 'psc_order_items';
        $sql_items = "CREATE TABLE $items (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            order_id BIGINT UNSIGNED NOT NULL,
            prize_id BIGINT UNSIGNED NOT NULL,
            qty INT UNSIGNED NOT NULL DEFAULT 1,
            unit_value DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            line_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            variation VARCHAR(191) NULL,
            meta LONGTEXT NULL,
            PRIMARY KEY (id),
            KEY order_id (order_id),
            KEY prize_id (prize_id)
        ) $charset;";

        // Code logs table
        $logs = $wpdb->prefix . 'psc_code_logs';
        $sql_logs = "CREATE TABLE $logs (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            code_id BIGINT UNSIGNED NOT NULL,
            action ENUM('generated','redeemed','voided','imported','updated','deleted') NOT NULL,
            actor_id BIGINT UNSIGNED NULL,
            actor_name VARCHAR(191) NULL,
            note TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY code_id (code_id),
            KEY action (action)
        ) $charset;";

        dbDelta($sql_codes);
        dbDelta($sql_items);
        dbDelta($sql_logs);
        $this->repair_database_schema();

        // Register CPTs before flushing
        if (class_exists('PSC_CPTs')) {
            PSC_CPTs::register();
        }

        flush_rewrite_rules();

        update_option('psc_db_version', PSC_DB_VERSION);
        update_option('psc_rewrite_version', PSC_VERSION);
    }

    /**
     * Upgrade routine for existing installs.
     * Handles: missing tables, missing columns, and version bumps.
     */
    public function maybe_upgrade() {
        $current = get_option('psc_db_version', '0.0.0');
        if (version_compare($current, PSC_DB_VERSION, '>=')) {
            return;
        }

        $this->repair_database_schema();

        update_option('psc_db_version', PSC_DB_VERSION);
    }

    /**
     * Add any missing columns/tables for existing installs.
     * Runs on version upgrade and activation, even if dbDelta misses a column.
     */
    public function repair_database_schema() {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        global $wpdb;
        $charset = $wpdb->get_charset_collate();

        // -- Codes table: ensure newer columns exist --
        $codes_tbl = $wpdb->prefix . 'psc_codes';
        $codes_exists = $wpdb->get_var($wpdb->prepare(
            "SHOW TABLES LIKE %s",
            $codes_tbl
        )) === $codes_tbl;

        if ($codes_exists) {
            $col_account = $wpdb->get_results("SHOW COLUMNS FROM {$codes_tbl} LIKE 'account_number'");
            if (empty($col_account)) {
                $wpdb->query("ALTER TABLE {$codes_tbl} ADD COLUMN account_number VARCHAR(191) NULL AFTER assigned_name");
            }

            $col_first = $wpdb->get_results("SHOW COLUMNS FROM {$codes_tbl} LIKE 'first_name'");
            if (empty($col_first)) {
                $wpdb->query("ALTER TABLE {$codes_tbl} ADD COLUMN first_name VARCHAR(191) NULL AFTER account_number");
            }

            $col_last = $wpdb->get_results("SHOW COLUMNS FROM {$codes_tbl} LIKE 'last_name'");
            if (empty($col_last)) {
                $wpdb->query("ALTER TABLE {$codes_tbl} ADD COLUMN last_name VARCHAR(191) NULL AFTER first_name");
            }

            $col_company = $wpdb->get_results("SHOW COLUMNS FROM {$codes_tbl} LIKE 'company_name'");
            if (empty($col_company)) {
                $wpdb->query("ALTER TABLE {$codes_tbl} ADD COLUMN company_name VARCHAR(191) NULL AFTER last_name");
            }

            $col = $wpdb->get_results("SHOW COLUMNS FROM {$codes_tbl} LIKE 'preferred_branch'");
            if (empty($col)) {
                $wpdb->query("ALTER TABLE {$codes_tbl} ADD COLUMN preferred_branch VARCHAR(191) NULL AFTER catalog_id");
            }
        }

        // -- Order items table: ensure table exists with variation column --
        $items_tbl = $wpdb->prefix . 'psc_order_items';
        $table_exists = $wpdb->get_var($wpdb->prepare(
            "SHOW TABLES LIKE %s",
            $items_tbl
        )) === $items_tbl;

        if (!$table_exists) {
            // Table missing entirely — create it
            $sql_items = "CREATE TABLE {$items_tbl} (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                order_id BIGINT UNSIGNED NOT NULL,
                prize_id BIGINT UNSIGNED NOT NULL,
                qty INT UNSIGNED NOT NULL DEFAULT 1,
                unit_value DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                line_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                variation VARCHAR(191) NULL,
                meta LONGTEXT NULL,
                PRIMARY KEY (id),
                KEY order_id (order_id),
                KEY prize_id (prize_id)
            ) {$charset};";
            dbDelta($sql_items);
        } else {
            // Table exists — check for variation column
            $col_var = $wpdb->get_results("SHOW COLUMNS FROM {$items_tbl} LIKE 'variation'");
            if (empty($col_var)) {
                $wpdb->query("ALTER TABLE {$items_tbl} ADD COLUMN variation VARCHAR(191) NULL AFTER line_total");
            }
        }

    }

    /**
     * Refresh CPT permalink rules once after plugin updates.
     */
    public function maybe_flush_rewrites() {
        $current = get_option('psc_rewrite_version', '0.0.0');
        if (version_compare($current, PSC_VERSION, '>=')) {
            return;
        }

        if (class_exists('PSC_CPTs')) {
            PSC_CPTs::register();
        }

        flush_rewrite_rules(false);
        update_option('psc_rewrite_version', PSC_VERSION);
    }

    /**
     * Soft-constrain images to 600×600
     */
    public function register_image_size() {
        add_image_size('psc_prize_600', 600, 600, false);
    }
}

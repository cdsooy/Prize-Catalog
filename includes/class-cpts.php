<?php
if (!defined('ABSPATH')) exit;

/**
 * Registers custom post types:
 * - psc_catalog
 * - psc_prize
 * - psc_order
 *
 * Also registers meta (psc_desc) so prize descriptions work everywhere.
 */
class PSC_CPTs {

    public function __construct() {

        // CPT registration
        add_action('init', [__CLASS__, 'register']);
        add_filter('use_block_editor_for_post_type', [__CLASS__, 'use_classic_editor'], 10, 2);

        // Register prize meta (psc_desc)
        add_action('init', [$this, 'register_prize_meta']);
    }

    /**
     * Register custom post types
     */
    public static function register() {

        // Catalog CPT
        register_post_type('psc_catalog', [
            'label'         => __('Catalogs', 'prize-catalog-suite'),
            'public'        => true,
            'show_ui'       => true,
            'show_in_menu'  => true,
            'show_in_rest'  => false,
            'publicly_queryable' => true,
            'query_var'     => true,
            'rewrite'       => ['slug' => 'prize-catalog', 'with_front' => false],
            'has_archive'   => false,
            'supports'      => ['title', 'editor', 'thumbnail'],
            'menu_position' => 20,
            'menu_icon'     => 'dashicons-portfolio',
        ]);

        // Prize CPT
        register_post_type('psc_prize', [
            'label'         => __('Prizes', 'prize-catalog-suite'),
            'public'        => true,
            'show_ui'       => true,
            'show_in_menu'  => true,
            'show_in_rest'  => false,
            'publicly_queryable' => true,
            'query_var'     => true,
            'rewrite'       => ['slug' => 'prize', 'with_front' => false],
            'has_archive'   => false,
            'supports'      => ['title', 'editor', 'thumbnail'],
            'menu_position' => 21,
            'menu_icon'     => 'dashicons-awards',
        ]);

        // Order CPT (admin‑only)
        register_post_type('psc_order', [
            'label'         => __('Orders', 'prize-catalog-suite'),
            'public'        => false,
            'show_ui'       => true,
            'show_in_menu'  => true,
            'supports'      => ['title', 'custom-fields'],
            'menu_position' => 22,
            'menu_icon'     => 'dashicons-clipboard',
        ]);
    }

    /**
     * Keep PSC edit screens in the classic editor to avoid REST/editor failures.
     */
    public static function use_classic_editor($use_block_editor, $post_type) {
        if (in_array($post_type, ['psc_catalog', 'psc_prize', 'psc_order'], true)) {
            return false;
        }

        return $use_block_editor;
    }

    /**
     * Register Prize Description meta field
     * Ensures:
     * - Saved correctly
     * - Queryable
     * - Works with REST API (critical for block editor + shortcode)
     */
    public function register_prize_meta() {
        register_post_meta('psc_prize', 'psc_desc', [
            'type'              => 'string',
            'single'            => true,
            'show_in_rest'      => true,
            'sanitize_callback' => 'wp_kses_post',
            'auth_callback'     => function() {
                return current_user_can('edit_posts');
            },
        ]);
    }
}

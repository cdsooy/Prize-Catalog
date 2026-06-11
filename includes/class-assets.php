<?php
if (!defined('ABSPATH')) exit;

class PSC_Assets {

    public function __construct() {
        add_action('wp_enqueue_scripts', [$this, 'front_assets']);
        add_action('template_redirect', [$this, 'send_no_cache_headers'], 0);
        add_filter('wp_headers', [$this, 'add_no_cache_headers']);
    }

    /**
     * Enqueue front-end CSS/JS
     */
    public function front_assets() {
        $asset_version = $this->is_psc_shortcode_page() ? PSC_VERSION . '-' . time() : PSC_VERSION;

        wp_enqueue_style(
            'psc-front',
            PSC_URL . 'assets/css/front.css',
            [],
            $asset_version
        );

        wp_enqueue_script(
            'psc-front',
            PSC_URL . 'assets/js/front.js',
            ['jquery'],
            $asset_version,
            true
        );

        wp_localize_script('psc-front', 'PSC', [
            'ajax'       => admin_url('admin-ajax.php'),
            'nonce'      => wp_create_nonce('psc_front_nonce'),
            'trash_icon' => PSC_URL . 'assets/img/trash-can.png',
        ]);
    }

    public function send_no_cache_headers() {
        if (!$this->is_psc_shortcode_page()) {
            return;
        }

        nocache_headers();
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: Wed, 11 Jan 1984 05:00:00 GMT');
    }

    public function add_no_cache_headers($headers) {
        if (!$this->is_psc_shortcode_page()) {
            return $headers;
        }

        $headers['Cache-Control'] = 'no-store, no-cache, must-revalidate, max-age=0';
        $headers['Pragma'] = 'no-cache';
        $headers['Expires'] = 'Wed, 11 Jan 1984 05:00:00 GMT';
        return $headers;
    }

    private function is_psc_shortcode_page() {
        if (is_admin() || !is_singular()) {
            return false;
        }

        $post = get_post();
        if (!$post || empty($post->post_content)) {
            return false;
        }

        return has_shortcode($post->post_content, 'psc_catalog')
            || has_shortcode($post->post_content, 'psc_cart')
            || has_shortcode($post->post_content, 'psc_redeem');
    }
}

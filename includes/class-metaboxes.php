<?php
if (!defined('ABSPATH')) exit;

/**
 * Admin Metaboxes for PSC Prizes and Catalogs
 */
class PSC_Metaboxes {

    public function __construct() {
        add_action('add_meta_boxes', [$this, 'register_prize_metaboxes']);
        add_action('save_post_psc_prize', [$this, 'save_prize_meta'], 10, 2);

        add_action('add_meta_boxes', [$this, 'register_catalog_metaboxes']);
        add_action('save_post_psc_catalog', [$this, 'save_catalog_meta'], 10, 2);
    }

    /* -------------------------------------------------------------------------
     * PRIZE METABOXES
     * ---------------------------------------------------------------------- */

    public function register_prize_metaboxes() {
        add_meta_box(
            'psc_prize_details',
            __('Prize Details', 'prize-catalog-suite'),
            [$this, 'render_prize_details'],
            'psc_prize',
            'normal',
            'high'
        );

        add_meta_box(
            'psc_prize_catalog',
            __('Catalog Assignment', 'prize-catalog-suite'),
            [$this, 'render_prize_catalog'],
            'psc_prize',
            'side',
            'default'
        );

        add_meta_box(
            'psc_prize_variations',
            __('Variations', 'prize-catalog-suite'),
            [$this, 'render_prize_variations'],
            'psc_prize',
            'side',
            'default'
        );
    }

    public function render_prize_details($post) {
        wp_nonce_field('psc_prize_meta', 'psc_prize_meta_nonce');

        $value = get_post_meta($post->ID, 'psc_value', true);
        $desc  = get_post_meta($post->ID, 'psc_desc', true);
        $is_firearm = (bool) get_post_meta($post->ID, 'psc_is_firearm', true);
        $value_attr = ($value !== '' && $value !== null) ? esc_attr($value) : '';

        echo '<p><label for="psc_value"><strong>' .
                esc_html__('Prize Value (USD)', 'prize-catalog-suite') .
             '</strong></label><br />';
        echo '<input type="number" step="0.01" min="0" style="width:160px" id="psc_value" name="psc_value" value="' . $value_attr . '" />';
        echo '</p>';

        echo '<p><label for="psc_is_firearm">';
        echo '<input type="checkbox" id="psc_is_firearm" name="psc_is_firearm" value="1" ' . checked($is_firearm, true, false) . ' /> ';
        echo '<strong>' . esc_html__('Firearm/Large Prize', 'prize-catalog-suite') . '</strong>';
        echo '</label></p>';
        echo '<p class="description">' .
                esc_html__('When selected, checkout will show full contact/address fields for this prize.', 'prize-catalog-suite') .
             '</p>';

        echo '<p><strong>' . esc_html__('Prize Description', 'prize-catalog-suite') . '</strong></p>';

        $editor_settings = [
            'textarea_name' => 'psc_desc',
            'textarea_rows' => 10,
            'media_buttons' => false,
            'teeny'         => false,
            'quicktags'     => true,
            'wpautop'       => true,
        ];
        wp_editor($desc, 'psc_desc_editor', $editor_settings);

        echo '<p class="description">' .
                esc_html__('Use lists, paragraphs, and basic formatting. HTML is sanitized safely on save.', 'prize-catalog-suite') .
             '</p>';
    }

    public function render_prize_catalog($post) {
        $current_catalog = (int) get_post_meta($post->ID, 'psc_catalog_id', true);

        $catalogs = get_posts([
            'post_type'   => 'psc_catalog',
            'numberposts' => -1,
            'post_status' => 'publish',
            'orderby'     => 'title',
            'order'       => 'ASC',
            'fields'      => 'all',
        ]);

        echo '<p><label for="psc_catalog_id"><strong>' .
                esc_html__('Catalog', 'prize-catalog-suite') .
             '</strong></label><br />';
        echo '<select id="psc_catalog_id" name="psc_catalog_id" style="width:100%">';
        echo '<option value="0">' . esc_html__('— Select —', 'prize-catalog-suite') . '</option>';

        foreach ($catalogs as $c) {
            echo '<option value="' . esc_attr($c->ID) . '" ' . selected($current_catalog, $c->ID, false) . '>' .
                    esc_html($c->post_title) .
                 '</option>';
        }

        echo '</select></p>';
        echo '<p class="description">' .
                esc_html__('Assign this prize to a single catalog.', 'prize-catalog-suite') .
             '</p>';
    }

    public function render_prize_variations($post) {
        wp_nonce_field('psc_prize_meta', 'psc_prize_meta_nonce');

        $variations = get_post_meta($post->ID, 'psc_variations', true);
        if (!is_array($variations)) $variations = [];
        $value = implode("\n", $variations);

        echo '<p><label for="psc_variations"><strong>' .
                esc_html__('Available Variations', 'prize-catalog-suite') .
             '</strong></label></p>';
        echo '<textarea id="psc_variations" name="psc_variations" rows="6" style="width:100%;">' .
             esc_textarea($value) .
             '</textarea>';
        echo '<p class="description">' .
                esc_html__('Enter one variation per line (e.g., "Red", "Large", "Size 10"). Leave blank if no variations needed.', 'prize-catalog-suite') .
             '</p>';
    }

    public function save_prize_meta($post_id, $post) {
        if (!isset($_POST['psc_prize_meta_nonce']) || !wp_verify_nonce($_POST['psc_prize_meta_nonce'], 'psc_prize_meta')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (is_int(wp_is_post_revision($post_id))) return;
        if ($post->post_type !== 'psc_prize') return;
        if (!current_user_can('edit_post', $post_id)) return;

        if (isset($_POST['psc_value'])) {
            $val = wp_unslash($_POST['psc_value']);
            $clean_value = ($val === '' || $val === null) ? '' : (float) $val;
            update_post_meta($post_id, 'psc_value', $clean_value);
        }

        update_post_meta($post_id, 'psc_is_firearm', isset($_POST['psc_is_firearm']) ? 1 : 0);

        if (isset($_POST['psc_desc'])) {
            $desc_raw = wp_unslash($_POST['psc_desc']);
            $allowed  = wp_kses_allowed_html('post');
            $desc     = wp_kses($desc_raw, $allowed);
            update_post_meta($post_id, 'psc_desc', $desc);
        }

        if (isset($_POST['psc_catalog_id'])) {
            update_post_meta($post_id, 'psc_catalog_id', (int) $_POST['psc_catalog_id']);
        }

        if (isset($_POST['psc_variations'])) {
            $raw = wp_unslash($_POST['psc_variations']);
            $lines = array_filter(array_map('trim', explode("\n", $raw)));
            update_post_meta($post_id, 'psc_variations', $lines);
        }
    }

    /* -------------------------------------------------------------------------
     * CATALOG METABOXES
     * ---------------------------------------------------------------------- */

    public function register_catalog_metaboxes() {
        add_meta_box(
            'psc_catalog_branches',
            __('Branch Locations', 'prize-catalog-suite'),
            [$this, 'render_catalog_branches'],
            'psc_catalog',
            'normal',
            'high'
        );

        add_meta_box(
            'psc_catalog_limits',
            __('Order Limits', 'prize-catalog-suite'),
            [$this, 'render_catalog_limits'],
            'psc_catalog',
            'side',
            'default'
        );
    }

    public function render_catalog_branches($post) {
        wp_nonce_field('psc_catalog_meta', 'psc_catalog_meta_nonce');

        $branches = get_post_meta($post->ID, 'psc_branch_locations', true);
        if (!is_array($branches)) $branches = [];
        $value = implode("\n", $branches);

        echo '<p><label for="psc_branch_locations"><strong>' .
                esc_html__('Available Branch Locations', 'prize-catalog-suite') .
             '</strong></label></p>';
        echo '<textarea id="psc_branch_locations" name="psc_branch_locations" rows="6" style="width:100%;">' .
             esc_textarea($value) .
             '</textarea>';
        echo '<p class="description">' .
                esc_html__('Enter one branch location per line. These will appear as a dropdown during checkout for this catalog.', 'prize-catalog-suite') .
             '</p>';
    }

    public function render_catalog_limits($post) {
        $max_items = (int) get_post_meta($post->ID, 'psc_max_items_per_order', true);
        $hide_shipping = (bool) get_post_meta($post->ID, 'psc_hide_shipping_info', true);
        $account_executive_email = (string) get_post_meta($post->ID, 'psc_account_executive_email', true);

        echo '<p><label for="psc_max_items_per_order"><strong>' .
                esc_html__('Maximum Items Per Order', 'prize-catalog-suite') .
             '</strong></label><br />';
        echo '<input type="number" id="psc_max_items_per_order" name="psc_max_items_per_order" value="' . esc_attr($max_items) . '" min="0" step="1" style="width:80px;" />';
        echo '</p>';
        echo '<p class="description">' .
                esc_html__('Maximum total items a customer may order from this catalog. Set to 0 for unlimited.', 'prize-catalog-suite') .
             '</p>';

        echo '<hr />';
        echo '<p><label for="psc_hide_shipping_info">';
        echo '<input type="checkbox" id="psc_hide_shipping_info" name="psc_hide_shipping_info" value="1" ' . checked($hide_shipping, true, false) . ' /> ';
        echo '<strong>' . esc_html__('Hide Contact Information', 'prize-catalog-suite') . '</strong>';
        echo '</label></p>';
        echo '<p class="description">' .
                esc_html__('Hide full contact/address fields during checkout for this catalog unless the order includes a firearm prize.', 'prize-catalog-suite') .
             '</p>';

        echo '<hr />';
        echo '<p><label for="psc_account_executive_email"><strong>' .
                esc_html__('Account Executive Email', 'prize-catalog-suite') .
             '</strong></label><br />';
        echo '<input type="email" id="psc_account_executive_email" name="psc_account_executive_email" value="' . esc_attr($account_executive_email) . '" style="width:100%;" />';
        echo '</p>';
        echo '<p class="description">' .
                esc_html__('Receives an order email with packing slip details when an order is placed for this catalog.', 'prize-catalog-suite') .
             '</p>';
    }

    public function save_catalog_meta($post_id, $post) {
        if (!isset($_POST['psc_catalog_meta_nonce']) || !wp_verify_nonce($_POST['psc_catalog_meta_nonce'], 'psc_catalog_meta')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (is_int(wp_is_post_revision($post_id))) return;
        if ($post->post_type !== 'psc_catalog') return;
        if (!current_user_can('edit_post', $post_id)) return;

        if (isset($_POST['psc_branch_locations'])) {
            $raw = wp_unslash($_POST['psc_branch_locations']);
            $lines = array_filter(array_map('trim', explode("\n", $raw)));
            update_post_meta($post_id, 'psc_branch_locations', $lines);
        }

        if (isset($_POST['psc_max_items_per_order'])) {
            $max = (int) $_POST['psc_max_items_per_order'];
            update_post_meta($post_id, 'psc_max_items_per_order', max(0, $max));
        }

        update_post_meta($post_id, 'psc_hide_shipping_info', isset($_POST['psc_hide_shipping_info']) ? 1 : 0);
        update_post_meta($post_id, 'psc_account_executive_email', isset($_POST['psc_account_executive_email']) ? sanitize_email($_POST['psc_account_executive_email']) : '');
    }
}

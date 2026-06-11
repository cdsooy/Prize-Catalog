<?php
if (!defined('ABSPATH')) exit;

/**
 * Shortcodes:
 *  - [psc_catalog]
 *  - [psc_cart]
 *  - [psc_redeem]
 */
class PSC_Shortcodes {

    public function __construct() {
        add_shortcode('psc_catalog',  [$this, 'sc_catalog']);
        add_shortcode('psc_cart',     [$this, 'sc_cart']);
        add_shortcode('psc_redeem',   [$this, 'sc_redeem']);
    }

    /**
     * [psc_catalog id="123" columns="3" per_page="-1" layout="grid"
     *              order="asc|desc" orderby="title|value"]
     */
    public function sc_catalog($atts) {
        $atts = shortcode_atts([
            'id'       => '',
            'columns'  => 3,
            'per_page' => -1,
            'layout'   => 'grid',
            'order'    => 'asc',
            'orderby'  => 'title',
        ], $atts, 'psc_catalog');

        $catalog_id = intval($atts['id']);
        $columns    = max(1, intval($atts['columns']));
        $per_page   = (strtolower((string) $atts['per_page']) === 'all') ? -1 : intval($atts['per_page']);
        if ($per_page === 0 || $per_page < -1) {
            $per_page = -1;
        }
        $layout     = sanitize_key($atts['layout']);

        $order = (strtolower($atts['order']) === 'desc') ? 'DESC' : 'ASC';

        $orderby = strtolower($atts['orderby']);
        $valid   = ['title', 'value'];
        if (!in_array($orderby, $valid, true)) {
            $orderby = 'title';
        }

        if (!$catalog_id) {
            return '<div class="psc-error">' .
                esc_html__('Catalog not specified.', 'prize-catalog-suite') .
                '</div>';
        }

        $args = [
            'post_type'      => 'psc_prize',
            'posts_per_page' => $per_page,
            'meta_query'     => [
                [
                    'key'     => 'psc_catalog_id',
                    'value'   => $catalog_id,
                    'compare' => '=',
                ],
            ],
        ];

        if ($orderby === 'value') {
            $args['meta_key'] = 'psc_value';
            $args['orderby']  = 'meta_value_num';
            $args['order']    = $order;
        } else {
            $args['orderby'] = 'title';
            $args['order']   = $order;
        }

        $q = new WP_Query($args);

        ob_start();

        echo '<div class="psc-catalog psc-layout-' . esc_attr($layout) .
             ' columns-' . $columns . '">';

        if ($q->have_posts()) {
            while ($q->have_posts()) {
                $q->the_post();

                $pid   = get_the_ID();
                $value = get_post_meta($pid, 'psc_value', true);
                $desc  = get_post_meta($pid, 'psc_desc', true);
                $variations = get_post_meta($pid, 'psc_variations', true);

                if (empty($desc)) {
                    $excerpt = has_excerpt($pid) ? get_the_excerpt($pid) : '';
                    if (!empty($excerpt)) {
                        $desc = $excerpt;
                    } else {
                        $raw  = get_post_field('post_content', $pid);
                        $desc = wp_trim_words(wp_strip_all_tags($raw), 30);
                    }
                }

                echo '<div class="psc-prize">';

                echo '<div class="psc-thumb">' .
                        get_the_post_thumbnail($pid, 'psc_prize_600') .
                     '</div>';

                echo '<h3 class="psc-title">' . esc_html(get_the_title()) . '</h3>';

                echo '<div class="psc-desc">' . (!empty($desc) ? apply_filters('the_content', $desc) : '') . '</div>';

                if ($value !== '' && $value !== null) {
                    echo '<div class="psc-value">$' .
                        esc_html(number_format((float)$value, 2)) .
                        '</div>';
                } else {
                    echo '<div class="psc-value psc-value-empty"></div>';
                }

                // Variation dropdown if variations exist
                echo '<div class="psc-variation' . (empty($variations) || !is_array($variations) ? ' psc-variation-empty' : '') . '">';
                if (!empty($variations) && is_array($variations)) {
                    $variation_count = count($variations);
                    echo '<select name="psc_variation_' . esc_attr($pid) . '" class="psc-variation-select" data-prize-id="' . esc_attr($pid) . '">';
                    echo '<option value="">' . esc_html__('— Select Option —', 'prize-catalog-suite') . '</option>';
                    foreach ($variations as $var) {
                        echo '<option value="' . esc_attr($var) . '" ' . selected($variation_count, 1, false) . '>' . esc_html($var) . '</option>';
                    }
                    echo '</select>';
                }
                echo '</div>';

                echo '<div class="psc-add">
                        <button class="psc-add-to-cart" data-id="' . esc_attr($pid) . '">' .
                        esc_html__('Add to Cart', 'prize-catalog-suite') .
                        '</button>
                      </div>';

                echo '</div>';
            }

            wp_reset_postdata();
        } else {
            echo '<p>' .
                esc_html__('No prizes found in this catalog.', 'prize-catalog-suite') .
                '</p>';
        }

        echo '</div>';

        return ob_get_clean();
    }

    /**
     * [psc_cart]
     */
    public function sc_cart() {
        ob_start();

        echo '<div class="psc-cart" data-nonce="' .
            esc_attr(wp_create_nonce('psc_front_nonce')) . '">';

        echo '<h3>' . esc_html__('Your Cart', 'prize-catalog-suite') . '</h3>';
        echo '<div class="psc-cart-items"></div>';
        echo '<div class="psc-wallet"></div>';

        echo '<form class="psc-checkout">';
        echo '<div class="psc-shipping-fields" style="display:none;">';
        echo '<h4>' . esc_html__('Contact Information', 'prize-catalog-suite') . '</h4>';
        echo '<div class="psc-firearm-contact-note" style="display:none;">';
        echo '<p>' . esc_html__('One or more items in your cart require additional information:', 'prize-catalog-suite') . '</p>';
        echo '<p><strong>' . esc_html__('Firearms', 'prize-catalog-suite') . '</strong>' .
             esc_html__(' - will ship to a FFL approved dealer. Please provide your legal name and home address below. We will notify you when ready for pick up.', 'prize-catalog-suite') .
             '</p>';
        echo '<p><strong>' . esc_html__('Large items', 'prize-catalog-suite') . '</strong>' .
             esc_html__(' - will ship direct. Please provide the address where you would like this item shipped (please note - may be delivered on a pallet).', 'prize-catalog-suite') .
             '</p>';
        echo '</div>';

        $fields = [
            ['name','Full Name','text'],
            ['email','Email','email'],
            ['phone','Phone','text'],
            ['address1','Address line 1','text'],
            ['address2','Address line 2','text'],
            ['city','City','text'],
            ['state','State/Region','text'],
            ['postal_code','Postal Code','text'],
            ['country','Country','text'],
        ];

        foreach ($fields as $f) {
            [$key, $label, $type] = $f;

            $placeholder = esc_attr__($label, 'prize-catalog-suite');
            $extra = ($key === 'country') ? ' value="US"' : '';
            $req   = in_array($key, [
                'name','email','address1','city','state','postal_code','country'
            ], true) ? ' required' : '';

            echo '<input type="' . esc_attr($type) . '" name="' . esc_attr($key) .
                 '" placeholder="' . $placeholder . '"' . $extra . $req . ' />';
        }

        echo '</div>';

        echo '<div class="psc-contact-fields" style="display:none;">';
        echo '<h4>' . esc_html__('Contact Information', 'prize-catalog-suite') . '</h4>';
        $contact_fields = [
            ['name','Full Name','text', true],
            ['company_name','Company Name','text', false],
            ['email','Email','email', true],
            ['phone','Phone','text', false],
        ];
        foreach ($contact_fields as $f) {
            [$key, $label, $type, $required] = $f;
            echo '<input type="' . esc_attr($type) . '" name="' . esc_attr($key) .
                 '" placeholder="' . esc_attr__($label, 'prize-catalog-suite') . '"' .
                 ($required ? ' required' : '') . ' disabled />';
        }
        echo '</div>';

        echo '<div class="psc-branch-fields" style="display:none;">';
        echo '<select name="preferred_branch" required class="psc-branch-select">';
        echo '<option value="">' . esc_html__('— Select Preferred Branch —', 'prize-catalog-suite') . '</option>';
        echo '</select>';
        echo '</div>';

        echo '<button type="submit" class="psc-place-order" style="display:none;">' .
            esc_html__('Place Order', 'prize-catalog-suite') .
            '</button>';

        echo '</form></div>';

        return ob_get_clean();
    }

    /**
     * [psc_redeem]
     */
    public function sc_redeem() {
        ob_start();

        echo '<form class="psc-redeem-form">';
        echo '<input type="text" name="code" placeholder="' .
            esc_attr__('Enter redemption code', 'prize-catalog-suite') .
            '" required />';
        echo '<button type="submit">' .
            esc_html__('Apply Code', 'prize-catalog-suite') .
            '</button>';
        echo '</form>';

        echo '<div class="psc-redeem-status"></div>';

        return ob_get_clean();
    }
}

<?php
if (!defined('ABSPATH')) exit;

/**
 * AJAX endpoints used by the front end.
 */
class PSC_Ajax {

    public function __construct() {
        add_action('wp_ajax_psc_add_to_cart',        [$this, 'add_to_cart']);
        add_action('wp_ajax_nopriv_psc_add_to_cart', [$this, 'add_to_cart']);

        add_action('wp_ajax_psc_remove_from_cart',        [$this, 'remove_from_cart']);
        add_action('wp_ajax_nopriv_psc_remove_from_cart', [$this, 'remove_from_cart']);

        add_action('wp_ajax_psc_sync_cart',        [$this, 'sync_cart']);
        add_action('wp_ajax_nopriv_psc_sync_cart', [$this, 'sync_cart']);

        add_action('wp_ajax_psc_redeem_code',        [$this, 'redeem_code']);
        add_action('wp_ajax_nopriv_psc_redeem_code', [$this, 'redeem_code']);

        add_action('wp_ajax_psc_place_order',        [$this, 'place_order']);
        add_action('wp_ajax_nopriv_psc_place_order', [$this, 'place_order']);
    }

    public function add_to_cart() {
        check_ajax_referer('psc_front_nonce', 'nonce');

        $pid = isset($_POST['prize_id']) ? intval($_POST['prize_id']) : 0;
        $variation = isset($_POST['variation']) ? sanitize_text_field($_POST['variation']) : '';

        if (!$pid || get_post_type($pid) !== 'psc_prize') {
            wp_send_json_error(['message' => __('Invalid prize', 'prize-catalog-suite')]);
        }

        $value         = (float) get_post_meta($pid, 'psc_value', true);
        $prize_catalog = (int)   get_post_meta($pid, 'psc_catalog_id', true);
        $title         = get_the_title($pid);
        $is_firearm    = (bool) get_post_meta($pid, 'psc_is_firearm', true);

        // Validate variation if prize has variations
        $prize_variations = get_post_meta($pid, 'psc_variations', true);
        if (!empty($prize_variations) && is_array($prize_variations)) {
            if (!$variation || !in_array($variation, $prize_variations, true)) {
                wp_send_json_error(['message' => __('Please select a valid option.', 'prize-catalog-suite')]);
            }
        }

        $wallet = PSC_Cart::get_wallet();
        if (!empty($wallet['catalog_id']) && $prize_catalog !== (int) $wallet['catalog_id']) {
            wp_send_json_error(['message' => __('This prize is not available for your catalog code.', 'prize-catalog-suite')]);
        }

        $cart  = PSC_Cart::get_cart();

        $max_items = (int) get_post_meta($prize_catalog, 'psc_max_items_per_order', true);
        if ($max_items > 0) {
            $current_total = array_sum(array_column($cart, 'qty'));
            if ($current_total >= $max_items) {
                wp_send_json_error(['message' => sprintf(
                    __('This catalog limits orders to %d item(s) total.', 'prize-catalog-suite'),
                    $max_items
                )]);
            }
        }

        $found = false;
        foreach ($cart as &$item) {
            if ((int) $item['id'] === $pid && ($item['variation'] ?? '') === $variation) {
                $item['qty'] = (int) $item['qty'] + 1;
                $item['firearm'] = $is_firearm ? 1 : 0;
                $found = true;
                break;
            }
        }
        if (!$found) {
            $cart[] = [
                'id'         => $pid,
                'qty'        => 1,
                'value'      => $value,
                'catalog_id' => $prize_catalog,
                'title'      => $title,
                'variation'  => $variation,
                'firearm'    => $is_firearm ? 1 : 0,
            ];
        }

        PSC_Cart::set_cart($cart);
        wp_send_json_success(['cart' => $cart]);
    }

    public function remove_from_cart() {
        check_ajax_referer('psc_front_nonce', 'nonce');

        $pid  = isset($_POST['prize_id']) ? intval($_POST['prize_id']) : 0;
        $variation = isset($_POST['variation']) ? sanitize_text_field($_POST['variation']) : '';

        $cart = array_values(array_filter(PSC_Cart::get_cart(), function ($i) use ($pid, $variation) {
            return !((int) ($i['id'] ?? 0) === $pid && ($i['variation'] ?? '') === $variation);
        }));

        PSC_Cart::set_cart($cart);
        wp_send_json_success(['cart' => $cart]);
    }

    public function sync_cart() {
        check_ajax_referer('psc_front_nonce', 'nonce');

        $raw  = isset($_POST['cart']) ? wp_unslash($_POST['cart']) : '[]';
        $cart = json_decode($raw, true);
        if (!is_array($cart)) $cart = [];

        $clean = [];
        foreach ($cart as $item) {
            $pid = isset($item['id']) ? (int) $item['id'] : 0;
            if ($pid && get_post_type($pid) === 'psc_prize') {
                $qty        = max(1, (int) ($item['qty'] ?? 1));
                $value      = (float) get_post_meta($pid, 'psc_value', true);
                $catalog_id = (int)   get_post_meta($pid, 'psc_catalog_id', true);
                $title      = get_the_title($pid);
                $variation  = isset($item['variation']) ? sanitize_text_field($item['variation']) : '';
                $is_firearm = (bool) get_post_meta($pid, 'psc_is_firearm', true);

                $clean[] = [
                    'id'         => $pid,
                    'qty'        => $qty,
                    'value'      => $value,
                    'catalog_id' => $catalog_id,
                    'title'      => $title,
                    'variation'  => $variation,
                    'firearm'    => $is_firearm ? 1 : 0,
                ];
            }
        }

        PSC_Cart::set_cart($clean);
        wp_send_json_success(['cart' => $clean]);
    }

    public function redeem_code() {
        check_ajax_referer('psc_front_nonce', 'nonce');

        global $wpdb;
        $codes_tbl = $wpdb->prefix . 'psc_codes';

        $code = isset($_POST['code']) ? sanitize_text_field($_POST['code']) : '';
        if (!$code) {
            wp_send_json_error(['message' => __('No code provided', 'prize-catalog-suite')]);
        }

        $key   = 'psc_try_' . md5($_SERVER['REMOTE_ADDR'] ?? '');
        $tries = (int) get_transient($key);
        if ($tries > 20) {
            wp_send_json_error(['message' => __('Too many attempts. Try later.', 'prize-catalog-suite')]);
        }
        set_transient($key, $tries + 1, MINUTE_IN_SECONDS * 10);

        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $codes_tbl WHERE code=%s", $code));
        if (!$row) {
            wp_send_json_error(['message' => __('Invalid code', 'prize-catalog-suite')]);
        }
        if ($row->status !== 'unused') {
            wp_send_json_error(['message' => __('Code already used or void', 'prize-catalog-suite')]);
        }
        if (!(int) $row->catalog_id) {
            wp_send_json_error(['message' => __('This code is not linked to a catalog.', 'prize-catalog-suite')]);
        }

        $branches = get_post_meta((int) $row->catalog_id, 'psc_branch_locations', true);
        if (!is_array($branches)) $branches = [];

        $max_items = (int) get_post_meta((int) $row->catalog_id, 'psc_max_items_per_order', true);
        $hide_shipping = (bool) get_post_meta((int) $row->catalog_id, 'psc_hide_shipping_info', true);

        $assigned_name = (string) $row->assigned_name;
        if ($assigned_name === '') {
            $assigned_name = trim(($row->first_name ?? '') . ' ' . ($row->last_name ?? ''));
        }

        $wallet = [
            'code_id'    => (int) $row->id,
            'code'       => $row->code,
            'balance'    => (float) $row->dollars_earned,
            'catalog_id' => (int) $row->catalog_id,
            'branches'   => $branches,
            'max_items'  => $max_items,
            'hide_shipping' => $hide_shipping,
            'assigned'   => [
                'name'             => $assigned_name,
                'company_name'     => $row->company_name ?? '',
                'email'            => $row->email,
                'phone'            => $row->phone,
                'address1'         => $row->address1,
                'address2'         => $row->address2,
                'city'             => $row->city,
                'state'            => $row->state,
                'postal_code'      => $row->postal_code,
                'country'          => $row->country,
                'preferred_branch' => $row->preferred_branch,
            ],
        ];

        PSC_Cart::set_wallet($wallet);

        wp_send_json_success([
            'wallet'  => $wallet,
            'message' => __('Code applied', 'prize-catalog-suite'),
        ]);
    }

    public function place_order() {
        check_ajax_referer('psc_front_nonce', 'nonce');

        global $wpdb;

        $items_tbl = $wpdb->prefix . 'psc_order_items';
        $codes_tbl = $wpdb->prefix . 'psc_codes';
        $logs_tbl  = $wpdb->prefix . 'psc_code_logs';

        $cart = PSC_Cart::get_cart();
        if (empty($cart)) {
            wp_send_json_error(['message' => __('Cart is empty', 'prize-catalog-suite')]);
        }

        $wallet = PSC_Cart::get_wallet();
        if (empty($wallet) || empty($wallet['code_id'])) {
            wp_send_json_error(['message' => __('No redemption code applied', 'prize-catalog-suite')]);
        }

        $total = 0.0;
        $has_firearm = false;
        foreach ($cart as $it) {
            $pid          = (int) $it['id'];
            $qty          = (int) $it['qty'];
            $value        = (float) get_post_meta($pid, 'psc_value', true);
            $prize_cat_id = (int)   get_post_meta($pid, 'psc_catalog_id', true);
            $is_firearm   = (bool) get_post_meta($pid, 'psc_is_firearm', true);

            if ($prize_cat_id !== (int) $wallet['catalog_id']) {
                wp_send_json_error(['message' => __('Cart contains items from a different catalog.', 'prize-catalog-suite')]);
            }
            if ($is_firearm) {
                $has_firearm = true;
            }
            $total += ($value * $qty);
        }

        if ($total > (float) $wallet['balance']) {
            wp_send_json_error(['message' => __('Total exceeds available balance', 'prize-catalog-suite')]);
        }

        $max_items = (int) get_post_meta((int) $wallet['catalog_id'], 'psc_max_items_per_order', true);
        if ($max_items > 0) {
            $total_items = array_sum(array_column($cart, 'qty'));
            if ($total_items > $max_items) {
                wp_send_json_error(['message' => sprintf(
                    __('This catalog limits orders to %d item(s). Your cart has %d.', 'prize-catalog-suite'),
                    $max_items,
                    $total_items
                )]);
            }
        }

        $order_id = wp_insert_post([
            'post_type'   => 'psc_order',
            'post_status' => 'publish',
            'post_title'  => 'Order ' . current_time('Y-m-d H:i:s'),
        ]);

        $assigned = is_array($wallet['assigned'] ?? null) ? $wallet['assigned'] : [];
        $catalog_hide_shipping = (bool) get_post_meta((int) $wallet['catalog_id'], 'psc_hide_shipping_info', true);
        $hide_shipping = $catalog_hide_shipping && !$has_firearm;
        $contact_fields = ['name','company_name','email','phone'];
        foreach ($contact_fields as $f) {
            $value = isset($_POST[$f])
                ? wp_unslash($_POST[$f])
                : ($assigned[$f] ?? '');

            $value = ($f === 'email') ? sanitize_email($value) : sanitize_text_field($value);
            update_post_meta($order_id, 'psc_' . $f, $value);
        }

        foreach (['name','email','phone','address1','address2','city','state','postal_code','country'] as $f) {
            if (in_array($f, $contact_fields, true)) {
                continue;
            }

            $value = $hide_shipping ? '' : (isset($_POST[$f]) ? wp_unslash($_POST[$f]) : ($assigned[$f] ?? ''));

            $value = ($f === 'email') ? sanitize_email($value) : sanitize_text_field($value);
            update_post_meta($order_id, 'psc_' . $f, $value);
        }

        $preferred_branch = isset($_POST['preferred_branch']) ? sanitize_text_field($_POST['preferred_branch']) : '';
        update_post_meta($order_id, 'psc_preferred_branch', $preferred_branch);
        update_post_meta($order_id, 'psc_hide_shipping_info', $hide_shipping ? 1 : 0);
        update_post_meta($order_id, 'psc_has_firearm', $has_firearm ? 1 : 0);

        update_post_meta($order_id, 'psc_total',       $total);
        update_post_meta($order_id, 'psc_code_id',     (int) $wallet['code_id']);
        update_post_meta($order_id, 'psc_code',        sanitize_text_field($wallet['code']));
        update_post_meta($order_id, 'psc_catalog_id',  (int) $wallet['catalog_id']);

        $insert_errors = [];
        foreach ($cart as $it) {
            $pid   = (int) $it['id'];
            $qty   = (int) $it['qty'];
            $value = (float) get_post_meta($pid, 'psc_value', true);
            $variation = isset($it['variation']) ? sanitize_text_field($it['variation']) : '';

            $ok = $wpdb->insert($items_tbl, [
                'order_id'   => $order_id,
                'prize_id'   => $pid,
                'qty'        => $qty,
                'unit_value' => $value,
                'line_total' => $qty * $value,
                'variation'  => $variation,
                'meta'       => wp_json_encode(['variation' => $variation]),
            ]);

            if ($ok === false) {
                $insert_errors[] = 'Item ' . $pid . ' failed: ' . ($wpdb->last_error ?: 'unknown error');
            }
        }

        if (!empty($insert_errors)) {
            error_log('PSC place_order insert errors: ' . print_r($insert_errors, true));
        }

        $wpdb->update(
            $codes_tbl,
            [
                'status'     => 'used',
                'used_at'    => current_time('mysql'),
                'updated_at' => current_time('mysql'),
            ],
            ['id' => (int) $wallet['code_id']]
        );

        $user = wp_get_current_user();
        $wpdb->insert($logs_tbl, [
            'code_id'    => (int) $wallet['code_id'],
            'action'     => 'redeemed',
            'actor_id'   => $user ? (int) $user->ID : null,
            'actor_name' => $user && $user->exists() ? $user->user_login : 'guest',
            'note'       => 'Order ID ' . $order_id . ' total $' . number_format($total, 2),
            'created_at' => current_time('mysql'),
        ]);

        $this->send_account_executive_email($order_id);
        $this->clear_order_page_cache((int) $wallet['catalog_id'], $order_id);

        PSC_Cart::clear_cart();
        PSC_Cart::clear_wallet();

        wp_send_json_success([
            'order_id' => $order_id,
            'message'  => __('Order placed', 'prize-catalog-suite'),
            'reset'    => true,
        ]);
    }

    private function clear_order_page_cache($catalog_id, $order_id) {
        clean_post_cache($order_id);
        if ($catalog_id) {
            clean_post_cache($catalog_id);
        }

        if (function_exists('wp_cache_flush')) {
            wp_cache_flush();
        }
        if (function_exists('rocket_clean_domain')) {
            rocket_clean_domain();
        }
        if (function_exists('w3tc_flush_all')) {
            w3tc_flush_all();
        }
        if (function_exists('wp_cache_clear_cache')) {
            wp_cache_clear_cache();
        }
        if (function_exists('sg_cachepress_purge_cache')) {
            sg_cachepress_purge_cache();
        }
        if (class_exists('LiteSpeed_Cache_API') && method_exists('LiteSpeed_Cache_API', 'purge_all')) {
            LiteSpeed_Cache_API::purge_all();
        }
        if (class_exists('autoptimizeCache') && method_exists('autoptimizeCache', 'clearall')) {
            autoptimizeCache::clearall();
        }

        do_action('psc_order_submitted_clear_cache', $catalog_id, $order_id);
    }

    private function send_account_executive_email($order_id) {
        $catalog_id = (int) get_post_meta($order_id, 'psc_catalog_id', true);
        if (!$catalog_id) {
            return;
        }

        $to = sanitize_email(get_post_meta($catalog_id, 'psc_account_executive_email', true));
        if (!$to || !is_email($to)) {
            return;
        }

        $catalog_name = get_the_title($catalog_id);
        if (!$catalog_name) {
            $catalog_name = __('Catalog', 'prize-catalog-suite');
        }

        $meta = [];
        foreach (['name','company_name','email','phone','address1','address2','city','state','postal_code','country','preferred_branch'] as $f) {
            $meta[$f] = (string) get_post_meta($order_id, 'psc_' . $f, true);
        }

        $total = (float) get_post_meta($order_id, 'psc_total', true);
        $code = (string) get_post_meta($order_id, 'psc_code', true);
        $hide_shipping = (bool) get_post_meta($order_id, 'psc_hide_shipping_info', true);

        global $wpdb;
        $items_tbl = $wpdb->prefix . 'psc_order_items';
        $items = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$items_tbl} WHERE order_id=%d", $order_id));

        $subject = sprintf(
            __('New %s Order #%d', 'prize-catalog-suite'),
            $catalog_name,
            $order_id
        );

        ob_start();
        ?>
        <div style="font-family:Arial,sans-serif;color:#111;line-height:1.4;">
            <h2><?php echo esc_html(sprintf(__('New Order #%d', 'prize-catalog-suite'), $order_id)); ?></h2>
            <p><strong><?php esc_html_e('Catalog:', 'prize-catalog-suite'); ?></strong> <?php echo esc_html($catalog_name); ?></p>
            <p><strong><?php esc_html_e('Redemption Code:', 'prize-catalog-suite'); ?></strong> <code><?php echo esc_html($code); ?></code></p>
            <p><strong><?php esc_html_e('Order Total:', 'prize-catalog-suite'); ?></strong> $<?php echo esc_html(number_format($total, 2)); ?></p>

            <h3><?php esc_html_e('Contact Information', 'prize-catalog-suite'); ?></h3>
            <table cellpadding="6" cellspacing="0" border="0" style="border-collapse:collapse;">
                <tr><th align="left"><?php esc_html_e('Name', 'prize-catalog-suite'); ?></th><td><?php echo esc_html($meta['name']); ?></td></tr>
                <?php if ($meta['company_name']) : ?>
                    <tr><th align="left"><?php esc_html_e('Company', 'prize-catalog-suite'); ?></th><td><?php echo esc_html($meta['company_name']); ?></td></tr>
                <?php endif; ?>
                <tr><th align="left"><?php esc_html_e('Email', 'prize-catalog-suite'); ?></th><td><?php echo esc_html($meta['email']); ?></td></tr>
                <tr><th align="left"><?php esc_html_e('Phone', 'prize-catalog-suite'); ?></th><td><?php echo esc_html($meta['phone']); ?></td></tr>
                <?php if (!$hide_shipping) : ?>
                    <tr><th align="left"><?php esc_html_e('Address', 'prize-catalog-suite'); ?></th><td>
                        <?php echo esc_html($meta['address1']); ?><br>
                        <?php if ($meta['address2']) echo esc_html($meta['address2']) . '<br>'; ?>
                        <?php echo esc_html(trim($meta['city'] . ', ' . $meta['state'] . ' ' . $meta['postal_code'], " ,")); ?><br>
                        <?php echo esc_html($meta['country']); ?>
                    </td></tr>
                <?php endif; ?>
                <?php if ($meta['preferred_branch']) : ?>
                    <tr><th align="left"><?php esc_html_e('Preferred Branch', 'prize-catalog-suite'); ?></th><td><?php echo esc_html($meta['preferred_branch']); ?></td></tr>
                <?php endif; ?>
            </table>

            <h3><?php esc_html_e('Order Items', 'prize-catalog-suite'); ?></h3>
            <table cellpadding="8" cellspacing="0" border="1" style="border-collapse:collapse;width:100%;border-color:#ccc;">
                <thead>
                    <tr>
                        <th align="left"><?php esc_html_e('Item', 'prize-catalog-suite'); ?></th>
                        <th align="left"><?php esc_html_e('Variation', 'prize-catalog-suite'); ?></th>
                        <th align="right"><?php esc_html_e('Qty', 'prize-catalog-suite'); ?></th>
                        <th align="right"><?php esc_html_e('Unit $', 'prize-catalog-suite'); ?></th>
                        <th align="right"><?php esc_html_e('Line $', 'prize-catalog-suite'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($items) : foreach ($items as $item) : ?>
                        <tr>
                            <td><?php echo esc_html(get_the_title((int) $item->prize_id)); ?></td>
                            <td><?php echo $item->variation ? esc_html($item->variation) : '&mdash;'; ?></td>
                            <td align="right"><?php echo esc_html((int) $item->qty); ?></td>
                            <td align="right">$<?php echo esc_html(number_format((float) $item->unit_value, 2)); ?></td>
                            <td align="right">$<?php echo esc_html(number_format((float) $item->line_total, 2)); ?></td>
                        </tr>
                    <?php endforeach; else : ?>
                        <tr><td colspan="5"><?php esc_html_e('No items found.', 'prize-catalog-suite'); ?></td></tr>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="4" align="right"><strong><?php esc_html_e('Total', 'prize-catalog-suite'); ?></strong></td>
                        <td align="right"><strong>$<?php echo esc_html(number_format($total, 2)); ?></strong></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <?php
        $message = ob_get_clean();
        $headers = ['Content-Type: text/html; charset=UTF-8'];

        wp_mail($to, $subject, $message, $headers);
    }
}

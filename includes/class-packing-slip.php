<?php
if (!defined('ABSPATH')) exit;

/**
 * Admin: Packing Slip output (printable HTML) via admin-post endpoint.
 */
class PSC_Packing_Slip {

    public function __construct() {
        add_action('admin_post_psc_print_packing_slip', [$this, 'print_packing_slip']);
    }

    /**
     * Streams a printable HTML packing slip for a given order.
     * URL: wp-admin/admin-post.php?action=psc_print_packing_slip&order_id=123
     */
    public function print_packing_slip() {
        if (!current_user_can('edit_posts')) {
            wp_die(__('Insufficient permissions', 'prize-catalog-suite'));
        }

        $order_id = isset($_GET['order_id']) ? intval($_GET['order_id']) : 0;
        if (!$order_id) {
            wp_die(__('Order not found', 'prize-catalog-suite'));
        }

        // Collect order meta
        $meta = [];
        foreach (['name','company_name','email','phone','address1','address2','city','state','postal_code','country'] as $f) {
            $meta[$f] = get_post_meta($order_id, 'psc_' . $f, true);
        }
        $meta['preferred_branch'] = get_post_meta($order_id, 'psc_preferred_branch', true);
        $total = get_post_meta($order_id, 'psc_total', true);

        // Catalog info
        $catalog_id   = (int) get_post_meta($order_id, 'psc_catalog_id', true);
        $catalog_name = $catalog_id ? get_the_title($catalog_id) : '';

        // Get items
        global $wpdb;
        $items_tbl = $wpdb->prefix . 'psc_order_items';
        $items = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$items_tbl} WHERE order_id=%d", $order_id));

        // Brand settings
        $brand_addr = get_option('psc_brand_address', '');
        $brand_note = get_option('psc_brand_note', '');

        // Output printable HTML
        ?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title><?php echo esc_html__('Packing Slip #', 'prize-catalog-suite') . intval($order_id); ?></title>
<style>
    body { font-family: Arial, sans-serif; margin: 20px; color: #111; }
    .head { display: flex; justify-content: space-between; align-items: center; gap: 24px; }
    .return-address { max-width: 260px; font-size: 0.95em; color: #333; }
    .addr { margin-top: 14px; line-height: 1.4; }
    .catalog-info { margin-top: 8px; padding: 8px 12px; background: #f5f5f5; border-left: 3px solid #2271b1; font-size: 0.95em; }
    table { width: 100%; border-collapse: collapse; margin-top: 18px; }
    th, td { border: 1px solid #ccc; padding: 8px; text-align: left; }
    tfoot td { font-weight: bold; }
    .total { text-align: right; }
    .note { margin-top: 16px; font-size: 0.95em; color: #333; }
    @media print { .print-btn { display: none; } }
</style>
</head>
<body>

<div class="head">
    <div class="return-address"><?php echo wp_kses_post($brand_addr); ?></div>
    <div>
        <h3><?php echo esc_html__('Packing Slip #', 'prize-catalog-suite') . intval($order_id); ?></h3>
        <div><?php echo esc_html(get_the_date('', $order_id)); ?></div>
    </div>
</div>

<div class="addr">
    <strong><?php echo esc_html__('Ship To:', 'prize-catalog-suite'); ?></strong><br>
    <?php echo esc_html($meta['name']); ?><br>
    <?php if ($meta['company_name']) echo esc_html($meta['company_name']) . '<br>'; ?>
    <?php echo esc_html($meta['address1']); ?> <?php echo esc_html($meta['address2']); ?><br>
    <?php echo esc_html($meta['city']); ?>, <?php echo esc_html($meta['state']); ?> <?php echo esc_html($meta['postal_code']); ?><br>
    <?php echo esc_html($meta['country']); ?><br>
    <?php echo esc_html($meta['email']); ?> <?php echo esc_html($meta['phone']); ?><br>
    <?php if ($meta['preferred_branch']) : ?>
        <strong><?php echo esc_html__('Preferred Branch:', 'prize-catalog-suite'); ?></strong> <?php echo esc_html($meta['preferred_branch']); ?>
    <?php endif; ?>
</div>

<?php if ($catalog_name) : ?>
<div class="catalog-info">
    <strong><?php echo esc_html__('Catalog:', 'prize-catalog-suite'); ?></strong> <?php echo esc_html($catalog_name); ?>
</div>
<?php endif; ?>

<table>
    <thead>
        <tr>
            <th><?php echo esc_html__('Item', 'prize-catalog-suite'); ?></th>
            <th><?php echo esc_html__('Variation', 'prize-catalog-suite'); ?></th>
            <th><?php echo esc_html__('Qty', 'prize-catalog-suite'); ?></th>
            <th><?php echo esc_html__('Unit $', 'prize-catalog-suite'); ?></th>
            <th><?php echo esc_html__('Line $', 'prize-catalog-suite'); ?></th>
        </tr>
    </thead>
    <tbody>
        <?php if (!empty($items)) : foreach ($items as $it) : ?>
            <tr>
                <td><?php echo esc_html(get_the_title($it->prize_id)); ?></td>
                <td><?php echo $it->variation ? esc_html($it->variation) : '—'; ?></td>
                <td><?php echo intval($it->qty); ?></td>
                <td><?php echo number_format((float) $it->unit_value, 2); ?></td>
                <td><?php echo number_format((float) $it->line_total, 2); ?></td>
            </tr>
        <?php endforeach; endif; ?>
    </tbody>
    <tfoot>
        <tr>
            <td colspan="4" class="total"><?php echo esc_html__('Total', 'prize-catalog-suite'); ?></td>
            <td class="total"><?php echo number_format((float) $total, 2); ?></td>
        </tr>
    </tfoot>
</table>

<div class="note"><?php echo wp_kses_post($brand_note); ?></div>

<button class="print-btn" onclick="window.print()"><?php echo esc_html__('Print', 'prize-catalog-suite'); ?></button>

</body>
</html>
        <?php
        exit;
    }
}

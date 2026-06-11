<?php
if (!defined('ABSPATH')) exit;

/**
 * Admin: Orders (export, list columns, detail metabox, print link)
 */
class PSC_Orders {

    public function __construct() {
        add_action('admin_menu', [$this, 'register_menus']);
        add_action('admin_post_psc_export_orders', [$this, 'handle_export_orders']);
        add_action('admin_post_psc_export_packing_slips_pdf', [$this, 'handle_export_packing_slips_pdf']);

        // Order list columns
        add_filter('manage_psc_order_posts_columns',        [$this, 'order_columns']);
        add_action('manage_psc_order_posts_custom_column',  [$this, 'render_order_columns'], 10, 2);
        add_filter('manage_edit-psc_order_sortable_columns',[$this, 'order_sortable_columns']);

        // Order detail metabox
        add_action('add_meta_boxes', [$this, 'add_order_metaboxes']);

        // Row action: Print
        add_filter('post_row_actions', [$this, 'order_row_actions'], 10, 2);
    }

    /* -------------------------------------------------------------------------
     * Admin Menu
     * ---------------------------------------------------------------------- */

    public function register_menus() {
        add_submenu_page(
            'edit.php?post_type=psc_order',
            __('Export Orders', 'prize-catalog-suite'),
            __('Export Orders', 'prize-catalog-suite'),
            'manage_options',
            'psc-export-orders',
            [$this, 'render_export_screen']
        );
    }

    /* -------------------------------------------------------------------------
     * Order List Columns
     * ---------------------------------------------------------------------- */

    public function order_columns($columns) {
        $new = [];
        foreach ($columns as $key => $label) {
            $new[$key] = $label;
            if ($key === 'title') {
                $new['psc_code']    = __('Code', 'prize-catalog-suite');
                $new['psc_total']   = __('Total', 'prize-catalog-suite');
                $new['psc_items']   = __('Items', 'prize-catalog-suite');
                $new['psc_catalog'] = __('Catalog', 'prize-catalog-suite');
                $new['psc_branch']  = __('Branch', 'prize-catalog-suite');
                $new['psc_ship']    = __('Ship To', 'prize-catalog-suite');
            }
        }
        return $new;
    }

    public function order_sortable_columns($columns) {
        $columns['psc_total'] = 'psc_total';
        return $columns;
    }

    public function render_order_columns($column, $post_id) {
        switch ($column) {
            case 'psc_code':
                $code = (string) get_post_meta($post_id, 'psc_code', true);
                echo $code ? '<code>' . esc_html($code) . '</code>' : '<span class="psc-muted">—</span>';
                break;

            case 'psc_total':
                $total = (float) get_post_meta($post_id, 'psc_total', true);
                echo '<strong>$' . esc_html(number_format($total, 2)) . '</strong>';
                break;

            case 'psc_items':
                $max = (int) get_post_meta($post_id, 'psc_max_items_per_order', true);
                $items_count = 0;
                global $wpdb;
                $items_tbl = $wpdb->prefix . 'psc_order_items';
                $rows = $wpdb->get_results($wpdb->prepare("SELECT qty FROM {$items_tbl} WHERE order_id=%d", $post_id));
                if ($rows) {
                    $items_count = array_sum(array_column($rows, 'qty'));
                }
                echo esc_html($items_count);
                if ($max > 0) {
                    echo ' / <small>' . esc_html($max) . ' max</small>';
                }
                break;

            case 'psc_catalog':
                $cid = (int) get_post_meta($post_id, 'psc_catalog_id', true);
                if ($cid) {
                    echo esc_html(get_the_title($cid));
                } else {
                    echo '<span class="psc-muted">—</span>';
                }
                break;

            case 'psc_branch':
                $branch = (string) get_post_meta($post_id, 'psc_preferred_branch', true);
                echo $branch ? esc_html($branch) : '<span class="psc-muted">—</span>';
                break;

            case 'psc_ship':
                $name = (string) get_post_meta($post_id, 'psc_name', true);
                $city = (string) get_post_meta($post_id, 'psc_city', true);
                $state = (string) get_post_meta($post_id, 'psc_state', true);
                $parts = array_filter([$name, $city, $state]);
                echo $parts ? esc_html(implode(', ', $parts)) : '<span class="psc-muted">—</span>';
                break;
        }
    }

    /* -------------------------------------------------------------------------
     * Row Actions
     * ---------------------------------------------------------------------- */

    public function order_row_actions($actions, $post) {
        if ($post->post_type !== 'psc_order') {
            return $actions;
        }

        $print_url = admin_url('admin-post.php?action=psc_print_packing_slip&order_id=' . $post->ID);

        $new = [];
        foreach ($actions as $key => $val) {
            $new[$key] = $val;
            if ($key === 'edit') {
                $new['print'] = '<a href="' . esc_url($print_url) . '" target="_blank">' .
                    esc_html__('Print Packing Slip', 'prize-catalog-suite') . '</a>';
            }
        }
        return $new;
    }

    /* -------------------------------------------------------------------------
     * Order Detail Metabox
     * ---------------------------------------------------------------------- */

    public function add_order_metaboxes() {
        add_meta_box(
            'psc_order_details',
            __('Order Details', 'prize-catalog-suite'),
            [$this, 'render_order_metabox'],
            'psc_order',
            'normal',
            'high'
        );
    }

    public function render_order_metabox($post) {
        $order_id = $post->ID;

        $meta = [];
        foreach (['name','company_name','email','phone','address1','address2','city','state','postal_code','country','preferred_branch'] as $f) {
            $meta[$f] = (string) get_post_meta($order_id, 'psc_' . $f, true);
        }
        $total      = (float) get_post_meta($order_id, 'psc_total', true);
        $code       = (string) get_post_meta($order_id, 'psc_code', true);
        $code_id    = (int)    get_post_meta($order_id, 'psc_code_id', true);
        $catalog_id = (int)    get_post_meta($order_id, 'psc_catalog_id', true);

        global $wpdb;
        $items_tbl = $wpdb->prefix . 'psc_order_items';
        $items = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$items_tbl} WHERE order_id=%d", $order_id));

        $print_url = admin_url('admin-post.php?action=psc_print_packing_slip&order_id=' . $order_id);
        ?>
        <style>
            .psc-order-box { margin-bottom: 20px; }
            .psc-order-box h4 { margin: 0 0 8px; font-size: 13px; text-transform: uppercase; color: #555; }
            .psc-order-box table { width: 100%; border-collapse: collapse; }
            .psc-order-box table th,
            .psc-order-box table td { padding: 6px 8px; text-align: left; border-bottom: 1px solid #f0f0f0; }
            .psc-order-box table th { font-weight: 600; background: #f9f9f9; width: 140px; }
            .psc-order-box .psc-items-table th,
            .psc-order-box .psc-items-table td { border: 1px solid #ccd0d4; }
            .psc-order-box .psc-items-table th { background: #f1f1f1; }
            .psc-order-box .psc-total-row td { font-weight: bold; background: #f9f9f9; }
            .psc-order-actions { margin-top: 16px; padding-top: 12px; border-top: 1px solid #ccd0d4; }
        </style>

        <div class="psc-order-view">

            <!-- Redemption Info -->
            <div class="psc-order-box">
                <h4><?php esc_html_e('Redemption Info', 'prize-catalog-suite'); ?></h4>
                <table>
                    <tr>
                        <th><?php esc_html_e('Redemption Code', 'prize-catalog-suite'); ?></th>
                        <td><code><?php echo esc_html($code); ?></code></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Code ID', 'prize-catalog-suite'); ?></th>
                        <td><?php echo esc_html($code_id); ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Catalog', 'prize-catalog-suite'); ?></th>
                        <td><?php echo $catalog_id ? esc_html(get_the_title($catalog_id)) : '—'; ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Item Limit', 'prize-catalog-suite'); ?></th>
                        <td>
                            <?php
                            $max_items = (int) get_post_meta($catalog_id, 'psc_max_items_per_order', true);
                            $ordered_items = array_sum(array_column($items, 'qty'));
                            echo $max_items > 0
                                ? esc_html($ordered_items) . ' / ' . esc_html($max_items) . ' ' . esc_html__('max', 'prize-catalog-suite')
                                : esc_html__('Unlimited', 'prize-catalog-suite');
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Order Total', 'prize-catalog-suite'); ?></th>
                        <td><strong>$<?php echo esc_html(number_format($total, 2)); ?></strong></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Order Date', 'prize-catalog-suite'); ?></th>
                        <td><?php echo esc_html(get_the_date('', $order_id)); ?></td>
                    </tr>
                </table>
            </div>

            <!-- Shipping Info -->
            <div class="psc-order-box">
                <h4><?php esc_html_e('Contact Information', 'prize-catalog-suite'); ?></h4>
                <table>
                    <tr>
                        <th><?php esc_html_e('Name', 'prize-catalog-suite'); ?></th>
                        <td><?php echo esc_html($meta['name']); ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Company', 'prize-catalog-suite'); ?></th>
                        <td><?php echo esc_html($meta['company_name']); ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Email', 'prize-catalog-suite'); ?></th>
                        <td><?php echo esc_html($meta['email']); ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Phone', 'prize-catalog-suite'); ?></th>
                        <td><?php echo esc_html($meta['phone']); ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Address', 'prize-catalog-suite'); ?></th>
                        <td>
                            <?php echo esc_html($meta['address1']); ?><br>
                            <?php if ($meta['address2']) echo esc_html($meta['address2']) . '<br>'; ?>
                            <?php echo esc_html($meta['city']); ?>, <?php echo esc_html($meta['state']); ?> <?php echo esc_html($meta['postal_code']); ?><br>
                            <?php echo esc_html($meta['country']); ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Preferred Branch', 'prize-catalog-suite'); ?></th>
                        <td><?php echo $meta['preferred_branch'] ? esc_html($meta['preferred_branch']) : '<span class="psc-muted">—</span>'; ?></td>
                    </tr>
                </table>
            </div>

            <!-- Items -->
            <div class="psc-order-box">
                <h4><?php esc_html_e('Order Items', 'prize-catalog-suite'); ?></h4>
                <table class="psc-items-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Prize', 'prize-catalog-suite'); ?></th>
                            <th><?php esc_html_e('Variation', 'prize-catalog-suite'); ?></th>
                            <th><?php esc_html_e('Qty', 'prize-catalog-suite'); ?></th>
                            <th><?php esc_html_e('Unit $', 'prize-catalog-suite'); ?></th>
                            <th><?php esc_html_e('Line $', 'prize-catalog-suite'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($items)) : foreach ($items as $it) : ?>
                            <tr>
                                <td><?php echo esc_html(get_the_title($it->prize_id)); ?></td>
                                <td><?php echo $it->variation ? esc_html($it->variation) : '—'; ?></td>
                                <td><?php echo intval($it->qty); ?></td>
                                <td>$<?php echo number_format((float) $it->unit_value, 2); ?></td>
                                <td>$<?php echo number_format((float) $it->line_total, 2); ?></td>
                            </tr>
                        <?php endforeach; else : ?>
                            <tr>
                                <td colspan="5"><?php esc_html_e('No items found.', 'prize-catalog-suite'); ?></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                    <tfoot class="psc-total-row">
                        <tr>
                            <td colspan="4" style="text-align:right;"><?php esc_html_e('Total', 'prize-catalog-suite'); ?></td>
                            <td>$<?php echo number_format($total, 2); ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <!-- Actions -->
            <div class="psc-order-actions">
                <a href="<?php echo esc_url($print_url); ?>" target="_blank" class="button button-primary">
                    <?php esc_html_e('Print Packing Slip', 'prize-catalog-suite'); ?>
                </a>
            </div>

        </div>
        <?php
    }

    /* -------------------------------------------------------------------------
     * Export Screen
     * ---------------------------------------------------------------------- */

    public function render_export_screen() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'prize-catalog-suite'));
        }

        $catalogs = get_posts([
            'post_type'   => 'psc_catalog',
            'numberposts' => -1,
            'post_status' => 'publish',
        ]);

        $branch_options = [];
        $branch_seen    = [];
        $add_branch_option = function($catalog_id, $branch) use (&$branch_options, &$branch_seen) {
            $catalog_id = (int) $catalog_id;
            $branch = trim((string) $branch);
            if (!$catalog_id || $branch === '') {
                return;
            }
            $key = $catalog_id . '|' . strtolower($branch);
            if (isset($branch_seen[$key])) {
                return;
            }
            $branch_seen[$key] = true;
            $branch_options[] = [
                'catalog_id' => $catalog_id,
                'label'      => $branch,
            ];
        };

        foreach ($catalogs as $c) {
            $branches = get_post_meta($c->ID, 'psc_branch_locations', true);
            if (!is_array($branches)) {
                $branches = [];
            }
            foreach ($branches as $branch) {
                $add_branch_option($c->ID, $branch);
            }
        }

        global $wpdb;
        $order_branches = $wpdb->get_results(
            "SELECT catalog_meta.meta_value AS catalog_id, branch_meta.meta_value AS branch
             FROM {$wpdb->posts} orders
             INNER JOIN {$wpdb->postmeta} catalog_meta ON catalog_meta.post_id = orders.ID AND catalog_meta.meta_key = 'psc_catalog_id'
             INNER JOIN {$wpdb->postmeta} branch_meta ON branch_meta.post_id = orders.ID AND branch_meta.meta_key = 'psc_preferred_branch'
             WHERE orders.post_type = 'psc_order'
               AND orders.post_status = 'publish'
               AND branch_meta.meta_value <> ''
             ORDER BY branch_meta.meta_value ASC"
        );
        foreach ($order_branches as $row) {
            $add_branch_option((int) $row->catalog_id, (string) $row->branch);
        }

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Export Orders', 'prize-catalog-suite') . '</h1>';
        echo '<h2>' . esc_html__('Export Orders CSV', 'prize-catalog-suite') . '</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('psc_export_orders', 'psc_export_orders_nonce');
        echo '<input type="hidden" name="action" value="psc_export_orders" />';
        echo '<p><label>' . esc_html__('Catalog', 'prize-catalog-suite');
        echo ' <select name="catalog_id">';
        echo '  <option value="">' . esc_html__('All', 'prize-catalog-suite') . '</option>';
        foreach ($catalogs as $c) {
            echo '  <option value="' . esc_attr($c->ID) . '">' . esc_html($c->post_title) . '</option>';
        }
        echo ' </select>';
        echo '</label>';
        echo ' <button type="submit" class="button button-primary">' . esc_html__('Export CSV', 'prize-catalog-suite') . '</button>';
        echo '</p>';
        echo '</form>';

        echo '<hr />';
        echo '<h2>' . esc_html__('Download Packing Slips PDF', 'prize-catalog-suite') . '</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" target="_blank">';
        wp_nonce_field('psc_export_packing_slips_pdf', 'psc_export_packing_slips_pdf_nonce');
        echo '<input type="hidden" name="action" value="psc_export_packing_slips_pdf" />';
        echo '<p><label>' . esc_html__('Catalog', 'prize-catalog-suite');
        echo ' <select name="catalog_id" id="psc-pdf-catalog" required>';
        echo '  <option value="">' . esc_html__('Choose catalog', 'prize-catalog-suite') . '</option>';
        foreach ($catalogs as $c) {
            echo '  <option value="' . esc_attr($c->ID) . '">' . esc_html($c->post_title) . '</option>';
        }
        echo ' </select>';
        echo '</label> ';
        echo '<label>' . esc_html__('Branch', 'prize-catalog-suite');
        echo ' <select name="branch" id="psc-pdf-branch">';
        echo '  <option value="">' . esc_html__('All Branches', 'prize-catalog-suite') . '</option>';
        foreach ($branch_options as $branch) {
            echo '  <option value="' . esc_attr($branch['label']) . '" data-catalog="' . esc_attr($branch['catalog_id']) . '">' . esc_html($branch['label']) . '</option>';
        }
        echo ' </select>';
        echo '</label> ';
        echo '<button type="submit" class="button button-primary">' . esc_html__('Download PDF', 'prize-catalog-suite') . '</button>';
        echo '</p>';
        echo '<p class="description">' . esc_html__('Creates one PDF with one packing slip page per matching order.', 'prize-catalog-suite') . '</p>';
        echo '</form>';
        ?>
        <script>
        (function(){
            var catalog = document.getElementById('psc-pdf-catalog');
            var branch = document.getElementById('psc-pdf-branch');
            if (!catalog || !branch) return;

            function filterBranches() {
                var selectedCatalog = catalog.value;
                Array.prototype.forEach.call(branch.options, function(option){
                    if (!option.dataset.catalog) {
                        option.hidden = false;
                        return;
                    }
                    option.hidden = selectedCatalog && option.dataset.catalog !== selectedCatalog;
                });
                if (branch.selectedOptions.length && branch.selectedOptions[0].hidden) {
                    branch.value = '';
                }
            }

            catalog.addEventListener('change', filterBranches);
            filterBranches();
        })();
        </script>
        <?php
        echo '</div>';
    }

    /**
     * Handle Export
     */
    public function handle_export_orders() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'prize-catalog-suite'));
        }

        if (!check_admin_referer('psc_export_orders', 'psc_export_orders_nonce')) {
            wp_die(__('Invalid request (nonce).', 'prize-catalog-suite'));
        }

        $catalog_id = isset($_POST['catalog_id']) ? intval($_POST['catalog_id']) : 0;

        if (function_exists('session_write_close')) @session_write_close();
        while (ob_get_level() > 0) @ob_end_clean();

        $this->stream_orders_csv($catalog_id);
    }

    /**
     * Handle bulk packing slip PDF download.
     */
    public function handle_export_packing_slips_pdf() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'prize-catalog-suite'));
        }

        if (!check_admin_referer('psc_export_packing_slips_pdf', 'psc_export_packing_slips_pdf_nonce')) {
            wp_die(__('Invalid request (nonce).', 'prize-catalog-suite'));
        }

        $catalog_id = isset($_POST['catalog_id']) ? intval($_POST['catalog_id']) : 0;
        $branch     = isset($_POST['branch']) ? sanitize_text_field(wp_unslash($_POST['branch'])) : '';

        if (!$catalog_id || get_post_type($catalog_id) !== 'psc_catalog') {
            wp_die(__('Please choose a valid catalog.', 'prize-catalog-suite'));
        }

        if (function_exists('session_write_close')) @session_write_close();
        while (ob_get_level() > 0) @ob_end_clean();

        $this->stream_packing_slips_pdf($catalog_id, $branch);
    }

    /**
     * Stream CSV
     */
    private function stream_orders_csv($catalog_id = 0) {

        while (ob_get_level() > 0) @ob_end_clean();

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=orders-' . date('Ymd-His') . '.csv');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        if (!$out) {
            wp_die(__('Failed to open output stream.', 'prize-catalog-suite'));
        }

        // CSV Header
        fputcsv($out, [
            'order_id','date',
            'ship_name','ship_company','ship_email','ship_phone','ship_address1','ship_address2','ship_city','ship_state','ship_postal','ship_country',
            'code','code_id','code_value',
            'code_assigned_name','code_assigned_company','code_assigned_email','code_assigned_phone','code_assigned_address1','code_assigned_address2','code_assigned_city','code_assigned_state','code_assigned_postal','code_assigned_country',
            'item_prize_id','item_title','variation','qty','unit_value','line_total',
            'order_total','catalog_id','preferred_branch',
        ]);

        $args = [
            'post_type'      => 'psc_order',
            'posts_per_page' => -1,
            'post_status'    => 'publish',
            'orderby'        => 'date',
            'order'          => 'DESC',
        ];

        if ($catalog_id) {
            $args['meta_query'] = [
                [
                    'key'     => 'psc_catalog_id',
                    'value'   => $catalog_id,
                    'compare' => '=',
                ],
            ];
        }

        $orders = get_posts($args);

        global $wpdb;
        $items_tbl = $wpdb->prefix . 'psc_order_items';
        $codes_tbl = $wpdb->prefix . 'psc_codes';

        foreach ($orders as $o) {

            $ship = [];
            foreach (['name','company_name','email','phone','address1','address2','city','state','postal_code','country'] as $f) {
                $ship[$f] = (string) get_post_meta($o->ID, 'psc_' . $f, true);
            }

            $order_total      = (float) get_post_meta($o->ID, 'psc_total', true);
            $code             = (string) get_post_meta($o->ID, 'psc_code', true);
            $code_id          = (int)    get_post_meta($o->ID, 'psc_code_id', true);
            $catalog          = (int)    get_post_meta($o->ID, 'psc_catalog_id', true);
            $preferred_branch = (string) get_post_meta($o->ID, 'psc_preferred_branch', true);

            $code_row = $code_id ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$codes_tbl} WHERE id=%d", $code_id)) : null;
            $code_value = $code_row ? (float) $code_row->dollars_earned : '';

            $assigned = $code_row ? [
                'name'        => $code_row->assigned_name,
                'company_name'=> $code_row->company_name ?? '',
                'email'       => $code_row->email,
                'phone'       => $code_row->phone,
                'address1'    => $code_row->address1,
                'address2'    => $code_row->address2,
                'city'        => $code_row->city,
                'state'       => $code_row->state,
                'postal_code' => $code_row->postal_code,
                'country'     => $code_row->country,
            ] : array_fill_keys(['name','company_name','email','phone','address1','address2','city','state','postal_code','country'], '');

            $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$items_tbl} WHERE order_id=%d", $o->ID));

            if ($rows) {
                foreach ($rows as $r) {
                    fputcsv($out, [
                        $o->ID, $o->post_date,
                        $ship['name'],$ship['company_name'],$ship['email'],$ship['phone'],$ship['address1'],$ship['address2'],$ship['city'],$ship['state'],$ship['postal_code'],$ship['country'],
                        $code,$code_id,$code_value,
                        $assigned['name'],$assigned['company_name'],$assigned['email'],$assigned['phone'],$assigned['address1'],$assigned['address2'],$assigned['city'],$assigned['state'],$assigned['postal_code'],$assigned['country'],
                        $r->prize_id, get_the_title($r->prize_id), $r->variation, (int)$r->qty, (float)$r->unit_value, (float)$r->line_total,
                        $order_total, $catalog, $preferred_branch,
                    ]);
                }
            } else {
                fputcsv($out, [
                    $o->ID, $o->post_date,
                    $ship['name'],$ship['company_name'],$ship['email'],$ship['phone'],$ship['address1'],$ship['address2'],$ship['city'],$ship['state'],$ship['postal_code'],$ship['country'],
                    $code,$code_id,$code_value,
                    $assigned['name'],$assigned['company_name'],$assigned['email'],$assigned['phone'],$assigned['address1'],$assigned['address2'],$assigned['city'],$assigned['state'],$assigned['postal_code'],$assigned['country'],
                    '', '', '', '', '', '',
                    $order_total, $catalog, $preferred_branch,
                ]);
            }
        }

        fflush($out);
        fclose($out);
        exit;
    }

    /**
     * Stream a simple multi-page PDF, one packing slip per matching order.
     */
    private function stream_packing_slips_pdf($catalog_id, $branch = '') {
        $meta_query = [
            [
                'key'     => 'psc_catalog_id',
                'value'   => $catalog_id,
                'compare' => '=',
            ],
        ];

        if ($branch !== '') {
            $meta_query[] = [
                'key'     => 'psc_preferred_branch',
                'value'   => $branch,
                'compare' => '=',
            ];
        }

        $orders = get_posts([
            'post_type'      => 'psc_order',
            'posts_per_page' => -1,
            'post_status'    => 'publish',
            'orderby'        => 'date',
            'order'          => 'DESC',
            'meta_query'     => $meta_query,
        ]);

        if (!$orders) {
            wp_die(__('No orders found for that catalog and branch.', 'prize-catalog-suite'));
        }

        global $wpdb;
        $items_tbl    = $wpdb->prefix . 'psc_order_items';
        $catalog_name = get_the_title($catalog_id);
        $pages        = [];

        foreach ($orders as $order) {
            $meta = [];
            foreach (['name','company_name','email','phone','address1','address2','city','state','postal_code','country'] as $f) {
                $meta[$f] = (string) get_post_meta($order->ID, 'psc_' . $f, true);
            }

            $preferred_branch = (string) get_post_meta($order->ID, 'psc_preferred_branch', true);
            $total            = (float) get_post_meta($order->ID, 'psc_total', true);
            $code             = (string) get_post_meta($order->ID, 'psc_code', true);
            $items            = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$items_tbl} WHERE order_id=%d", $order->ID));

            $lines = [
                'PACKING SLIP #' . $order->ID,
                'Order Date: ' . get_the_date('', $order->ID),
                'Catalog: ' . $catalog_name,
                'Redemption Code: ' . $code,
                'Preferred Branch: ' . ($preferred_branch ?: '-'),
                '',
                'SHIP TO',
                $meta['name'],
            ];

            if ($meta['company_name']) {
                $lines[] = $meta['company_name'];
            }

            $lines = array_merge($lines, [
                trim($meta['address1'] . ' ' . $meta['address2']),
                trim($meta['city'] . ', ' . $meta['state'] . ' ' . $meta['postal_code']),
                $meta['country'],
                trim($meta['email'] . ' ' . $meta['phone']),
                '',
                'ITEMS',
                sprintf('%-42s %8s %8s %10s', 'Item / Variation', 'Qty', 'Unit', 'Line'),
                str_repeat('-', 72),
            ]);

            if ($items) {
                foreach ($items as $item) {
                    $title = get_the_title((int) $item->prize_id);
                    if ($item->variation) {
                        $title .= ' - ' . $item->variation;
                    }
                    $wrapped = $this->wrap_pdf_text($title, 42);
                    foreach ($wrapped as $idx => $title_line) {
                        if ($idx === 0) {
                            $lines[] = sprintf(
                                '%-42s %8d %8s %10s',
                                $title_line,
                                (int) $item->qty,
                                '$' . number_format((float) $item->unit_value, 2),
                                '$' . number_format((float) $item->line_total, 2)
                            );
                        } else {
                            $lines[] = $title_line;
                        }
                    }
                }
            } else {
                $lines[] = 'No items found.';
            }

            $lines[] = str_repeat('-', 72);
            $lines[] = sprintf('%60s %10s', 'Total:', '$' . number_format($total, 2));

            $this->append_pdf_pages($pages, $lines, $order->ID);
        }

        $pdf = $this->build_text_pdf($pages);
        $filename = 'packing-slips-' . sanitize_title($catalog_name);
        if ($branch !== '') {
            $filename .= '-' . sanitize_title($branch);
        }
        $filename .= '-' . date('Ymd-His') . '.pdf';

        nocache_headers();
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename=' . $filename);
        header('Content-Length: ' . strlen($pdf));
        header('Pragma: no-cache');
        header('Expires: 0');
        echo $pdf;
        exit;
    }

    private function wrap_pdf_text($text, $width) {
        $text = trim((string) $text);
        if ($text === '') {
            return [''];
        }

        $wrapped = wordwrap($text, $width, "\n", true);
        return explode("\n", $wrapped);
    }

    private function append_pdf_pages(&$pages, $lines, $order_id) {
        $max_lines = 48;
        $chunks = array_chunk($lines, $max_lines);

        foreach ($chunks as $index => $chunk) {
            if ($index > 0) {
                array_unshift(
                    $chunk,
                    'PACKING SLIP #' . $order_id . ' CONTINUED',
                    ''
                );
            }
            $pages[] = $chunk;
        }
    }

    private function build_text_pdf($pages) {
        $objects = [];
        $kids    = [];

        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>';

        $next_object = 4;
        foreach ($pages as $page_lines) {
            $page_object    = $next_object++;
            $content_object = $next_object++;
            $kids[]         = $page_object . ' 0 R';

            $content = $this->build_pdf_page_content($page_lines);
            $objects[$content_object] = "<< /Length " . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
            $objects[$page_object] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R >> >> /Contents ' . $content_object . ' 0 R >>';
        }

        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];

        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= $number . " 0 obj\n" . $body . "\nendobj\n";
        }

        $xref_offset = strlen($pdf);
        $count = max(array_keys($objects)) + 1;
        $pdf .= "xref\n0 " . $count . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", isset($offsets[$i]) ? $offsets[$i] : 0);
        }
        $pdf .= "trailer\n<< /Size " . $count . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n" . $xref_offset . "\n%%EOF";

        return $pdf;
    }

    private function build_pdf_page_content($lines) {
        $content = "BT\n/F1 11 Tf\n50 742 Td\n14 TL\n";
        $line_count = 0;

        foreach ($lines as $line) {
            $parts = $this->wrap_pdf_text($line, 86);
            foreach ($parts as $part) {
                if ($line_count > 0) {
                    $content .= "T*\n";
                }
                $content .= '(' . $this->escape_pdf_text($part) . ") Tj\n";
                $line_count++;
                if ($line_count >= 48) {
                    break 2;
                }
            }
        }

        $content .= "ET";
        return $content;
    }

    private function escape_pdf_text($text) {
        $text = wp_strip_all_tags((string) $text);
        $text = str_replace(["\\", "(", ")", "\r", "\n"], ["\\\\", "\\(", "\\)", ' ', ' '], $text);
        return $text;
    }
}

<?php
if (!defined('ABSPATH')) exit;

/**
 * Admin: Redemption Codes management (import, template, bulk gen, void/update, list)
 * Adds:
 *  - Individual delete (works even if redeemed)
 *  - Bulk delete (works even if redeemed)
 */
class PSC_Codes {

    public function __construct() {
        // Top-level admin menu
        add_action('admin_menu', [$this, 'register_menu']);

        // Header-safe admin-post handlers
        add_action('admin_post_psc_import_codes',            [$this, 'handle_import_codes']);
        add_action('admin_post_psc_export_recent_codes',     [$this, 'handle_export_recent_codes']);
        add_action('admin_post_psc_download_codes_template', [$this, 'handle_download_template']);
        add_action('admin_post_psc_repair_database',         [$this, 'handle_repair_database']);

        // Delete handlers
        add_action('admin_post_psc_delete_code',             [$this, 'handle_delete_code']);
        add_action('admin_post_psc_bulk_delete_codes',       [$this, 'handle_bulk_delete_codes']);
    }

    /**
     * Top-level "Redemption Codes" menu.
     */
    public function register_menu() {
        add_menu_page(
            __('Redemption Codes', 'prize-catalog-suite'),
            __('Redemption Codes', 'prize-catalog-suite'),
            'manage_options',
            'psc-codes',
            [$this, 'render_codes_screen'],
            'dashicons-tickets',
            23
        );
    }

    /**
     * Render Codes admin screen (forms + recent codes list).
     * Handles inline POST actions (bulk generate, void, update) before rendering.
     */
    public function render_codes_screen() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'prize-catalog-suite'));
        }

        global $wpdb;
        $codes_tbl = $wpdb->prefix . 'psc_codes';
        $logs_tbl  = $wpdb->prefix . 'psc_code_logs';

        // ---- Notices --------------------------------------------------------
        if (isset($_GET['psc_msg'])) {
            $msg = sanitize_key($_GET['psc_msg']);

            if ($msg === 'deleted') {
                echo '<div class="notice notice-success is-dismissible"><p>' .
                    esc_html__('Code deleted.', 'prize-catalog-suite') .
                    '</p></div>';
            } elseif ($msg === 'bulk_deleted') {
                $n = isset($_GET['n']) ? absint($_GET['n']) : 0;
                echo '<div class="notice notice-success is-dismissible"><p>' .
                    esc_html(sprintf(__('Deleted %d code(s).', 'prize-catalog-suite'), $n)) .
                    '</p></div>';
            } elseif ($msg === 'none_selected') {
                echo '<div class="notice notice-warning is-dismissible"><p>' .
                    esc_html__('No codes were selected.', 'prize-catalog-suite') .
                    '</p></div>';
            } elseif ($msg === 'invalid') {
                echo '<div class="notice notice-error is-dismissible"><p>' .
                    esc_html__('Invalid request.', 'prize-catalog-suite') .
                    '</p></div>';
            } elseif ($msg === 'db_updated') {
                echo '<div class="notice notice-success is-dismissible"><p>' .
                    esc_html__('Database updated.', 'prize-catalog-suite') .
                    '</p></div>';
            }
        }

        // ---- Inline actions: Bulk generate ----------------------------------
        if (isset($_POST['psc_generate_codes']) && check_admin_referer('psc_gen_codes')) {
            $prefix     = sanitize_text_field($_POST['prefix'] ?? 'PRIZE-');
            $count      = max(1, intval($_POST['count'] ?? 1));
            $value      = (float) ($_POST['value'] ?? 0);
            $catalog_id = intval($_POST['catalog_id'] ?? 0);

            $user = wp_get_current_user();
            $generated = 0;

            for ($i = 0; $i < $count; $i++) {
                $attempts = 0;
                $ok = false;

                while ($attempts < 5 && !$ok) {
                    $attempts++;
                    $code_val = $this->generate_code($prefix);

                    $ins = $wpdb->insert($codes_tbl, [
                        'code'           => $code_val,
                        'status'         => 'unused',
                        'dollars_earned' => $value,
                        'catalog_id'     => $catalog_id,
                        'created_at'     => current_time('mysql'),
                    ]);

                    if ($ins !== false) {
                        $ok = true;
                        $generated++;

                        $wpdb->insert($logs_tbl, [
                            'code_id'    => (int) $wpdb->insert_id,
                            'action'     => 'generated',
                            'actor_id'   => (int) ($user ? $user->ID : 0),
                            'actor_name' => $user ? $user->user_login : '',
                            'note'       => 'Bulk gen with prefix ' . $prefix,
                            'created_at' => current_time('mysql'),
                        ]);
                    }
                }
            }

            echo '<div class="updated"><p>' .
                esc_html(sprintf(__('Generated %d codes.', 'prize-catalog-suite'), $generated)) .
                '</p></div>';
        }

        // ---- Inline actions: Void a code ------------------------------------
        if (isset($_POST['psc_void_code']) && check_admin_referer('psc_void')) {
            $code_id = intval($_POST['code_id'] ?? 0);
            $wpdb->update($codes_tbl, [
                'status'     => 'void',
                'updated_at' => current_time('mysql'),
            ], ['id' => $code_id]);

            $user = wp_get_current_user();
            $wpdb->insert($logs_tbl, [
                'code_id'    => $code_id,
                'action'     => 'voided',
                'actor_id'   => (int) ($user ? $user->ID : 0),
                'actor_name' => $user ? $user->user_login : '',
                'note'       => 'Manual void',
                'created_at' => current_time('mysql'),
            ]);

            echo '<div class="updated"><p>' .
                esc_html__('Code voided.', 'prize-catalog-suite') .
                '</p></div>';
        }

        // ---- Inline actions: Update a code ----------------------------------
        if (isset($_POST['psc_update_code']) && check_admin_referer('psc_update_code')) {
            $cid = intval($_POST['code_id'] ?? 0);

            $first_name = sanitize_text_field($_POST['first_name'] ?? '');
            $last_name  = sanitize_text_field($_POST['last_name'] ?? '');
            $full_name  = trim($first_name . ' ' . $last_name);
            if ($full_name === '') {
                $full_name = sanitize_text_field($_POST['assigned_name'] ?? '');
            }

            $data = [
                'dollars_earned'   => (float) ($_POST['dollars_earned'] ?? 0),
                'assigned_name'    => $full_name,
                'account_number'   => sanitize_text_field($_POST['account_number'] ?? ''),
                'first_name'       => $first_name,
                'last_name'        => $last_name,
                'company_name'     => sanitize_text_field($_POST['company_name'] ?? ''),
                'email'            => sanitize_email($_POST['email'] ?? ''),
                'phone'            => sanitize_text_field($_POST['phone'] ?? ''),
                'address1'         => sanitize_text_field($_POST['address1'] ?? ''),
                'address2'         => sanitize_text_field($_POST['address2'] ?? ''),
                'city'             => sanitize_text_field($_POST['city'] ?? ''),
                'state'            => sanitize_text_field($_POST['state'] ?? ''),
                'postal_code'      => sanitize_text_field($_POST['postal_code'] ?? ''),
                'country'          => sanitize_text_field($_POST['country'] ?? ''),
                'preferred_branch' => sanitize_text_field($_POST['preferred_branch'] ?? ''),
                'catalog_id'       => intval($_POST['catalog_id'] ?? 0),
                'updated_at'       => current_time('mysql'),
            ];

            $ok = $wpdb->update($codes_tbl, $data, ['id' => $cid]);

            if ($ok === false) {
                echo '<div class="error"><p>' .
                    esc_html__('Failed to update code.', 'prize-catalog-suite') .
                    ($wpdb->last_error ? ' ' . esc_html($wpdb->last_error) : '') .
                    '</p></div>';
            } else {
                $user = wp_get_current_user();
                $wpdb->insert($logs_tbl, [
                    'code_id'    => $cid,
                    'action'     => 'updated',
                    'actor_id'   => (int) ($user ? $user->ID : 0),
                    'actor_name' => $user ? $user->user_login : '',
                    'note'       => 'Manual update of assigned details',
                    'created_at' => current_time('mysql'),
                ]);

                echo '<div class="updated"><p>' .
                    esc_html__('Code updated.', 'prize-catalog-suite') .
                    '</p></div>';
            }
        }

        // ---- Import results message -----------------------------------------
        if (isset($_GET['psc_import_done'])) {
            $res = get_transient('psc_import_result_' . get_current_user_id());
            if ($res && is_array($res)) {
                $msg = sprintf(
                    'CSV Import Complete — Inserted: %d, Updated: %d, Skipped: %d%s',
                    (int) ($res['inserted'] ?? 0),
                    (int) ($res['updated'] ?? 0),
                    (int) ($res['skipped'] ?? 0),
                    !empty($res['errors']) ? ', Errors: ' . count($res['errors']) : ''
                );
                echo '<div class="updated"><p>' . esc_html($msg) . '</p>';
                if (!empty($res['errors'])) {
                    echo '<details style="margin-top:8px;"><summary>View errors</summary><ul style="margin-left:16px;">';
                    foreach ($res['errors'] as $e) {
                        echo '<li>' . esc_html($e) . '</li>';
                    }
                    echo '</ul></details>';
                }
                echo '</div>';
                delete_transient('psc_import_result_' . get_current_user_id());
            }
        }

        // ---- Render UI -------------------------------------------------------
        $catalogs = get_posts([
            'post_type'   => 'psc_catalog',
            'numberposts' => -1,
            'post_status' => 'publish',
        ]);

        $action_url   = esc_url(admin_url('admin-post.php'));
        $download_url = esc_url(
            wp_nonce_url(admin_url('admin-post.php?action=psc_download_codes_template'), 'psc_download_codes_template')
        );

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Redemption Codes', 'prize-catalog-suite') . '</h1>';

        // Import CSV
        echo '<h2>' . esc_html__('Import Codes from CSV', 'prize-catalog-suite') . '</h2>';
        echo '<form method="post" action="' . $action_url . '" enctype="multipart/form-data" style="display:grid;grid-template-columns:repeat(4, minmax(220px, 1fr));gap:12px;align-items:end;">';
        wp_nonce_field('psc_import_codes');
        echo '<input type="hidden" name="action" value="psc_import_codes" />';
        echo '<p><label>CSV File<br><input type="file" name="codes_csv" accept=".csv" required></label></p>';
        echo '<p><label>Catalog for Imported Codes<br><select name="default_catalog_id"><option value="">' . esc_html__('None','prize-catalog-suite') . '</option>';
        foreach ($catalogs as $c) {
            echo '<option value="' . esc_attr($c->ID) . '">' . esc_html($c->post_title) . '</option>';
        }
        echo '</select></label></p>';
        echo '<p><label>Duplicate Codes<br><select name="dup_behavior"><option value="update">Update existing</option><option value="skip">Skip existing</option></select></label></p>';
        echo '<p><label>Generate Prefix (if code blank)<br><input type="text" name="gen_prefix" value="PRIZE-"></label></p>';
        echo '<p style="grid-column:1/-1;"><button class="button button-primary">Import CSV</button> ';
        echo '<span style="margin-left:10px;color:#555;">Expected headers: <code>code, status, notes, account_number, first_name, last_name, company, address1, address2, city, state, postal_code, cell, email, preferred_branch, dollars_earned</code></span></p>';
        echo '</form>';

        // Template download
        echo '<p style="margin-top:10px;"><a href="' . $download_url . '" class="button">' . esc_html__('Download CSV Template', 'prize-catalog-suite') . '</a> <span style="margin-left:8px;color:#555;">(' . esc_html__('Includes required headers only', 'prize-catalog-suite') . ')</span></p>';

        $repair_url = esc_url(
            wp_nonce_url(admin_url('admin-post.php?action=psc_repair_database'), 'psc_repair_database')
        );
        echo '<p><a href="' . $repair_url . '" class="button">' . esc_html__('Update Database', 'prize-catalog-suite') . '</a></p>';

        // Bulk Generate
        echo '<h2 style="margin-top:24px;">' . esc_html__('Bulk Generate', 'prize-catalog-suite') . '</h2>';
        echo '<form method="post" style="display:grid;grid-template-columns:repeat(4, minmax(200px, 1fr));gap:12px;align-items:end;">';
        wp_nonce_field('psc_gen_codes');
        echo '<p><label>Prefix<br><input name="prefix" type="text" value="PRIZE-"></label></p>';
        echo '<p><label>Count<br><input name="count" type="number" min="1" value="20"></label></p>';
        echo '<p><label>Value ($)<br><input name="value" type="number" step="0.01" min="0" value="100"></label></p>';
        echo '<p><label>Catalog<br><select name="catalog_id" required>';
        echo '<option value="">' . esc_html__('— Choose —', 'prize-catalog-suite') . '</option>';
        foreach ($catalogs as $c) {
            echo '<option value="' . esc_attr($c->ID) . '">' . esc_html($c->post_title) . '</option>';
        }
        echo '</select></label></p>';
        echo '<p><button class="button button-primary" name="psc_generate_codes" value="1">' . esc_html__('Generate', 'prize-catalog-suite') . '</button></p>';
        echo '</form>';

        // ---- Bulk Delete Controls (separate form, avoids nested forms) -------
        echo '<h2 style="margin-top:24px;">' . esc_html__('Recent Codes', 'prize-catalog-suite') . '</h2>';

        echo '<form method="post" action="' . $action_url . '" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;margin:10px 0 12px;">';
        wp_nonce_field('psc_export_recent_codes', 'psc_export_recent_codes_nonce');
        echo '<input type="hidden" name="action" value="psc_export_recent_codes" />';
        echo '<p style="margin:0;"><label>Export Catalog<br><select name="catalog_id" required>';
        echo '<option value="">' . esc_html__('Choose catalog', 'prize-catalog-suite') . '</option>';
        foreach ($catalogs as $c) {
            echo '<option value="' . esc_attr($c->ID) . '">' . esc_html($c->post_title) . '</option>';
        }
        echo '</select></label></p>';
        echo '<p style="margin:0;"><button type="submit" class="button">' . esc_html__('Export All Codes for Catalog', 'prize-catalog-suite') . '</button></p>';
        echo '</form>';

        echo '<form id="psc-bulk-delete-form" method="post" action="' . $action_url . '" style="margin: 10px 0 12px;">';
        wp_nonce_field('psc_bulk_delete_codes', 'psc_bulk_delete_codes_nonce');
        echo '<input type="hidden" name="action" value="psc_bulk_delete_codes" />';
        echo '<select name="bulk_action" style="min-width:160px;">';
        echo '<option value="">' . esc_html__('Bulk actions', 'prize-catalog-suite') . '</option>';
        echo '<option value="delete">' . esc_html__('Delete', 'prize-catalog-suite') . '</option>';
        echo '</select> ';
        echo '<button type="submit" class="button action" id="psc-bulk-apply">' . esc_html__('Apply', 'prize-catalog-suite') . '</button>';
        echo '<span style="margin-left:10px;color:#666;">' . esc_html__('Select codes below, then choose Delete and Apply.', 'prize-catalog-suite') . '</span>';
        echo '</form>';

        $per_page     = 25;
        $current_page = isset($_GET['codes_paged']) ? max(1, absint($_GET['codes_paged'])) : 1;
        $total_codes  = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$codes_tbl}");
        $total_pages  = max(1, (int) ceil($total_codes / $per_page));
        if ($current_page > $total_pages) {
            $current_page = $total_pages;
        }
        $offset = ($current_page - 1) * $per_page;

        $page_links = paginate_links([
            'base'      => add_query_arg('codes_paged', '%#%', admin_url('admin.php?page=psc-codes')),
            'format'    => '',
            'prev_text' => __('&laquo; Previous', 'prize-catalog-suite'),
            'next_text' => __('Next &raquo;', 'prize-catalog-suite'),
            'total'     => $total_pages,
            'current'   => $current_page,
            'type'      => 'array',
        ]);

        if ($total_codes > 0) {
            $first_item = $offset + 1;
            $last_item  = min($offset + $per_page, $total_codes);
            echo '<div class="tablenav top" style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin:10px 0;">';
            echo '<div class="displaying-num">' . esc_html(sprintf(__('%1$d-%2$d of %3$d codes', 'prize-catalog-suite'), $first_item, $last_item, $total_codes)) . '</div>';
            if ($page_links) {
                echo '<div class="tablenav-pages">' . wp_kses_post(implode(' ', $page_links)) . '</div>';
            }
            echo '</div>';
        }

        // Recent Codes list
        echo '<table class="widefat"><thead><tr>';
        // Add checkbox column first
        echo '<th style="width:28px;"><input type="checkbox" id="psc-cb-all" aria-label="Select all"></th>';

        foreach (['ID','Code','Status','Value','Catalog','Account #','First Name','Last Name','Company','Email','Used','Actions'] as $h) {
            echo '<th>' . esc_html__($h, 'prize-catalog-suite') . '</th>';
        }
        echo '</tr></thead><tbody>';

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$codes_tbl} ORDER BY id DESC LIMIT %d OFFSET %d",
            $per_page,
            $offset
        ));
        foreach ($rows as $r) {
            $rid = (int) $r->id;

            $delete_url = wp_nonce_url(
                admin_url('admin-post.php?action=psc_delete_code&code_id=' . $rid),
                'psc_delete_code_' . $rid
            );

            echo '<tr>';
            echo '<td><input type="checkbox" class="psc-code-cb" value="' . esc_attr($rid) . '" aria-label="Select code"></td>';
            echo '<td>' . esc_html($rid) . '</td>';
            echo '<td><code>' . esc_html($r->code) . '</code></td>';
            echo '<td>' . esc_html($r->status) . '</td>';
            echo '<td>' . esc_html(number_format((float) $r->dollars_earned, 2)) . '</td>';
            echo '<td>' . esc_html(get_the_title((int) $r->catalog_id)) . '</td>';
            $display_first_name = $r->first_name ?? '';
            $display_last_name = $r->last_name ?? '';
            if ($display_first_name === '' && $display_last_name === '' && !empty($r->assigned_name)) {
                $display_name_parts = preg_split('/\s+/', trim($r->assigned_name), 2);
                $display_first_name = $display_name_parts[0] ?? '';
                $display_last_name = $display_name_parts[1] ?? '';
            }
            echo '<td>' . esc_html($r->account_number ?? '') . '</td>';
            echo '<td>' . esc_html($display_first_name) . '</td>';
            echo '<td>' . esc_html($display_last_name) . '</td>';
            echo '<td>' . esc_html($r->company_name ?? '') . '</td>';
            echo '<td>' . esc_html($r->email) . '</td>';
            echo '<td>' . esc_html($r->used_at) . '</td>';
            echo '<td style="white-space:nowrap;">';

            if ($r->status === 'unused') {
                echo '<form method="post" style="display:inline;">';
                wp_nonce_field('psc_void');
                echo '<input type="hidden" name="code_id" value="' . esc_attr($rid) . '" />';
                echo '<button class="button-link" name="psc_void_code" value="1">' . esc_html__('Void', 'prize-catalog-suite') . '</button>';
                echo '</form> ';
            }

            echo '<button type="button" class="button-link psc-edit-toggle" data-target="#psc-edit-' . esc_attr($rid) . '">Edit</button> ';
            echo '<a class="submitdelete" href="' . esc_url($delete_url) . '" onclick="return confirm(\'Delete this code? This cannot be undone.\');">' .
                esc_html__('Delete', 'prize-catalog-suite') .
                '</a>';

            echo '</td>';
            echo '</tr>';

            echo '<tr id="psc-edit-' . esc_attr($rid) . '" class="psc-edit-row" style="display:none;background:#f9f9f9;"><td colspan="13">';
            echo '<form method="post" style="display:grid;grid-template-columns:repeat(6, minmax(160px,1fr));gap:8px;">';
            wp_nonce_field('psc_update_code');
            echo '<input type="hidden" name="code_id" value="' . esc_attr($rid) . '" />';
            echo '<p><label>Value ($)<br><input name="dollars_earned" type="number" step="0.01" value="' . esc_attr($r->dollars_earned) . '"></label></p>';
            echo '<p><label>Catalog<br><select name="catalog_id" required>';
            foreach ($catalogs as $c) {
                echo '<option value="' . esc_attr($c->ID) . '" ' . selected((int) $r->catalog_id, (int) $c->ID, false) . '>' . esc_html($c->post_title) . '</option>';
            }
            echo '</select></label></p>';
            $first_name = $r->first_name ?? '';
            $last_name = $r->last_name ?? '';
            if ($first_name === '' && $last_name === '' && !empty($r->assigned_name)) {
                $name_parts = preg_split('/\s+/', trim($r->assigned_name), 2);
                $first_name = $name_parts[0] ?? '';
                $last_name = $name_parts[1] ?? '';
            }
            echo '<p><label>Account Number<br><input name="account_number" type="text" value="' . esc_attr($r->account_number ?? '') . '"></label></p>';
            echo '<p><label>First Name<br><input name="first_name" type="text" value="' . esc_attr($first_name) . '"></label></p>';
            echo '<p><label>Last Name<br><input name="last_name" type="text" value="' . esc_attr($last_name) . '"></label></p>';
            echo '<p><label>Company<br><input name="company_name" type="text" value="' . esc_attr($r->company_name ?? '') . '"></label></p>';
            echo '<p><label>Email<br><input name="email" type="email" value="' . esc_attr($r->email) . '"></label></p>';
            echo '<p><label>Phone<br><input name="phone" type="text" value="' . esc_attr($r->phone) . '"></label></p>';
            echo '<p><label>Address 1<br><input name="address1" type="text" value="' . esc_attr($r->address1) . '"></label></p>';
            echo '<p><label>Address 2<br><input name="address2" type="text" value="' . esc_attr($r->address2) . '"></label></p>';
            echo '<p><label>City<br><input name="city" type="text" value="' . esc_attr($r->city) . '"></label></p>';
            echo '<p><label>State<br><input name="state" type="text" value="' . esc_attr($r->state) . '"></label></p>';
            echo '<p><label>Postal<br><input name="postal_code" type="text" value="' . esc_attr($r->postal_code) . '"></label></p>';
            echo '<p><label>Country<br><input name="country" type="text" value="' . esc_attr($r->country) . '"></label></p>';
            echo '<p><label>Preferred Branch<br><input name="preferred_branch" type="text" value="' . esc_attr($r->preferred_branch) . '"></label></p>';
            echo '<p style="grid-column:1/-1;"><button class="button button-primary" name="psc_update_code" value="1">' . esc_html__('Save', 'prize-catalog-suite') . '</button></p>';
            echo '</form>';
            echo '</td></tr>';
        }

        if (!$rows) {
            echo '<tr><td colspan="13">' . esc_html__('No codes found.', 'prize-catalog-suite') . '</td></tr>';
        }

        echo '</tbody></table>';

        if ($total_codes > 0 && $page_links) {
            echo '<div class="tablenav bottom" style="display:flex;align-items:center;justify-content:flex-end;margin:10px 0;">';
            echo '<div class="tablenav-pages">' . wp_kses_post(implode(' ', $page_links)) . '</div>';
            echo '</div>';
        }

        // Toggle JS + Bulk delete collector
        ?>
        <script>
        // Edit toggle
        document.querySelectorAll(".psc-edit-toggle").forEach(function(btn){
            btn.addEventListener("click", function(){
                var row = document.querySelector(this.dataset.target);
                if (row) {
                    row.style.display = (row.style.display === "none" || !row.style.display) ? "" : "none";
                }
            });
        });

        // Select all
        var cbAll = document.getElementById('psc-cb-all');
        if (cbAll) {
            cbAll.addEventListener('change', function(){
                document.querySelectorAll('.psc-code-cb').forEach(function(cb){
                    cb.checked = cbAll.checked;
                });
            });
        }

        // Bulk delete submit: collect selected ids into the bulk form before submit
        var bulkForm = document.getElementById('psc-bulk-delete-form');
        var applyBtn  = document.getElementById('psc-bulk-apply');

        if (bulkForm && applyBtn) {
            bulkForm.addEventListener('submit', function(e){
                // Remove any previous hidden inputs
                bulkForm.querySelectorAll('input[name="code_ids[]"]').forEach(function(el){ el.remove(); });

                var actionSel = bulkForm.querySelector('select[name="bulk_action"]');
                var actionVal = actionSel ? actionSel.value : '';

                if (actionVal !== 'delete') {
                    return;
                }

                var ids = [];
                document.querySelectorAll('.psc-code-cb:checked').forEach(function(cb){
                    ids.push(cb.value);
                });

                if (!ids.length) {
                    e.preventDefault();
                    window.location = "<?php echo esc_js( admin_url('admin.php?page=psc-codes&psc_msg=none_selected') ); ?>";
                    return;
                }

                if (!confirm('Delete selected codes? This cannot be undone.')) {
                    e.preventDefault();
                    return;
                }

                ids.forEach(function(id){
                    var input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'code_ids[]';
                    input.value = id;
                    bulkForm.appendChild(input);
                });
            });
        }
        </script>
        <?php

        echo '</div>'; // .wrap
    }

    /**
     * admin-post handler: Delete a single code (allowed even if redeemed/used).
     */
    public function handle_delete_code() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'prize-catalog-suite'));
        }

        $code_id = isset($_GET['code_id']) ? absint($_GET['code_id']) : 0;
        if (!$code_id) {
            wp_safe_redirect(admin_url('admin.php?page=psc-codes&psc_msg=invalid'));
            exit;
        }

        check_admin_referer('psc_delete_code_' . $code_id);

        global $wpdb;
        $codes_tbl = $wpdb->prefix . 'psc_codes';
        $logs_tbl  = $wpdb->prefix . 'psc_code_logs';

        $code_str = $wpdb->get_var($wpdb->prepare("SELECT code FROM $codes_tbl WHERE id=%d", $code_id));
        $deleted  = $wpdb->delete($codes_tbl, ['id' => $code_id], ['%d']);

        $user = wp_get_current_user();
        $wpdb->insert($logs_tbl, [
            'code_id'    => $code_id,
            'action'     => 'deleted',
            'actor_id'   => (int) ($user ? $user->ID : 0),
            'actor_name' => $user ? $user->user_login : '',
            'note'       => 'Deleted code ' . (string) $code_str,
            'created_at' => current_time('mysql'),
        ]);

        wp_safe_redirect(admin_url('admin.php?page=psc-codes&psc_msg=deleted'));
        exit;
    }

    /**
     * admin-post handler: Bulk delete codes (allowed even if redeemed/used).
     */
    public function handle_bulk_delete_codes() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'prize-catalog-suite'));
        }

        if (!check_admin_referer('psc_bulk_delete_codes', 'psc_bulk_delete_codes_nonce')) {
            wp_die(__('Invalid request', 'prize-catalog-suite'));
        }

        $bulk_action = isset($_POST['bulk_action']) ? sanitize_key($_POST['bulk_action']) : '';
        if ($bulk_action !== 'delete') {
            wp_safe_redirect(admin_url('admin.php?page=psc-codes&psc_msg=invalid'));
            exit;
        }

        $ids = isset($_POST['code_ids']) ? (array) $_POST['code_ids'] : [];
        $ids = array_values(array_filter(array_map('absint', $ids)));

        if (!$ids) {
            wp_safe_redirect(admin_url('admin.php?page=psc-codes&psc_msg=none_selected'));
            exit;
        }

        global $wpdb;
        $codes_tbl = $wpdb->prefix . 'psc_codes';
        $logs_tbl  = $wpdb->prefix . 'psc_code_logs';
        $user      = wp_get_current_user();

        $deleted_count = 0;

        foreach ($ids as $code_id) {
            $code_str = $wpdb->get_var($wpdb->prepare("SELECT code FROM $codes_tbl WHERE id=%d", $code_id));

            $ok = $wpdb->delete($codes_tbl, ['id' => $code_id], ['%d']);
            if ($ok !== false && $ok > 0) {
                $deleted_count++;
            }

            $wpdb->insert($logs_tbl, [
                'code_id'    => $code_id,
                'action'     => 'deleted',
                'actor_id'   => (int) ($user ? $user->ID : 0),
                'actor_name' => $user ? $user->user_login : '',
                'note'       => 'Bulk deleted code ' . (string) $code_str,
                'created_at' => current_time('mysql'),
            ]);
        }

        wp_safe_redirect(admin_url('admin.php?page=psc-codes&psc_msg=bulk_deleted&n=' . $deleted_count));
        exit;
    }

    /**
     * admin-post handler: Run database repair/update manually.
     */
    public function handle_repair_database() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'prize-catalog-suite'));
        }
        if (!wp_verify_nonce($_GET['_wpnonce'] ?? '', 'psc_repair_database')) {
            wp_die(__('Invalid request', 'prize-catalog-suite'));
        }

        if (class_exists('PSC_Core')) {
            PSC_Core::instance()->repair_database_schema();
            update_option('psc_db_version', PSC_DB_VERSION);
        }

        wp_safe_redirect(admin_url('admin.php?page=psc-codes&psc_msg=db_updated'));
        exit;
    }

    /**
     * admin-post handler: Export recent codes for one catalog.
     */
    public function handle_export_recent_codes() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'prize-catalog-suite'));
        }
        if (!check_admin_referer('psc_export_recent_codes', 'psc_export_recent_codes_nonce')) {
            wp_die(__('Invalid request', 'prize-catalog-suite'));
        }

        $catalog_id = isset($_POST['catalog_id']) ? absint($_POST['catalog_id']) : 0;
        if (!$catalog_id || get_post_type($catalog_id) !== 'psc_catalog') {
            wp_die(__('Please choose a valid catalog.', 'prize-catalog-suite'));
        }

        global $wpdb;
        $codes_tbl = $wpdb->prefix . 'psc_codes';

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$codes_tbl} WHERE catalog_id = %d ORDER BY id DESC",
            $catalog_id
        ));

        while (ob_get_level() > 0) { @ob_end_clean(); }

        $catalog_slug = sanitize_title(get_the_title($catalog_id));
        if (!$catalog_slug) {
            $catalog_slug = 'catalog-' . $catalog_id;
        }

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=recent-codes-' . $catalog_slug . '.csv');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        fputcsv($out, [
            'id','code','status','dollars_earned','catalog_id','catalog_name','account_number','first_name','last_name','assigned_name','company_name',
            'email','phone','address1','address2','city','state','postal_code','country','preferred_branch',
            'created_at','updated_at','used_at','notes'
        ]);

        foreach ($rows as $row) {
            fputcsv($out, [
                (int) $row->id,
                $row->code,
                $row->status,
                $row->dollars_earned,
                (int) $row->catalog_id,
                get_the_title((int) $row->catalog_id),
                $row->account_number ?? '',
                $row->first_name ?? '',
                $row->last_name ?? '',
                $row->assigned_name,
                $row->company_name ?? '',
                $row->email,
                $row->phone,
                $row->address1,
                $row->address2,
                $row->city,
                $row->state,
                $row->postal_code,
                $row->country,
                $row->preferred_branch,
                $row->created_at,
                $row->updated_at,
                $row->used_at,
                $row->notes,
            ]);
        }

        fflush($out);
        fclose($out);
        exit;
    }

    /**
     * admin-post handler: Import codes from CSV.
     */
    public function handle_import_codes() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'prize-catalog-suite'));
        }
        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce($_POST['_wpnonce'], 'psc_import_codes')) {
            wp_die(__('Invalid request', 'prize-catalog-suite'));
        }

        if (empty($_FILES['codes_csv']['tmp_name']) || !is_uploaded_file($_FILES['codes_csv']['tmp_name'])) {
            wp_die(__('No CSV file uploaded.', 'prize-catalog-suite'));
        }

        $dup_behavior      = ($_POST['dup_behavior'] ?? 'skip') === 'update' ? 'update' : 'skip';
        $default_catalog   = intval($_POST['default_catalog_id'] ?? 0);
        $gen_prefix        = sanitize_text_field($_POST['gen_prefix'] ?? 'PRIZE-');

        $result = [
            'inserted' => 0,
            'updated'  => 0,
            'skipped'  => 0,
            'errors'   => [],
        ];

        global $wpdb;
        $codes_tbl = $wpdb->prefix . 'psc_codes';
        $logs_tbl  = $wpdb->prefix . 'psc_code_logs';
        $user      = wp_get_current_user();

        $fh = fopen($_FILES['codes_csv']['tmp_name'], 'r');
        if (!$fh) {
            wp_die(__('Failed to open CSV file.', 'prize-catalog-suite'));
        }

        $header = fgetcsv($fh);
        if (!$header) {
            fclose($fh);
            wp_die(__('CSV appears to be empty.', 'prize-catalog-suite'));
        }

        $map = [];
        foreach ($header as $i => $h) {
            $key = strtolower(trim($h));
            $map[$key] = $i;
        }

        $expected_header = [
            'code','status','notes','account_number','first_name','last_name','company','address1','address2',
            'city','state','postal_code','cell','email','preferred_branch','dollars_earned'
        ];
        $normalized_header = array_map(function($h) {
            return strtolower(trim((string) $h));
        }, $header);

        foreach ($expected_header as $index => $expected_key) {
            if (count($normalized_header) !== count($expected_header) || !isset($normalized_header[$index]) || $normalized_header[$index] !== $expected_key) {
                fclose($fh);
                wp_die(
                    esc_html__(
                        'CSV headers must be exactly: code, status, notes, account_number, first_name, last_name, company, address1, address2, city, state, postal_code, cell, email, preferred_branch, dollars_earned',
                        'prize-catalog-suite'
                    )
                );
            }
        }

        if (!isset($map['code']) && empty($gen_prefix)) {
            fclose($fh);
            wp_die(__('CSV missing "code" column and no generation prefix provided.', 'prize-catalog-suite'));
        }

        $allowed_status = ['unused','used','void'];

        while (($row = fgetcsv($fh)) !== false) {
            $get = function($key) use ($map, $row) {
                if (!isset($map[$key])) return '';
                $idx = $map[$key];
                return isset($row[$idx]) ? trim((string) $row[$idx]) : '';
            };

            $code = $get('code');
            if ($code === '') {
                $code = $this->generate_code($gen_prefix);
            }
            $code = sanitize_text_field($code);

            $catalog_id = $default_catalog;
            $value      = $this->parse_money_value($get('dollars_earned'));
            $status     = strtolower($get('status') ?: 'unused');
            if (!in_array($status, $allowed_status, true)) $status = 'unused';
            $company_raw = $get('company');
            $first_name = sanitize_text_field($get('first_name'));
            $last_name  = sanitize_text_field($get('last_name'));
            $full_name  = trim($first_name . ' ' . $last_name);

            $data = [
                'code'             => $code,
                'status'           => $status,
                'dollars_earned'   => $value,
                'assigned_name'    => $full_name,
                'account_number'   => sanitize_text_field($get('account_number')),
                'first_name'       => $first_name,
                'last_name'        => $last_name,
                'company_name'     => $this->sanitize_import_text($company_raw),
                'address1'         => sanitize_text_field($get('address1')),
                'address2'         => sanitize_text_field($get('address2')),
                'city'             => sanitize_text_field($get('city')),
                'state'            => sanitize_text_field($get('state')),
                'postal_code'      => sanitize_text_field($get('postal_code')),
                'country'          => '',
                'preferred_branch' => sanitize_text_field($get('preferred_branch')),
                'phone'            => sanitize_text_field($get('cell')),
                'email'            => sanitize_email($get('email')),
                'catalog_id'       => $catalog_id ?: null,
                'notes'            => sanitize_textarea_field($get('notes')),
                'updated_at'       => current_time('mysql'),
            ];

            $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM $codes_tbl WHERE code=%s", $code));

            if ($existing) {
                if ($dup_behavior === 'update') {
                    $ok = $wpdb->update($codes_tbl, $data, ['id' => (int) $existing->id]);
                    if ($ok !== false) {
                        $result['updated']++;
                        $wpdb->insert($logs_tbl, [
                            'code_id'    => (int) $existing->id,
                            'action'     => 'imported',
                            'actor_id'   => (int) ($user ? $user->ID : 0),
                            'actor_name' => $user ? $user->user_login : '',
                            'note'       => 'CSV update',
                            'created_at' => current_time('mysql'),
                        ]);
                    } else {
                        $result['errors'][] = "Failed to update code {$code}";
                    }
                } else {
                    $result['skipped']++;
                }
            } else {
                $data['created_at'] = current_time('mysql');
                $ok = $wpdb->insert($codes_tbl, $data);
                if ($ok !== false) {
                    $result['inserted']++;
                    $wpdb->insert($logs_tbl, [
                        'code_id'    => (int) $wpdb->insert_id,
                        'action'     => 'imported',
                        'actor_id'   => (int) ($user ? $user->ID : 0),
                        'actor_name' => $user ? $user->user_login : '',
                        'note'       => 'CSV insert',
                        'created_at' => current_time('mysql'),
                    ]);
                } else {
                    $result['errors'][] = "Failed to insert code {$code}";
                }
            }
        }

        fclose($fh);

        set_transient('psc_import_result_' . get_current_user_id(), $result, MINUTE_IN_SECONDS * 10);
        wp_safe_redirect(admin_url('admin.php?page=psc-codes&psc_import_done=1'));
        exit;
    }

    /**
     * admin-post handler: Download CSV template (header-safe).
     */
    public function handle_download_template() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'prize-catalog-suite'));
        }
        if (!wp_verify_nonce($_GET['_wpnonce'] ?? '', 'psc_download_codes_template')) {
            wp_die(__('Invalid request', 'prize-catalog-suite'));
        }

        while (ob_get_level() > 0) { @ob_end_clean(); }

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=codes-template.csv');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        fputcsv($out, [
            'code','status','notes','account_number','first_name','last_name','company','address1','address2',
            'city','state','postal_code','cell','email','preferred_branch','dollars_earned'
        ]);
        fflush($out);
        fclose($out);
        exit;
    }

    /**
     * Code generator (prefix + six-character suffix).
     * Uses high-contrast alphanumerics (no I, O, 1, 0).
     */
    private function generate_code($prefix = 'PRIZE-') {
        $chars  = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $suffix = '';
        for ($i = 0; $i < 6; $i++) {
            $suffix .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return strtoupper($prefix) . $suffix;
    }

    private function parse_money_value($value) {
        $value = trim((string) $value);
        if ($value === '') {
            return 0.00;
        }

        $value = str_replace(',', '', $value);
        $value = preg_replace('/[^0-9.\-]/', '', $value);

        if ($value === '' || $value === '-' || $value === '.') {
            return 0.00;
        }

        return round((float) $value, 2);
    }

    private function sanitize_import_text($value) {
        $value = wp_unslash((string) $value);
        $value = str_replace(
            [chr(145), chr(146), chr(130), chr(180), chr(96)],
            "'",
            $value
        );
        $value = str_replace(
            [chr(147), chr(148), chr(132)],
            '"',
            $value
        );
        $value = str_replace(
            ["\xE2\x80\x98", "\xE2\x80\x99", "\xE2\x80\x9B", '&#039;', '&apos;', '&rsquo;', '&lsquo;'],
            "'",
            $value
        );
        $value = html_entity_decode($value, ENT_QUOTES, get_bloginfo('charset') ?: 'UTF-8');
        return sanitize_text_field($value);
    }
}

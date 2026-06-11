<?php
if (!defined('ABSPATH')) exit;

/**
 * Admin list columns and behaviors for Catalogs & Prizes.
 */
class PSC_Admin_Columns {

    public function __construct() {
        // Catalogs list: add ID column + render + sort + CSS/JS
        add_filter('manage_psc_catalog_posts_columns',        [$this, 'catalogs_add_id_column']);
        add_action('manage_psc_catalog_posts_custom_column',  [$this, 'catalogs_render_id_column'], 10, 2);
        add_filter('manage_edit-psc_catalog_sortable_columns',[$this, 'catalogs_make_id_sortable']);
        add_action('pre_get_posts',                           [$this, 'catalogs_sort_by_id']);
        add_action('admin_head-edit.php',                     [$this, 'catalogs_list_css_js']);

        // Prizes list: add Catalog Name/ID/Value + render + sort + CSS/JS
        add_filter('manage_psc_prize_posts_columns',          [$this, 'prizes_add_columns']);
        add_action('manage_psc_prize_posts_custom_column',    [$this, 'prizes_render_columns'], 10, 2);
        add_filter('manage_edit-psc_prize_sortable_columns',  [$this, 'prizes_make_sortable']);
        add_action('pre_get_posts',                           [$this, 'prizes_sort_query']);
        add_action('admin_head-edit.php',                     [$this, 'prizes_list_css']);
    }

    /* -------------------------------------------------------------------------
     * Catalogs: ID column (+ copy)
     * ---------------------------------------------------------------------- */

    /**
     * Add "ID" column to Catalogs list.
     */
    public function catalogs_add_id_column($columns) {
        $new = [];
        foreach ($columns as $key => $label) {
            $new[$key] = $label;
            if ($key === 'cb') {
                $new['psc_id'] = __('ID', 'prize-catalog-suite');
                $new['psc_shortcode'] = __('Shortcode', 'prize-catalog-suite');
            }
        }

        // Fallback: if 'cb' wasn't present for any reason, add at the start.
        if (!isset($new['psc_id'])) {
            $new = array_merge([
                'psc_id' => __('ID', 'prize-catalog-suite'),
                'psc_shortcode' => __('Shortcode', 'prize-catalog-suite'),
            ], $columns);
        }

        return $new;
    }

    /**
     * Render ID value + copy button.
     */
    public function catalogs_render_id_column($column, $post_id) {
        if ($column === 'psc_id') {
            $id = (int) $post_id;

            echo '<span class="psc-id-val" data-id="' . esc_attr($id) . '">' . esc_html($id) . '</span> ';
            echo '<button type="button" class="button-link psc-copy-id" aria-label="' .
                esc_attr__('Copy Catalog ID', 'prize-catalog-suite') . '" data-id="' . esc_attr($id) . '">'
                . esc_html__('Copy', 'prize-catalog-suite') . '</button>';
            return;
        }

        if ($column === 'psc_shortcode') {
            static $shortcode_index = 0;
            $id = (int) $post_id;
            $shortcode = '[psc_catalog id="' . $id . '" columns="3" orderby="value" order="asc"]';

            echo '<code class="psc-shortcode-val">' . esc_html($shortcode) . '</code> ';
            echo '<button type="button" class="button-link psc-copy-shortcode" aria-label="' .
                esc_attr__('Copy Shortcode', 'prize-catalog-suite') . '" data-idx="' . $shortcode_index . '">'
                . esc_html__('Copy', 'prize-catalog-suite') . '</button>';

            // Store in a JS array that will be output at the bottom
            add_action('admin_footer', function() use ($shortcode, $shortcode_index) {
                static $printed = false;
                if (!$printed) {
                    echo "<script>window._pscShortcodes = window._pscShortcodes || {}; </script>";
                    $printed = true;
                }
                echo '<script>window._pscShortcodes[' . $shortcode_index . '] = ' . wp_json_encode($shortcode) . ';</script>';
            }, 99);

            $shortcode_index++;
            return;
        }
    }

    /**
     * Make sortable by database ID.
     */
    public function catalogs_make_id_sortable($columns) {
        $columns['psc_id'] = 'ID';
        return $columns;
    }

    /**
     * Apply sorting by ID on Catalogs screen.
     */
    public function catalogs_sort_by_id($query) {
        if (!is_admin() || !$query->is_main_query()) return;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || $screen->id !== 'edit-psc_catalog') return;

        $orderby = $query->get('orderby');
        if ($orderby === 'ID') {
            $query->set('orderby', 'ID');
        }
    }

    /**
     * Inject CSS/JS for Catalogs list screen: column sizing + copy button.
     */
    public function catalogs_list_css_js() {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || $screen->id !== 'edit-psc_catalog') return;
        ?>
        <style>
            .fixed .column-psc_id { width: 80px; text-align: left; }
            .fixed .column-psc_shortcode { width: 380px; text-align: left; }
            .column-psc_id .psc-id-val { font-weight: 600; }
            .column-psc_id .psc-copy-id { margin-left: 4px; }
            .column-psc_shortcode code { background: #f0f0f1; padding: 2px 6px; border-radius: 3px; font-size: 12px; }
            .column-psc_shortcode .psc-copy-shortcode { margin-left: 4px; }
        </style>
        <script>
        (function(){
            function copyToClipboard(btn, text, label) {
                if (!text) return;

                var success = false;
                var original = btn.textContent;

                // Try 1: Modern Clipboard API
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    try {
                        navigator.clipboard.writeText(text).then(function(){
                            btn.textContent = 'Copied';
                            setTimeout(function(){ btn.textContent = original; }, 1200);
                        }).catch(function(){
                            // Try 2: execCommand fallback
                            if (!success && fallbackCopy(text)) {
                                success = true;
                                btn.textContent = 'Copied';
                                setTimeout(function(){ btn.textContent = original; }, 1200);
                            } else if (!success) {
                                window.prompt('Copy ' + label + ':', text);
                            }
                        });
                        return;
                    } catch(e) {}
                }

                // Try 2: execCommand fallback (works on HTTP)
                if (!success && fallbackCopy(text)) {
                    btn.textContent = 'Copied';
                    setTimeout(function(){ btn.textContent = original; }, 1200);
                    return;
                }

                // Try 3: Prompt fallback
                window.prompt('Copy ' + label + ':', text);
            }

            function fallbackCopy(text) {
                var textarea = document.createElement('textarea');
                textarea.value = text;
                textarea.style.position = 'fixed';
                textarea.style.left = '-9999px';
                textarea.style.top = '0';
                document.body.appendChild(textarea);
                textarea.focus();
                textarea.select();
                try {
                    var ok = document.execCommand('copy');
                    document.body.removeChild(textarea);
                    return ok;
                } catch (err) {
                    document.body.removeChild(textarea);
                    return false;
                }
            }

            document.addEventListener('click', function (e) {
                var btn = e.target;
                while (btn && btn !== document.body) {
                    if (btn.classList && (btn.classList.contains('psc-copy-id') || btn.classList.contains('psc-copy-shortcode'))) {
                        break;
                    }
                    btn = btn.parentNode;
                }

                if (
                    !btn ||
                    btn === document.body ||
                    !btn.classList ||
                    (!btn.classList.contains('psc-copy-id') && !btn.classList.contains('psc-copy-shortcode'))
                ) {
                    return;
                }

                e.preventDefault();

                if (btn.classList.contains('psc-copy-id')) {
                    copyToClipboard(btn, btn.getAttribute('data-id'), 'Catalog ID');
                    return;
                }

                if (btn.classList.contains('psc-copy-shortcode')) {
                    var idx = btn.getAttribute('data-idx');
                    var shortcode = window._pscShortcodes && window._pscShortcodes[idx] ? window._pscShortcodes[idx] : '';
                    copyToClipboard(btn, shortcode, 'Shortcode');
                    return;
                }
            }, false);
        })();
        </script>
        <?php
    }

    /* -------------------------------------------------------------------------
     * Prizes: Catalog Name, Catalog ID (+ copy), Dollar Value
     * ---------------------------------------------------------------------- */

    /**
     * Add custom columns to Prizes list.
     */
    public function prizes_add_columns($columns) {
        $new = [];
        foreach ($columns as $key => $label) {
            $new[$key] = $label;
            if ($key === 'title') {
                $new['psc_catalog_name'] = __('Catalog', 'prize-catalog-suite');
                $new['psc_catalog_id']   = __('Catalog ID', 'prize-catalog-suite');
                $new['psc_value']        = __('Dollar Value', 'prize-catalog-suite');
            }
        }
        // Ensure they exist even if 'title' wasn't in the loop for any reason
        if (!isset($new['psc_catalog_name'])) $new['psc_catalog_name'] = __('Catalog', 'prize-catalog-suite');
        if (!isset($new['psc_catalog_id']))   $new['psc_catalog_id']   = __('Catalog ID', 'prize-catalog-suite');
        if (!isset($new['psc_value']))        $new['psc_value']        = __('Dollar Value', 'prize-catalog-suite');

        return $new;
    }

    /**
     * Render custom columns for Prizes list.
     */
    public function prizes_render_columns($column, $post_id) {
        if ($column === 'psc_catalog_name') {
            $catalog_id = (int) get_post_meta($post_id, 'psc_catalog_id', true);
            if ($catalog_id) {
                $title     = get_the_title($catalog_id);
                $edit_link = get_edit_post_link($catalog_id, '');
                if ($title) {
                    echo $edit_link
                        ? '<a href="' . esc_url($edit_link) . '" title="' . esc_attr__('Edit Catalog', 'prize-catalog-suite') . '">' . esc_html($title) . '</a>'
                        : '<span>' . esc_html($title) . '</span>';
                } else {
                    echo '<span class="psc-muted">(' . esc_html__('untitled', 'prize-catalog-suite') . ')</span>';
                }
            } else {
                echo '<span class="psc-muted">—</span>';
            }
            return;
        }

        if ($column === 'psc_catalog_id') {
            $catalog_id = (int) get_post_meta($post_id, 'psc_catalog_id', true);
            if ($catalog_id) {
                $title = get_the_title($catalog_id);
                echo '<span class="psc-col-catalog-id" title="' . esc_attr($title ?: '') . '">' . esc_html($catalog_id) . '</span> ';
                echo '<button type="button" class="button-link psc-copy-catalog-id" aria-label="' .
                    esc_attr__('Copy Catalog ID', 'prize-catalog-suite') .
                    '" data-id="' . esc_attr($catalog_id) . '">' . esc_html__('Copy', 'prize-catalog-suite') . '</button>';
            } else {
                echo '<span class="psc-col-catalog-id psc-muted">—</span>';
            }
            return;
        }

        if ($column === 'psc_value') {
            $value = get_post_meta($post_id, 'psc_value', true);
            if ($value === '' || $value === null) {
                echo '<span class="psc-col-value psc-muted">—</span>';
            } else {
                echo '<span class="psc-col-value">$' . esc_html(number_format((float) $value, 2)) . '</span>';
            }
            return;
        }
    }

    /**
     * Make Prize columns sortable.
     */
    public function prizes_make_sortable($columns) {
        $columns['psc_catalog_name'] = 'psc_catalog_name';
        $columns['psc_catalog_id']   = 'psc_catalog_id';
        $columns['psc_value']        = 'psc_value';
        return $columns;
    }

    /**
     * Apply sorting for custom Prize columns.
     */
    public function prizes_sort_query($query) {
        if (!is_admin() || !$query->is_main_query()) return;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || $screen->id !== 'edit-psc_prize') return;

        $orderby = $query->get('orderby');

        if ($orderby === 'psc_catalog_id') {
            $query->set('meta_key', 'psc_catalog_id');
            $query->set('orderby', 'meta_value_num');

        } elseif ($orderby === 'psc_value') {
            $query->set('meta_key', 'psc_value');
            $query->set('orderby', 'meta_value_num');

        } elseif ($orderby === 'psc_catalog_name') {
            global $wpdb;

            // Join to prize->catalog relationship via postmeta, then to catalogs posts table
            add_filter('posts_join', function ($join) use ($wpdb) {
                if (strpos($join, "m_cat.meta_key") === false) {
                    $join .= " LEFT JOIN {$wpdb->postmeta} AS m_cat ON ({$wpdb->posts}.ID = m_cat.post_id AND m_cat.meta_key = 'psc_catalog_id')";
                }
                if (strpos($join, "p_cat.ID") === false) {
                    $join .= " LEFT JOIN {$wpdb->posts} AS p_cat ON (p_cat.ID = CAST(m_cat.meta_value AS UNSIGNED))";
                }
                return $join;
            });

            add_filter('posts_orderby', function ($orderby_sql) use ($wpdb, $query) {
                $order = strtoupper($query->get('order')) === 'ASC' ? 'ASC' : 'DESC';
                // Sort by catalog title, fallback to post_date (stable ordering)
                return "p_cat.post_title {$order}, {$wpdb->posts}.post_date DESC";
            });

            add_filter('posts_groupby', function ($groupby) use ($wpdb) {
                // Group by posts.ID to avoid duplicates after joins
                if (!$groupby) $groupby = "{$wpdb->posts}.ID";
                return $groupby;
            });
        }
    }

    /**
     * Inject CSS/JS for Prizes list (column widths + copy helper).
     */
    public function prizes_list_css() {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || $screen->id !== 'edit-psc_prize') return;
        ?>
        <style>
            .fixed .column-psc_catalog_name { width: 220px; }
            .fixed .column-psc_catalog_id   { width: 110px; }
            .fixed .column-psc_value        { width: 120px; }
            .column-psc_catalog_name .psc-muted,
            .column-psc_catalog_id .psc-muted,
            .column-psc_value .psc-muted { color: #777; }
            .column-psc_catalog_id .psc-copy-catalog-id { margin-left: 4px; }
        </style>
        <script>
        (function(){
            document.addEventListener('click', function (e) {
                if (!e.target.classList.contains('psc-copy-catalog-id')) return;
                e.preventDefault();
                var id = e.target.getAttribute('data-id');
                if (!id) return;

                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(id).then(function(){
                        e.target.textContent = 'Copied';
                        setTimeout(function(){ e.target.textContent = 'Copy'; }, 1200);
                    }).catch(function(){
                        window.prompt('Copy Catalog ID:', id);
                    });
                } else {
                    window.prompt('Copy Catalog ID:', id);
                }
            }, false);
        })();
        </script>
        <?php
    }
}

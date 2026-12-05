<?php
/**
 * Customers with saved measurements: one page at a time for the Customers screen, and a CSV export.
 */
if (!defined('ABSPATH')) {
    exit;
}

class Frebix_Measurements_Customers {

    const PER_PAGE = 20;

    private static $instance = null;

    public static function instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('admin_post_frebix_measurements_export', array($this, 'export_csv'));
    }

    /**
     * Customers who saved measurements (as one set or as profiles), newest change first.
     *
     * One WP_User_Query with a limit: WordPress loads the users and their meta in a few queries,
     * however many customers there are.
     *
     * @param array $args search (name or email), paged (1-based), per_page.
     * @return array{rows: array, total: int, pages: int}
     */
    public function query($args = array()) {
        $args = wp_parse_args($args, array('search' => '', 'paged' => 1, 'per_page' => self::PER_PAGE));
        $per_page = max(1, min(500, (int) $args['per_page']));
        $paged = max(1, (int) $args['paged']);

        $query_args = array(
            'number'      => $per_page,
            'paged'       => $paged,
            'count_total' => true,
            'fields'      => 'all',
            'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin screen, paged, customers with saved measurements only.
                'relation' => 'AND',
                array(
                    'relation' => 'OR',
                    array('key' => '_frebix_measurements', 'compare' => 'EXISTS'),
                    array('key' => '_frebix_measurement_profiles', 'compare' => 'EXISTS'),
                ),
                array(
                    'relation' => 'OR',
                    'frebix_updated' => array('key' => '_frebix_measurements_updated', 'compare' => 'EXISTS'),
                    array('key' => '_frebix_measurements_updated', 'compare' => 'NOT EXISTS'),
                ),
            ),
            'orderby'     => array('frebix_updated' => 'DESC', 'ID' => 'DESC'),
        );

        $search = trim((string) $args['search']);
        if ('' !== $search) {
            $query_args['search'] = '*' . $search . '*';
            $query_args['search_columns'] = array('user_login', 'user_email', 'user_nicename', 'display_name');
        }

        $query = new WP_User_Query($query_args);
        $rows = array();
        foreach ($query->get_results() as $user) {
            $rows[] = $this->row_for($user);
        }
        $total = (int) $query->get_total();

        return array(
            'rows'  => $rows,
            'total' => $total,
            'pages' => (int) ceil($total / $per_page),
        );
    }

    /** One customer's saved sets: the default profile first, else their single saved set. */
    private function row_for($user) {
        $sets = array();
        $profiles = get_user_meta($user->ID, '_frebix_measurement_profiles', true);
        foreach (is_array($profiles) ? $profiles : array() as $profile) {
            if (!empty($profile['measurements']) && is_array($profile['measurements'])) {
                $sets[] = array(
                    'name'         => isset($profile['name']) ? (string) $profile['name'] : '',
                    'measurements' => $profile['measurements'],
                    'unit'         => Frebix_Measurements::sanitize_unit(isset($profile['unit']) ? $profile['unit'] : ''),
                    'default'      => !empty($profile['is_default']),
                );
            }
        }
        usort($sets, function ($a, $b) {
            return (int) $b['default'] - (int) $a['default'];
        });
        if (!$sets) {
            $main = get_user_meta($user->ID, '_frebix_measurements', true);
            if (is_array($main) && $main) {
                $sets[] = array(
                    'name'         => '',
                    'measurements' => $main,
                    'unit'         => Frebix_Measurements::sanitize_unit(get_user_meta($user->ID, '_frebix_measurements_unit', true)),
                    'default'      => true,
                );
            }
        }
        $updated = (string) get_user_meta($user->ID, '_frebix_measurements_updated', true);
        return array(
            'customer_id'    => (int) $user->ID,
            'customer_name'  => $user->display_name,
            'customer_email' => $user->user_email,
            'sets'           => $sets,
            'updated_at'     => $updated,
        );
    }

    /** "Bust 92 · Waist 76 cm" for one set. */
    public static function summary($set) {
        $parts = array();
        foreach ((array) $set['measurements'] as $key => $value) {
            if ('' === (string) $value || is_array($value)) {
                continue;
            }
            $parts[] = Frebix_Measurements::label_for($key) . ' ' . $value;
        }
        if (!$parts) {
            return '';
        }
        return implode(' · ', $parts) . ' ' . Frebix_Measurements::unit_label($set['unit']);
    }

    public static function export_url() {
        return wp_nonce_url(admin_url('admin-post.php?action=frebix_measurements_export'), 'frebix_measurements_export');
    }

    /** CSV export of every customer's saved measurements (one row per saved set). */
    public function export_csv() {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You do not have permission to export measurements.', 'frebix-measurements'), '', array('response' => 403));
        }
        check_admin_referer('frebix_measurements_export');

        $fields = Frebix_Measurements::instance()->fields_by_id();
        $ids = array_keys($fields);
        $all = array();
        $page = 1;
        do {
            $batch = $this->query(array('paged' => $page, 'per_page' => 200));
            foreach ($batch['rows'] as $row) {
                $all[] = $row;
                foreach ($row['sets'] as $set) {
                    foreach (array_keys((array) $set['measurements']) as $key) {
                        if (!in_array($key, $ids, true)) {
                            $ids[] = $key;
                        }
                    }
                }
            }
            $page++;
        } while ($page <= $batch['pages']);

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="measurements-' . gmdate('Y-m-d') . '.csv"');

        $out = fopen('php://output', 'w');
        $head = array(__('Customer', 'frebix-measurements'), __('Email', 'frebix-measurements'), __('Profile', 'frebix-measurements'), __('Unit', 'frebix-measurements'), __('Updated', 'frebix-measurements'));
        foreach ($ids as $id) {
            $head[] = Frebix_Measurements::label_for($id);
        }
        fputcsv($out, array_map(array(__CLASS__, 'csv_cell'), $head));
        foreach ($all as $row) {
            foreach ($row['sets'] as $set) {
                $line = array($row['customer_name'], $row['customer_email'], $set['name'], Frebix_Measurements::unit_label($set['unit']), $row['updated_at']);
                foreach ($ids as $id) {
                    $line[] = isset($set['measurements'][$id]) ? (string) $set['measurements'][$id] : '';
                }
                fputcsv($out, array_map(array(__CLASS__, 'csv_cell'), $line));
            }
        }
        fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output stream for the CSV download, not a file.
        exit;
    }

    /** A cell that a spreadsheet will not run as a formula. */
    public static function csv_cell($value) {
        $value = (string) $value;
        if ('' !== $value && in_array($value[0], array('=', '+', '-', '@', "\t", "\r"), true) && !is_numeric($value)) {
            $value = "'" . $value;
        }
        return $value;
    }
}

Frebix_Measurements_Customers::instance();

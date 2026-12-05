<?php
/**
 * My account > My measurements: the customer's saved measurement sets, with "Make default" and "Delete".
 *
 * Only added when nothing else (a theme, another plugin) already gives My account a "measurements"
 * page, and only while customer profiles are switched on.
 */
if (!defined('ABSPATH')) {
    exit;
}

class Frebix_Measurements_Account {

    const ENDPOINT = 'measurements';

    private static $instance = null;

    /** Whether this plugin provides the endpoint on this request. */
    private $owns = false;

    public static function instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_filter('woocommerce_get_query_vars', array($this, 'query_vars'), 20);
        add_filter('woocommerce_account_menu_items', array($this, 'menu_item'), 20);
        add_filter('woocommerce_endpoint_' . self::ENDPOINT . '_title', array($this, 'title'), 20);
        add_action('woocommerce_account_' . self::ENDPOINT . '_endpoint', array($this, 'render'));
        add_action('template_redirect', array($this, 'handle_action'));
        add_action('wp_loaded', array($this, 'maybe_flush'), 20);
    }

    public function owns_endpoint() {
        return $this->owns;
    }

    public function query_vars($vars) {
        $this->owns = false;
        if (!Frebix_Measurements::profiles_on() || isset($vars[self::ENDPOINT])) {
            return $vars;
        }
        $vars[self::ENDPOINT] = self::ENDPOINT;
        $this->owns = true;
        return $vars;
    }

    /** New or removed endpoint: rewrite rules are rebuilt once, not on every request. */
    public function maybe_flush() {
        if (!function_exists('WC') || !WC()->query) {
            return;
        }
        WC()->query->get_query_vars(); // runs the filter above
        $want = $this->owns ? 'on' : 'off';
        $had = get_option('frebix_measurements_endpoint', '');
        if ($had === $want) {
            return;
        }
        update_option('frebix_measurements_endpoint', $want, true);
        if ('on' === $want || 'on' === $had) {
            flush_rewrite_rules(false);
        }
    }

    public function menu_item($items) {
        if (!$this->owns || isset($items[self::ENDPOINT])) {
            return $items;
        }
        $out = array();
        foreach ($items as $key => $label) {
            if ('edit-address' === $key || 'customer-logout' === $key) {
                if (!isset($out[self::ENDPOINT])) {
                    $out[self::ENDPOINT] = __('My measurements', 'frebix-measurements');
                }
            }
            $out[$key] = $label;
        }
        if (!isset($out[self::ENDPOINT])) {
            $out[self::ENDPOINT] = __('My measurements', 'frebix-measurements');
        }
        return $out;
    }

    public function title($title) {
        return $this->owns ? __('My measurements', 'frebix-measurements') : $title;
    }

    /** The customer's saved sets: profiles, or the one set saved before profiles existed. */
    public static function sets($user_id) {
        $sets = array();
        $profiles = get_user_meta($user_id, '_frebix_measurement_profiles', true);
        foreach (is_array($profiles) ? $profiles : array() as $profile) {
            if (empty($profile['id'])) {
                continue;
            }
            $sets[] = array(
                'id'           => (string) $profile['id'],
                'name'         => isset($profile['name']) ? (string) $profile['name'] : '',
                'measurements' => isset($profile['measurements']) ? (array) $profile['measurements'] : array(),
                'unit'         => Frebix_Measurements::sanitize_unit(isset($profile['unit']) ? $profile['unit'] : ''),
                'default'      => !empty($profile['is_default']),
                'updated'      => isset($profile['updated_at']) ? (string) $profile['updated_at'] : '',
            );
        }
        if (!$sets) {
            $main = get_user_meta($user_id, '_frebix_measurements', true);
            if (is_array($main) && $main) {
                $sets[] = array(
                    'id'           => '',
                    'name'         => __('Your measurements', 'frebix-measurements'),
                    'measurements' => $main,
                    'unit'         => Frebix_Measurements::sanitize_unit(get_user_meta($user_id, '_frebix_measurements_unit', true)),
                    'default'      => true,
                    'updated'      => (string) get_user_meta($user_id, '_frebix_measurements_updated', true),
                );
            }
        }
        return $sets;
    }

    public function render() {
        if (!$this->owns || !is_user_logged_in()) {
            return;
        }
        wp_enqueue_style('frebix-measurements-front', FREBIX_MEASUREMENTS_URL . 'assets/css/frontend.css', array(), FREBIX_MEASUREMENTS_VERSION);
        $sets = self::sets(get_current_user_id());
        $action_url = wc_get_account_endpoint_url(self::ENDPOINT);
        ?>
        <div class="frebix-account-measurements">
            <?php if (!$sets) : ?>
                <p><?php esc_html_e('You have no saved measurements yet. They are saved here when you enter them on a product page with "Save to my account" ticked.', 'frebix-measurements'); ?></p>
            <?php else : ?>
                <p><?php esc_html_e('To change a set, open any product that takes measurements, choose the set and save it again.', 'frebix-measurements'); ?></p>
                <?php foreach ($sets as $set) : ?>
                    <section class="frebix-account-set">
                        <h3>
                            <?php echo esc_html($set['name']); ?>
                            <?php if ($set['default'] && $set['id']) : ?>
                                <small class="frebix-account-default"><?php esc_html_e('Default', 'frebix-measurements'); ?></small>
                            <?php endif; ?>
                        </h3>
                        <table class="shop_table shop_table_responsive frebix-account-table">
                            <tbody>
                                <?php foreach ($set['measurements'] as $key => $value) :
                                    if ('' === (string) $value || is_array($value)) continue; ?>
                                    <tr>
                                        <th scope="row"><?php echo esc_html(Frebix_Measurements::label_for($key)); ?></th>
                                        <td><?php echo esc_html($value . ' ' . Frebix_Measurements::unit_label($set['unit'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <form method="post" action="<?php echo esc_url($action_url); ?>" class="frebix-account-actions">
                            <?php wp_nonce_field('frebix_measurements_account', 'frebix_measurements_account_nonce'); ?>
                            <input type="hidden" name="frebix_profile" value="<?php echo esc_attr($set['id']); ?>">
                            <?php if ($set['id'] && !$set['default']) : ?>
                                <button type="submit" name="frebix_measurements_action" value="default" class="button"><?php esc_html_e('Make default', 'frebix-measurements'); ?></button>
                            <?php endif; ?>
                            <button type="submit" name="frebix_measurements_action" value="delete" class="button"><?php esc_html_e('Delete', 'frebix-measurements'); ?></button>
                        </form>
                    </section>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php
    }

    /** "Make default" and "Delete" from the account page (the customer's own sets only). */
    public function handle_action() {
        if (!$this->owns || empty($_POST['frebix_measurements_action']) || !is_user_logged_in()) {
            return;
        }
        if (!isset($_POST['frebix_measurements_account_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['frebix_measurements_account_nonce'])), 'frebix_measurements_account')) {
            return;
        }
        $action = sanitize_key(wp_unslash($_POST['frebix_measurements_action']));
        $profile_id = isset($_POST['frebix_profile']) ? sanitize_text_field(wp_unslash($_POST['frebix_profile'])) : '';
        $user_id = get_current_user_id();
        $manager = Frebix_Measurements_Profiles::instance();

        if ('default' === $action && '' !== $profile_id && $manager->set_default_profile($profile_id, $user_id)) {
            wc_add_notice(__('Default measurements changed.', 'frebix-measurements'));
        } elseif ('delete' === $action) {
            if ('' === $profile_id) {
                delete_user_meta($user_id, '_frebix_measurements');
                delete_user_meta($user_id, '_frebix_measurements_unit');
                delete_user_meta($user_id, '_frebix_measurements_updated');
                wc_add_notice(__('Measurements deleted.', 'frebix-measurements'));
            } elseif ($manager->delete_profile($profile_id, $user_id)) {
                wc_add_notice(__('Measurements deleted.', 'frebix-measurements'));
            }
        }
        wp_safe_redirect(wc_get_account_endpoint_url(self::ENDPOINT));
        exit;
    }
}

Frebix_Measurements_Account::instance();

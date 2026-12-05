<?php
/**
 * Main plugin class: fields, settings, the product-page button and panel.
 */
if (!defined('ABSPATH')) {
    exit;
}

class Frebix_Measurements {

    private static $instance = null;
    private $measurement_fields;
    private $button_position;

    /** Where the button can go (settings value => label is in the admin screen). */
    const POSITIONS = array('before_variations', 'after_variations', 'before_add_to_cart', 'after_add_to_cart', 'after_short_description', 'after_product_summary');

    public static function instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        self::move_old_names();
        $this->measurement_fields = $this->get_measurement_fields();
        $this->get_button_position();
        $this->init_hooks();

        // Product edit box ("Per Product" mode, product override, "measurements required").
        if (is_admin() && class_exists('Frebix_Measurements_Product_Box')) {
            new Frebix_Measurements_Product_Box();
        }
    }

    private function get_button_position() {
        $ui = self::ui_settings();
        $this->button_position = $ui['button_position'];
    }

    private function init_hooks() {
        add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_assets'));
        add_action('wp_footer', array($this, 'display_measurement_offcanvas'));

        // Register button placement on wp_loaded
        add_action('wp_loaded', array($this, 'register_button_placement'));

        // Order handling is managed by Frebix_Measurements_Orders, the cart by Frebix_Measurements_Cart.
    }

    /**
     * One-time move (2.2.1): settings saved under the names older versions used get their own
     * frebix_measurements_ names. Runs once per site; old values win only where nothing new exists yet.
     */
    public static function move_old_names() {
        if (get_option('frebix_measurements_names_moved')) {
            return;
        }
        // org-precheck: off
        $map = array(
            'frebix_measurement_fields'   => 'frebix_measurements_fields',
            'frebix_measurement_unit'     => 'frebix_measurements_unit',
            'frebix_display_mode'         => 'frebix_measurements_display_mode',
            'frebix_ui_settings'          => 'frebix_measurements_ui',
            'frebix_customer_unit_switch' => 'frebix_measurements_unit_switch',
            'frebix_profiles_enabled'     => 'frebix_measurements_profiles_on',
            'frebix_max_profiles'         => 'frebix_measurements_max_profiles',
            'frebix_selected_categories'  => 'frebix_measurements_categories',
        );
        // org-precheck: on
        $missing = new stdClass();
        foreach ($map as $old => $new) {
            $value = get_option($old, $missing);
            if ($value === $missing) {
                continue;
            }
            $now = get_option($new, $missing);
            // An empty new value (nothing chosen yet) never hides a real old one.
            if ($now === $missing || '' === $now || array() === $now) {
                update_option($new, $value);
            }
            delete_option($old);
        }
        update_option('frebix_measurements_names_moved', '2.2.1', false);
    }

    /* ------------------------------------------------------------------
     * Settings helpers
     * ------------------------------------------------------------------ */

    /** Default look settings (stored English text is translated when shown, see translate_default()). */
    public static function ui_defaults() {
        return array(
            'button_text'      => 'Add measurements',
            'button_bg'        => '#1b1f22',
            'button_color'     => '#ffffff',
            'button_radius'    => '6',
            'button_width'     => '100',
            'button_position'  => 'after_variations',
            'offcanvas_header' => 'My measurements',
            'offcanvas_width'  => '420',
            'form_save_text'   => 'Save measurements',
        );
    }

    /**
     * The look settings, each one checked: colours are hex colours, sizes are whole numbers in range,
     * the position is a known one. Anything else falls back to the default, so a bad saved value
     * can never break the page CSS.
     */
    public static function ui_settings() {
        $saved = get_option('frebix_measurements_ui', array());
        if (!is_array($saved)) {
            $saved = array();
        }
        $d = self::ui_defaults();
        $ui = wp_parse_args($saved, $d);
        return array(
            'button_text'      => self::text_or_default($ui['button_text'], $d['button_text']),
            'button_bg'        => self::hex_or_default($ui['button_bg'], $d['button_bg']),
            'button_color'     => self::hex_or_default($ui['button_color'], $d['button_color']),
            'button_radius'    => (string) self::clamp($ui['button_radius'], 0, 50, (int) $d['button_radius']),
            'button_width'     => (string) self::clamp($ui['button_width'], 10, 100, (int) $d['button_width']),
            'button_position'  => in_array($ui['button_position'], self::POSITIONS, true) ? $ui['button_position'] : $d['button_position'],
            'offcanvas_header' => self::text_or_default($ui['offcanvas_header'], $d['offcanvas_header']),
            'offcanvas_width'  => (string) self::clamp($ui['offcanvas_width'], 300, 700, (int) $d['offcanvas_width']),
            'form_save_text'   => self::text_or_default($ui['form_save_text'], $d['form_save_text']),
        );
    }

    public static function hex_or_default($value, $default) {
        $hex = is_string($value) ? sanitize_hex_color(trim($value)) : null;
        return $hex ? $hex : $default;
    }

    /** Tags and attributes allowed in the plugin's own inline SVG drawings (icons, the dress form). */
    public static function kses_svg() {
        $a = array_fill_keys(array('class', 'd', 'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'width', 'height', 'viewbox', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'aria-hidden', 'focusable', 'data-line', 'xmlns'), true);
        return array_fill_keys(array('svg', 'g', 'path', 'circle', 'rect', 'line', 'ellipse'), $a);
    }

    public static function clamp($value, $min, $max, $default) {
        if (!is_numeric($value)) {
            return $default;
        }
        return max($min, min($max, (int) round((float) $value)));
    }

    private static function text_or_default($value, $default) {
        $value = is_string($value) ? trim($value) : '';
        return '' === $value ? $default : $value;
    }

    /** 'cm' or 'inches'; anything else is the store unit. */
    public static function sanitize_unit($unit) {
        $unit = is_string($unit) ? sanitize_key($unit) : '';
        if (in_array($unit, array('cm', 'inches'), true)) {
            return $unit;
        }
        return self::store_unit();
    }

    public static function store_unit() {
        return 'inches' === get_option('frebix_measurements_unit', 'cm') ? 'inches' : 'cm';
    }

    public static function unit_label($unit) {
        return 'inches' === $unit ? __('in', 'frebix-measurements') : __('cm', 'frebix-measurements');
    }

    public static function unit_switch_on() {
        return 'yes' === get_option('frebix_measurements_unit_switch', 'yes');
    }

    public static function profiles_on() {
        return 'yes' === get_option('frebix_measurements_profiles_on', 'yes');
    }

    /** How many saved sets a customer may keep. */
    public static function max_profiles() {
        $max = 1;
        
        return $max;
    }

    /**
     * Text the plugin stored in English (default field names, help text, button labels) shown in the
     * visitor's language. Text the shop owner typed themselves is returned unchanged.
     */
    public static function translate_default($text) {
        if (!is_string($text) || '' === $text) {
            return $text;
        }
        $map = array(
            'add measurements'  => __('Add measurements', 'frebix-measurements'),
            'my measurements'   => __('My measurements', 'frebix-measurements'),
            'save measurements' => __('Save measurements', 'frebix-measurements'),
            'bust'              => __('Bust', 'frebix-measurements'),
            'waist'             => __('Waist', 'frebix-measurements'),
            'hips'              => __('Hips', 'frebix-measurements'),
            'upper body'        => __('Upper body', 'frebix-measurements'),
            'lower body'        => __('Lower body', 'frebix-measurements'),
            'general'           => __('General', 'frebix-measurements'),
            'enter bust measurement'  => __('Enter bust measurement', 'frebix-measurements'),
            'enter waist measurement' => __('Enter waist measurement', 'frebix-measurements'),
            'enter hips measurement'  => __('Enter hips measurement', 'frebix-measurements'),
            'measure around the fullest part of your bust' => __('Measure around the fullest part of your bust', 'frebix-measurements'),
            'measure around your natural waistline'        => __('Measure around your natural waistline', 'frebix-measurements'),
            'measure around the fullest part of your hips' => __('Measure around the fullest part of your hips', 'frebix-measurements'),
        );
        $key = strtolower(trim($text));
        return isset($map[$key]) ? $map[$key] : $text;
    }

    /* ------------------------------------------------------------------
     * Fields
     * ------------------------------------------------------------------ */

    public function get_measurement_fields() {
        if (!empty($this->measurement_fields) && is_array($this->measurement_fields)) {
            return $this->measurement_fields;
        }

        $fields = get_option('frebix_measurements_fields', array());

        if (!is_array($fields)) {
            $fields = maybe_unserialize($fields);
        }

        if (!is_array($fields) || empty($fields)) {
            $fields = self::default_fields();
        } else {
            // Every field gets a stable id once; values are stored under it, so renaming a field keeps them.
            $normalised = self::normalise_fields($fields);
            if ($normalised !== $fields) {
                update_option('frebix_measurements_fields', $normalised);
            }
            $fields = $normalised;
        }

        $this->measurement_fields = $fields;
        return $this->measurement_fields;
    }

    /** Forget the cached fields (after the Fields page saves). */
    public function reset_fields() {
        $this->measurement_fields = null;
    }

    /** The fields keyed by their id. */
    public function fields_by_id() {
        $out = array();
        foreach ($this->get_measurement_fields() as $field) {
            if (is_array($field) && !empty($field['id'])) {
                $out[$field['id']] = $field;
            }
        }
        return $out;
    }

    /**
     * Give every field a stable id (the key its values are saved under).
     *
     * Until 2.1 values were saved under the field's name, so an existing field keeps its name
     * (as it was saved) as its id: saved customer values, profiles and old orders keep working
     * with no data rewritten. A name that cannot be used as a key (brackets, quotes, < > &) gets a
     * slug instead; such names never saved correctly before. Later renames leave the id alone.
     */
    public static function normalise_fields($fields) {
        $out = array();
        $used = array();
        foreach ((array) $fields as $field) {
            if (!is_array($field) || !isset($field['name']) || '' === trim((string) $field['name'])) {
                continue;
            }
            $id = isset($field['id']) ? (string) $field['id'] : '';
            if (!self::is_safe_id($id) || isset($used[strtolower($id)])) {
                $id = self::new_field_id((string) $field['name'], $used);
            }
            $used[strtolower($id)] = true;
            $field['id'] = $id;
            $out[] = $field;
        }
        return $out;
    }

    /** An id is a non-empty key without characters that break form names, HTML or JS. */
    public static function is_safe_id($id) {
        return is_string($id) && '' !== $id && strlen($id) <= 100 && $id === trim($id)
            && !preg_match('/[\[\]"\'<>&\\\\\x00-\x1f]/', $id);
    }

    /** A new id from a field name: the name itself when it is a safe key, else a slug; never one already used. */
    public static function new_field_id($name, $used = array()) {
        $candidate = trim(sanitize_text_field($name));
        if (!self::is_safe_id($candidate)) {
            $candidate = sanitize_title($name);
            if ('' === $candidate) {
                $candidate = 'field';
            }
        }
        $id = $candidate;
        $n = 2;
        while (isset($used[strtolower($id)])) {
            $id = $candidate . '-' . $n++;
        }
        return $id;
    }

    /**
     * The label to show for a saved value: the field's current name (in the visitor's language when it
     * is a default name), else the name saved with the order, else the key itself (a removed field).
     */
    public static function label_for($key, $saved_labels = array()) {
        $fields = self::instance()->fields_by_id();
        if (isset($fields[$key]['name']) && '' !== $fields[$key]['name']) {
            return self::translate_default($fields[$key]['name']);
        }
        if (is_array($saved_labels) && !empty($saved_labels[$key])) {
            return self::translate_default((string) $saved_labels[$key]);
        }
        return self::translate_default(ucfirst(str_replace('_', ' ', (string) $key)));
    }

    public static function default_fields() {
        return self::normalise_fields(array(
            array(
                'name' => 'Bust',
                'type' => 'number',
                'required' => 1,
                'placeholder' => 'Enter bust measurement',
                'min' => 50,
                'max' => 200,
                'help_text' => 'Measure around the fullest part of your bust',
                'group' => 'Upper body'
            ),
            array(
                'name' => 'Waist',
                'type' => 'number',
                'required' => 1,
                'placeholder' => 'Enter waist measurement',
                'min' => 40,
                'max' => 180,
                'help_text' => 'Measure around your natural waistline',
                'group' => 'Upper body'
            ),
            array(
                'name' => 'Hips',
                'type' => 'number',
                'required' => 1,
                'placeholder' => 'Enter hips measurement',
                'min' => 50,
                'max' => 200,
                'help_text' => 'Measure around the fullest part of your hips',
                'group' => 'Lower body'
            )
        ));
    }

    /* ------------------------------------------------------------------
     * Where measurements show
     * ------------------------------------------------------------------ */

    public function register_button_placement() {
        $this->get_button_position();

        switch ($this->button_position) {
            case 'before_variations':
                add_action('woocommerce_before_variations_form', array($this, 'display_measurement_button'));
                // Simple products have no variations form: show the button before Add to cart instead.
                add_action('woocommerce_before_add_to_cart_button', array($this, 'display_measurement_button_non_variable'));
                break;
            case 'after_product_summary':
                add_action('woocommerce_after_single_product_summary', array($this, 'display_measurement_button'), 5);
                break;
            case 'before_add_to_cart':
                add_action('woocommerce_before_add_to_cart_button', array($this, 'display_measurement_button'));
                break;
            case 'after_add_to_cart':
                add_action('woocommerce_after_add_to_cart_button', array($this, 'display_measurement_button'));
                break;
            case 'after_short_description':
                add_action('woocommerce_single_product_summary', array($this, 'display_measurement_button'), 25);
                break;
            case 'after_variations':
            default:
                add_action('woocommerce_after_variations_form', array($this, 'display_measurement_button'));
                add_action('woocommerce_before_add_to_cart_button', array($this, 'display_measurement_button_non_variable'));
                break;
        }
    }

    public function should_display_measurements($product_id = null) {
        if ($product_id === null) {
            global $product;

            if (is_object($product) && method_exists($product, 'get_id')) {
                $product_id = $product->get_id();
            } elseif (is_numeric($product)) {
                $product_id = intval($product);
            } else {
                $post = get_queried_object();
                if ($post && isset($post->ID)) {
                    $product_id = $post->ID;
                } else {
                    return true;
                }
            }
        }

        $product_id = intval($product_id);

        if (!$product_id) {
            return true;
        }

        $product_override = get_post_meta($product_id, '_frebix_measurement_override', true);
        if ($product_override === 'enable') {
            return true;
        } elseif ($product_override === 'disable') {
            return false;
        }

        $mode = get_option('frebix_measurements_display_mode', 'global');

        switch ($mode) {
            case 'category':
                $selected_categories = get_option('frebix_measurements_categories', array());
                if (!is_array($selected_categories) || empty($selected_categories)) {
                    return true;
                }

                $product_categories = wp_get_post_terms($product_id, 'product_cat', array('fields' => 'ids'));
                if (is_wp_error($product_categories)) {
                    return true;
                }

                return !empty(array_intersect(array_map('intval', $selected_categories), $product_categories));

            case 'product':
                // Per product: only products whose edit screen says "Enable measurements" (handled above).
                return false;

            case 'global':
            default:
                return true;
        }
    }

    /* ------------------------------------------------------------------
     * Front end
     * ------------------------------------------------------------------ */

    public function enqueue_frontend_assets() {
        if (!is_product()) {
            return;
        }

        if (!$this->should_display_measurements()) {
            return;
        }

        wp_enqueue_style('frebix-measurements-front', FREBIX_MEASUREMENTS_URL . 'assets/css/frontend.css', array(), FREBIX_MEASUREMENTS_VERSION);
        wp_enqueue_script('frebix-measurements-front', FREBIX_MEASUREMENTS_URL . 'assets/js/frontend.js', array('jquery'), FREBIX_MEASUREMENTS_VERSION, true);

        $ui = self::ui_settings();
        $product_id = get_the_ID();

        wp_localize_script('frebix-measurements-front', 'frebix_measurements', array(
            'ajax_url'          => admin_url('admin-ajax.php'),
            'nonce'             => wp_create_nonce('frebix_measurements_nonce'),
            'nonce_action'      => 'frebix_measurements_nonce',
            'unit'              => self::store_unit(),
            'unit_switch'       => self::unit_switch_on() ? 'yes' : 'no',
            'is_user_logged_in' => is_user_logged_in(),
            'saved'             => $this->get_saved_measurements($product_id),
            'profiles'          => $this->profiles_for_panel(),
            'product_id'        => $product_id,
            'i18n'              => array(
                'cm'          => __('cm', 'frebix-measurements'),
                'in'          => __('in', 'frebix-measurements'),
                'enterOne'    => __('Please enter at least one measurement.', 'frebix-measurements'),
                'noProduct'   => __('Product not found. Please refresh the page.', 'frebix-measurements'),
                'saving'      => __('Saving…', 'frebix-measurements'),
                'saved'       => __('Measurements saved', 'frebix-measurements'),
                'update'      => __('Update measurements', 'frebix-measurements'),
                'error'       => __('Something went wrong. Please try again.', 'frebix-measurements'),
                'networkError'=> __('Could not save. Check your connection and try again.', 'frebix-measurements'),
                /* translators: %s: name of the next measurement. */
                'next'        => __('Next: %s', 'frebix-measurements'),
                'finish'      => __('Review and save', 'frebix-measurements'),
                /* translators: %d: how many more measurements. */
                'more'        => __('%d more', 'frebix-measurements'),
                'inInches'    => __('in inches', 'frebix-measurements'),
                'inCm'        => __('in cm', 'frebix-measurements'),
                /* translators: %s: the value in the other unit, e.g. 73.7 cm. */
                'thatIs'      => __('That is %s', 'frebix-measurements'),
                /* translators: 1: value typed with its unit, 2: the other unit, 3: the suggested value with its unit. */
                'looksOther'  => __('%1$s looks like %2$s. Did you mean %3$s?', 'frebix-measurements'),
                /* translators: %s: the suggested value with its unit. */
                'useValue'    => __('Use %s', 'frebix-measurements'),
                'closest'     => __('Closest standard size (helps our tailor)', 'frebix-measurements'),
                'needSome'    => __('Please add your measurements first.', 'frebix-measurements'),
                /* translators: %s: list of measurement names. */
                'missing'     => __('Please fill in: %s', 'frebix-measurements'),
                /* translators: %s: measurement name. */
                'slide'       => __('Slide to set %s', 'frebix-measurements'),
            ),
            'look'              => Frebix_Measurements_Look::get(),
            'required_product'  => $this->product_requires_measurements($product_id),
        ));

        $custom_css = "
            .frebix-measurement-trigger:not(.fxm-opt) {
                background: {$ui['button_bg']} !important;
                color: {$ui['button_color']} !important;
                border: 1px solid {$ui['button_bg']} !important;
                border-radius: {$ui['button_radius']}px !important;
                width: {$ui['button_width']}% !important;
            }
            .frebix-measurement-trigger:not(.fxm-opt):hover {
                opacity: 0.9;
            }
        ";

        wp_add_inline_style('frebix-measurements-front', $custom_css);
    }

    /**
     * What the panel opens with: this visit's values for the product, else the customer's default
     * profile, else their last saved values. Values only fill the panel; nothing is attached to the
     * cart until the customer saves.
     *
     * @return array{measurements: array, unit: string, profile_id: string}
     */
    public function get_saved_measurements($product_id = 0) {
        $empty = array('measurements' => array(), 'unit' => self::store_unit(), 'profile_id' => '');

        if ($product_id && function_exists('WC') && WC()->session) {
            $session = WC()->session->get('frebix_measurements_' . absint($product_id));
            if (!empty($session['measurements']) && is_array($session['measurements'])) {
                return array(
                    'measurements' => $session['measurements'],
                    'unit'         => self::sanitize_unit(isset($session['unit']) ? $session['unit'] : ''),
                    'profile_id'   => isset($session['profile_id']) ? (string) $session['profile_id'] : '',
                    'session'      => true,
                );
            }
        }

        if (!is_user_logged_in()) {
            return $empty;
        }

        $user_id = get_current_user_id();

        if (self::profiles_on() && class_exists('Frebix_Measurements_Profiles')) {
            $profile = Frebix_Measurements_Profiles::instance()->get_default_profile($user_id);
            if ($profile && !empty($profile['measurements'])) {
                return array(
                    'measurements' => (array) $profile['measurements'],
                    'unit'         => self::sanitize_unit(isset($profile['unit']) ? $profile['unit'] : ''),
                    'profile_id'   => (string) $profile['id'],
                );
            }
        }

        $measurements = get_user_meta($user_id, '_frebix_measurements', true);
        if (is_array($measurements) && $measurements) {
            return array(
                'measurements' => $measurements,
                'unit'         => self::sanitize_unit(get_user_meta($user_id, '_frebix_measurements_unit', true)),
                'profile_id'   => '',
            );
        }

        return $empty;
    }

    /** The signed-in customer's profiles for the panel's picker (empty when profiles are off). */
    public function profiles_for_panel() {
        if (!is_user_logged_in() || !self::profiles_on() || !class_exists('Frebix_Measurements_Profiles')) {
            return array();
        }
        $out = array();
        foreach (Frebix_Measurements_Profiles::instance()->get_profiles() as $profile) {
            if (empty($profile['id'])) {
                continue;
            }
            $out[] = array(
                'id'           => (string) $profile['id'],
                'name'         => isset($profile['name']) ? (string) $profile['name'] : '',
                'unit'         => self::sanitize_unit(isset($profile['unit']) ? $profile['unit'] : ''),
                'measurements' => isset($profile['measurements']) ? (array) $profile['measurements'] : array(),
                'is_default'   => !empty($profile['is_default']),
            );
        }
        return $out;
    }

    /**
     * Fallback for the variation positions on products without a variations form (simple, etc.).
     */
    public function display_measurement_button_non_variable() {
        global $product;
        if (is_object($product) && method_exists($product, 'is_type') && $product->is_type('variable')) {
            return;
        }
        $this->display_measurement_button();
    }

    public function display_measurement_button() {
        static $printed = array();

        if (!$this->should_display_measurements()) {
            return;
        }

        // Once per product, even if a theme fires more than one of the placement hooks.
        $printed_id = get_the_ID();
        if (isset($printed[$printed_id])) {
            return;
        }
        $printed[$printed_id] = true;

        $fields = $this->get_measurement_fields();
        if (empty($fields) || !is_array($fields)) {
            return;
        }

        $ui = self::ui_settings();
        $product_id = get_the_ID();
        $look = Frebix_Measurements_Look::get();
        $required = $this->product_requires_measurements($product_id);
        $summary = '<div class="fxm-summary" hidden><div class="fxm-summary-top"><b>' . esc_html__('Your measurements', 'frebix-measurements') . '</b><button type="button" class="fxm-edit">' . esc_html__('Edit', 'frebix-measurements') . '</button></div><p class="fxm-summary-vals"></p></div>';

        if ('yes' !== $look['fit_choice']) {
            ?>
            <div class="fxm-choice fxm-choice--button" data-fxm-choice data-size-mode="closest">
                <button type="button" class="frebix-measurement-trigger button alt" data-product-id="<?php echo esc_attr($product_id); ?>" aria-haspopup="dialog" aria-controls="frebix-measurements-offcanvas" aria-expanded="false">
                    <?php echo esc_html(self::translate_default($ui['button_text'])); ?>
                </button>
                <?php echo wp_kses($summary, array('div' => array('class' => true, 'hidden' => true), 'b' => array(), 'button' => array('type' => true, 'class' => true), 'p' => array('class' => true))); ?>
            </div>
            <?php
            return;
        }
        $vars = sprintf('--fxm-btn:%s;--fxm-btn-ink:%s;--fxm-tape:%s;', $ui['button_bg'], $ui['button_color'], $look['tape_color']);
        ?>
        <div class="fxm-choice" data-fxm-choice data-size-mode="<?php echo esc_attr($look['size_mode']); ?>" style="<?php echo esc_attr($vars); ?>">
            <div class="fxm-choice-opts<?php echo $required ? ' is-single' : ''; ?>" role="radiogroup" aria-label="<?php esc_attr_e('Fit', 'frebix-measurements'); ?>">
                <?php if (!$required) : ?>
                    <button type="button" role="radio" aria-checked="true" class="fxm-opt" data-fit="standard">
                        <b><?php esc_html_e('Standard size', 'frebix-measurements'); ?></b>
                        <span><?php esc_html_e('Choose your usual size', 'frebix-measurements'); ?></span>
                    </button>
                <?php endif; ?>
                <button type="button" role="radio" aria-checked="<?php echo $required ? 'true' : 'false'; ?>" class="fxm-opt frebix-measurement-trigger" data-fit="custom" data-product-id="<?php echo esc_attr($product_id); ?>" aria-haspopup="dialog" aria-controls="frebix-measurements-offcanvas" aria-expanded="false">
                    <b><?php esc_html_e('Made to measure', 'frebix-measurements'); ?></b>
                    <span><?php esc_html_e('Cut to your numbers', 'frebix-measurements'); ?></span>
                </button>
            </div>
            <input type="hidden" name="frebix_fit" value="<?php echo $required ? 'custom' : 'standard'; ?>" class="fxm-fit-input">
            <?php echo wp_kses($summary, array('div' => array('class' => true, 'hidden' => true), 'b' => array(), 'button' => array('type' => true, 'class' => true), 'p' => array('class' => true))); ?>
        </div>
        <?php
    }

    /** Whether the product (or its parent) says measurements are a must. */
    public function product_requires_measurements($product_id) {
        $product_id = absint($product_id);
        if (!$product_id) {
            return false;
        }
        $parent = wp_get_post_parent_id($product_id);
        return 'yes' === get_post_meta($parent ? $parent : $product_id, '_frebix_measurements_required', true);
    }

    public function display_measurement_offcanvas() {
        if (!is_product() || !$this->should_display_measurements()) {
            return;
        }

        $fields = $this->get_measurement_fields();
        if (empty($fields) || !is_array($fields)) {
            return;
        }

        $unit = self::store_unit();
        include FREBIX_MEASUREMENTS_PATH . 'templates/offcanvas.php';
    }
}

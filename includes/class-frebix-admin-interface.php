<?php
/**
 * Frebix Measurements - Admin Interface
 * Clean tabbed settings UI
 */
if (!defined('ABSPATH')) {
    exit;
}

class Frebix_Measurements_Admin {
    
    public function __construct() {
        $this->init_hooks();
    }
    
    private function init_hooks() {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
        
        // AJAX
        add_action('wp_ajax_frebix_save_settings', array($this, 'ajax_save_settings'));
        add_action('wp_ajax_frebix_save_fields', array($this, 'ajax_save_fields'));
    }
    
    const SLUG = 'frebix-measurements';

    /** Page hooks of this plugin's screens (for assets). */
    private $hooks = array();

    /**
     * Admin menu: one entry in the shared Frebix menu, Fields and Customers as tabs of it.
     * Page slugs are unchanged (admin.php?page=frebix-measurements / frebix-fields / frebix-customers).
     */
    public function add_admin_menu() {
        $this->hooks[] = Frebix_UI_V1::add_page(array(
            'slug'       => self::SLUG,
            'title'      => __('Measurements', 'frebix-measurements'),
            'callback'   => array($this, 'render_settings_page'),
            'file'       => FREBIX_MEASUREMENTS_FILE,
            'tagline'    => __('Customer measurements for made-to-measure clothing', 'frebix-measurements'),
            'version'    => FREBIX_MEASUREMENTS_VERSION,
            'capability' => 'manage_woocommerce',
        ));
        $this->hooks[] = Frebix_UI_V1::add_subpage(array(
            'slug'       => 'frebix-fields',
            'of'         => self::SLUG,
            'title'      => __('Fields', 'frebix-measurements'),
            'callback'   => array($this, 'render_fields_page'),
            'capability' => 'manage_woocommerce',
        ));
        $this->hooks[] = Frebix_UI_V1::add_subpage(array(
            'slug'       => 'frebix-customers',
            'of'         => self::SLUG,
            'title'      => __('Customers', 'frebix-measurements'),
            'callback'   => array($this, 'render_customers_page'),
            'capability' => 'manage_woocommerce',
        ));
    }

    /** The plugin's screens as tabs of the shared header. */
    private function header($active) {
        $tabs = array(
            self::SLUG         => array(__('Settings', 'frebix-measurements'), Frebix_UI_V1::url(self::SLUG)),
            'frebix-fields'    => array(__('Fields', 'frebix-measurements'), Frebix_UI_V1::url('frebix-fields')),
            'frebix-customers' => array(__('Customers', 'frebix-measurements'), Frebix_UI_V1::url('frebix-customers')),
        );
        Frebix_UI_V1::header(self::SLUG, $tabs, $active);
    }

    /**
     * Enqueue assets
     */
    public function enqueue_admin_assets($hook) {
        // Only this plugin's own screens
        if (!in_array($hook, $this->hooks, true)) {
            return;
        }
        
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script('wp-color-picker');
        
        wp_enqueue_style(
            'frebix-measurements-admin',
            FREBIX_MEASUREMENTS_URL . 'assets/css/admin.css',
            array('wp-color-picker'),
            FREBIX_MEASUREMENTS_VERSION
        );
        
        wp_enqueue_script(
            'frebix-measurements-admin',
            FREBIX_MEASUREMENTS_URL . 'assets/js/admin.js',
            array('jquery', 'jquery-ui-sortable', 'wp-color-picker'),
            FREBIX_MEASUREMENTS_VERSION,
            true
        );
        
        wp_localize_script('frebix-measurements-admin', 'frebix_measurements_admin', self::script_data());
    }

    /** Data and translated words for admin.js. */
    public static function script_data() {
        $data = array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('frebix_measurements_admin_nonce'),
            'i18n'     => array(
                'saving'        => __('Saving…', 'frebix-measurements'),
                'settingsSaved' => __('Settings saved', 'frebix-measurements'),
                'fieldsSaved'   => __('Fields saved', 'frebix-measurements'),
                'unknownError'  => __('Something went wrong. Please try again.', 'frebix-measurements'),
                'networkError'  => __('Could not reach the site. Check your connection and try again.', 'frebix-measurements'),
                /* translators: %s: HTTP status code. */
                'serverError'   => __('The site answered with an error (%s).', 'frebix-measurements'),
                'addOneField'   => __('Add at least one field.', 'frebix-measurements'),
                'removeField'   => __('Click again to remove', 'frebix-measurements'),
                'fieldName'     => __('Field name', 'frebix-measurements'),
                'group'         => __('Group', 'frebix-measurements'),
                'placeholder'   => __('Placeholder', 'frebix-measurements'),
                'min'           => __('Min', 'frebix-measurements'),
                'max'           => __('Max', 'frebix-measurements'),
                'required'      => __('Required', 'frebix-measurements'),
                'helpText'      => __('Help text', 'frebix-measurements'),
                'remove'        => __('Remove', 'frebix-measurements'),
                'egName'        => __('e.g. Bust', 'frebix-measurements'),
                'egGroup'       => __('e.g. Upper body', 'frebix-measurements'),
                'print'         => __('Measurements', 'frebix-measurements'),
                'picture'       => __('Picture', 'frebix-measurements'),
            ),
            'figures'  => self::figure_options(),
        );
        
        return $data;
    }

    /** Figure choices for the Fields screen's script (value => label, 'none' for no picture). */
    public static function figure_options() {
        $out = array();
        foreach (Frebix_Measurements_Look::figure_labels() as $key => $label) {
            $out[] = array('none' === $key || '' === $key ? 'none' : $key, $label);
        }
        return $out;
    }

    
    /**
     * Inline SVG helper
     */
    private function icon($name, $size = 16) {
        $icons = array(
            'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 1v6m0 10v6M4.22 4.22l4.24 4.24m7.08 7.08l4.24 4.24M1 12h6m10 0h6M4.22 19.78l4.24-4.24m7.08-7.08l4.24-4.24"/>',
            'ruler' => '<path d="M21.3 8.7 15.3 2.7a1 1 0 0 0-1.4 0l-12 12a1 1 0 0 0 0 1.4l6 6a1 1 0 0 0 1.4 0l12-12a1 1 0 0 0 0-1.4Z"/><path d="m7.5 10.5 2 2"/><path d="m10.5 7.5 2 2"/><path d="m13.5 4.5 2 2"/><path d="m4.5 13.5 2 2"/>',
            'button' => '<rect x="2" y="6" width="20" height="12" rx="2"/><path d="M8 12h8"/>',
            'panel' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M15 3v18"/>',
            'users' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/>',
            'list' => '<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>',
            'save' => '<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><path d="M17 21v-8H7v8M7 3v5h8"/>',
            'plus' => '<path d="M12 5v14M5 12h14"/>',
            'trash' => '<path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2m3 0v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/>',
            'grip' => '<circle cx="9" cy="6" r="1"/><circle cx="15" cy="6" r="1"/><circle cx="9" cy="12" r="1"/><circle cx="15" cy="12" r="1"/><circle cx="9" cy="18" r="1"/><circle cx="15" cy="18" r="1"/>',
            'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>',
            'check' => '<path d="M20 6 9 17l-5-5"/>',
        );
        
        if (!isset($icons[$name])) return '';
        
        return sprintf(
            '<svg width="%d" height="%d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">%s</svg>',
            $size, $size, $icons[$name]
        );
    }
    
    /**
     * Main settings page
     */
    public function render_settings_page() {
        // Checked values (colours, sizes, position); texts as saved, defaults shown in the admin's language.
        $ui = Frebix_Measurements::ui_settings();
        foreach (array('button_text', 'offcanvas_header', 'form_save_text') as $text_key) {
            $ui[$text_key] = Frebix_Measurements::translate_default($ui[$text_key]);
        }
        
        $unit = get_option('frebix_measurements_unit', 'cm');
        $display_mode = get_option('frebix_measurements_display_mode', 'global');
        $customer_unit_switch = get_option('frebix_measurements_unit_switch', 'yes');
        $profiles_enabled = get_option('frebix_measurements_profiles_on', 'yes');
        $max_profiles = Frebix_Measurements::max_profiles();
        $delete_data = get_option('frebix_measurements_delete_data', 'no');
        
        $selected_categories = get_option('frebix_measurements_categories', array());
        if (!is_array($selected_categories)) $selected_categories = array();
        
        $categories = get_terms(array('taxonomy' => 'product_cat', 'hide_empty' => false));
        if (is_wp_error($categories)) $categories = array();
        ?>
        <div class="fxui frebix-app">
            <?php $this->header(self::SLUG); ?>
            <div class="frebix-wrap">
            <h2 class="screen-reader-text"><?php esc_html_e('Settings', 'frebix-measurements'); ?></h2>
            <nav class="frebix-tabs" aria-label="<?php esc_attr_e('Settings sections', 'frebix-measurements'); ?>">
                <a href="#general" class="frebix-tab active" data-tab="general">
                    <?php echo wp_kses($this->icon('settings'), Frebix_Measurements::kses_svg()); ?> <?php esc_html_e('General', 'frebix-measurements'); ?>
                </a>
                <a href="#button" class="frebix-tab" data-tab="button">
                    <?php echo wp_kses($this->icon('button'), Frebix_Measurements::kses_svg()); ?> <?php esc_html_e('Button', 'frebix-measurements'); ?>
                </a>
                <a href="#panel" class="frebix-tab" data-tab="panel">
                    <?php echo wp_kses($this->icon('panel'), Frebix_Measurements::kses_svg()); ?> <?php esc_html_e('Panel', 'frebix-measurements'); ?>
                </a>
                <a href="#display" class="frebix-tab" data-tab="display">
                    <?php echo wp_kses($this->icon('list'), Frebix_Measurements::kses_svg()); ?> <?php esc_html_e('Display', 'frebix-measurements'); ?>
                </a>
                <a href="#advanced" class="frebix-tab" data-tab="advanced">
                    <?php echo wp_kses($this->icon('users'), Frebix_Measurements::kses_svg()); ?> <?php esc_html_e('Advanced', 'frebix-measurements'); ?>
                </a>
                <?php
                ?>
            </nav>
            
            <form id="frebix-settings-form" method="post" action="" onsubmit="event.preventDefault(); return false;" data-fxui-form>
                
                <!-- GENERAL -->
                <div class="frebix-tab-panel active" id="general">
                    <div class="frebix-card">
                        <h2><?php esc_html_e('Units', 'frebix-measurements'); ?></h2>
                        <p class="frebix-help"><?php esc_html_e('Choose the default unit used across the store. This affects how measurements are stored and displayed.', 'frebix-measurements'); ?></p>
                        
                        <div class="frebix-radio-group">
                            <label class="frebix-radio <?php echo $unit === 'inches' ? 'is-active' : ''; ?>">
                                <input type="radio" name="frebix_measurements_unit" value="inches" <?php checked($unit, 'inches'); ?>>
                                <span class="frebix-radio-title"><?php esc_html_e('Inches', 'frebix-measurements'); ?></span>
                                <span class="frebix-radio-desc"><?php esc_html_e('Values stored in inches (in)', 'frebix-measurements'); ?></span>
                            </label>
                            
                            <label class="frebix-radio <?php echo $unit === 'cm' ? 'is-active' : ''; ?>">
                                <input type="radio" name="frebix_measurements_unit" value="cm" <?php checked($unit, 'cm'); ?>>
                                <span class="frebix-radio-title"><?php esc_html_e('Centimeters', 'frebix-measurements'); ?></span>
                                <span class="frebix-radio-desc"><?php esc_html_e('Values stored in centimeters (cm)', 'frebix-measurements'); ?></span>
                            </label>
                        </div>
                        
                        <div class="frebix-form-row">
                            <label class="frebix-toggle">
                                <input type="checkbox" name="frebix_measurements_unit_switch" value="yes" <?php checked($customer_unit_switch, 'yes'); ?>>
                                <span class="frebix-toggle-label"><?php esc_html_e('Let customers switch units in the panel', 'frebix-measurements'); ?></span>
                            </label>
                            <p class="frebix-help"><?php esc_html_e('Customers see a cm / in switch in the panel. Their values are saved in the unit they chose and shown with that unit on the order.', 'frebix-measurements'); ?></p>
                        </div>
                    </div>
                </div>
                
                <!-- BUTTON -->
                <div class="frebix-tab-panel" id="button">
                    <div class="frebix-card">
                        <h2><?php esc_html_e('Button Appearance', 'frebix-measurements'); ?></h2>
                        
                        <div class="frebix-form-row">
                            <label for="frebix_button_text"><?php esc_html_e('Button Text', 'frebix-measurements'); ?></label>
                            <input type="text" id="frebix_button_text" name="frebix_measurements_ui[button_text]" value="<?php echo esc_attr($ui['button_text']); ?>" class="regular-text">
                        </div>
                        
                        <div class="frebix-form-row">
                            <label for="frebix_button_position"><?php esc_html_e('Position on Product Page', 'frebix-measurements'); ?></label>
                            <select id="frebix_button_position" name="frebix_measurements_ui[button_position]">
                                <option value="before_variations" <?php selected($ui['button_position'], 'before_variations'); ?>><?php esc_html_e('Before Variations', 'frebix-measurements'); ?></option>
                                <option value="after_variations" <?php selected($ui['button_position'], 'after_variations'); ?>><?php esc_html_e('After Variations', 'frebix-measurements'); ?></option>
                                <option value="before_add_to_cart" <?php selected($ui['button_position'], 'before_add_to_cart'); ?>><?php esc_html_e('Before Add to Cart', 'frebix-measurements'); ?></option>
                                <option value="after_add_to_cart" <?php selected($ui['button_position'], 'after_add_to_cart'); ?>><?php esc_html_e('After Add to Cart', 'frebix-measurements'); ?></option>
                                <option value="after_short_description" <?php selected($ui['button_position'], 'after_short_description'); ?>><?php esc_html_e('After Short Description', 'frebix-measurements'); ?></option>
                                <option value="after_product_summary" <?php selected($ui['button_position'], 'after_product_summary'); ?>><?php esc_html_e('After Product Summary', 'frebix-measurements'); ?></option>
                            </select>
                        </div>
                        
                        <div class="frebix-grid-2">
                            <div class="frebix-form-row">
                                <label for="frebix_button_bg"><?php esc_html_e('Background Color', 'frebix-measurements'); ?></label>
                                <input type="text" id="frebix_button_bg" name="frebix_measurements_ui[button_bg]" value="<?php echo esc_attr($ui['button_bg']); ?>" class="frebix-color-picker">
                            </div>
                            
                            <div class="frebix-form-row">
                                <label for="frebix_button_color"><?php esc_html_e('Text Color', 'frebix-measurements'); ?></label>
                                <input type="text" id="frebix_button_color" name="frebix_measurements_ui[button_color]" value="<?php echo esc_attr($ui['button_color']); ?>" class="frebix-color-picker">
                            </div>
                        </div>
                        
                        <div class="frebix-grid-2">
                            <div class="frebix-form-row">
                                <label for="frebix_button_radius"><?php esc_html_e('Border Radius (px)', 'frebix-measurements'); ?></label>
                                <input type="number" id="frebix_button_radius" name="frebix_measurements_ui[button_radius]" value="<?php echo esc_attr($ui['button_radius']); ?>" min="0" max="50">
                            </div>
                            
                            <div class="frebix-form-row">
                                <label for="frebix_button_width"><?php esc_html_e('Width (%)', 'frebix-measurements'); ?></label>
                                <input type="number" id="frebix_button_width" name="frebix_measurements_ui[button_width]" value="<?php echo esc_attr($ui['button_width']); ?>" min="10" max="100" step="5">
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- PANEL -->
                <div class="frebix-tab-panel" id="panel">
                    <?php Frebix_Measurements_Look::render_settings_card(); ?>
                    <div class="frebix-card">
                        <h2><?php esc_html_e('Offcanvas Panel', 'frebix-measurements'); ?></h2>
                        
                        <div class="frebix-form-row">
                            <label for="frebix_offcanvas_header"><?php esc_html_e('Panel Title', 'frebix-measurements'); ?></label>
                            <input type="text" id="frebix_offcanvas_header" name="frebix_measurements_ui[offcanvas_header]" value="<?php echo esc_attr($ui['offcanvas_header']); ?>" class="regular-text">
                        </div>
                        
                        <div class="frebix-form-row">
                            <label for="frebix_offcanvas_width"><?php esc_html_e('Panel Width (px)', 'frebix-measurements'); ?></label>
                            <input type="number" id="frebix_offcanvas_width" name="frebix_measurements_ui[offcanvas_width]" value="<?php echo esc_attr($ui['offcanvas_width']); ?>" min="300" max="700">
                        </div>
                        
                        <div class="frebix-form-row">
                            <label for="frebix_form_save_text"><?php esc_html_e('Save Button Text', 'frebix-measurements'); ?></label>
                            <input type="text" id="frebix_form_save_text" name="frebix_measurements_ui[form_save_text]" value="<?php echo esc_attr($ui['form_save_text']); ?>" class="regular-text">
                        </div>
                    </div>
                </div>
                
                <!-- DISPLAY -->
                <div class="frebix-tab-panel" id="display">
                    <div class="frebix-card">
                        <h2><?php esc_html_e('Where Measurements Appear', 'frebix-measurements'); ?></h2>
                        
                        <div class="frebix-radio-group">
                            <label class="frebix-radio <?php echo $display_mode === 'global' ? 'is-active' : ''; ?>">
                                <input type="radio" name="frebix_measurements_display_mode" value="global" <?php checked($display_mode, 'global'); ?>>
                                <span class="frebix-radio-title"><?php esc_html_e('All Products', 'frebix-measurements'); ?></span>
                                <span class="frebix-radio-desc"><?php esc_html_e('Show measurement button on every product', 'frebix-measurements'); ?></span>
                            </label>
                            
                            <label class="frebix-radio <?php echo $display_mode === 'category' ? 'is-active' : ''; ?>">
                                <input type="radio" name="frebix_measurements_display_mode" value="category" <?php checked($display_mode, 'category'); ?>>
                                <span class="frebix-radio-title"><?php esc_html_e('Selected Categories', 'frebix-measurements'); ?></span>
                                <span class="frebix-radio-desc"><?php esc_html_e('Only products in chosen categories', 'frebix-measurements'); ?></span>
                            </label>
                            
                            <label class="frebix-radio <?php echo $display_mode === 'product' ? 'is-active' : ''; ?>">
                                <input type="radio" name="frebix_measurements_display_mode" value="product" <?php checked($display_mode, 'product'); ?>>
                                <span class="frebix-radio-title"><?php esc_html_e('Per Product', 'frebix-measurements'); ?></span>
                                <span class="frebix-radio-desc"><?php esc_html_e('Enable individually on each product edit page', 'frebix-measurements'); ?></span>
                            </label>
                        </div>
                        
                        <div id="frebix-categories-panel" class="frebix-form-row" style="<?php echo $display_mode === 'category' ? '' : 'display:none;'; ?>">
                            <label><?php esc_html_e('Categories', 'frebix-measurements'); ?></label>
                            <div class="frebix-checkbox-grid">
                                <?php foreach ($categories as $cat) : ?>
                                    <label class="frebix-checkbox">
                                        <input type="checkbox" name="frebix_measurements_categories[]" value="<?php echo esc_attr($cat->term_id); ?>" <?php checked(in_array($cat->term_id, $selected_categories)); ?>>
                                        <?php echo esc_html($cat->name); ?>
                                        <span class="frebix-count">(<?php echo (int) $cat->count; ?>)</span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- ADVANCED -->
                <div class="frebix-tab-panel" id="advanced">
                    <div class="frebix-card">
                        <h2><?php esc_html_e('Customer Profiles', 'frebix-measurements'); ?></h2>
                        <p class="frebix-help"><?php esc_html_e('Signed-in customers can keep several named sets of measurements (for themselves, family members and so on), pick one in the panel, and see or delete them under My account > My measurements.', 'frebix-measurements'); ?></p>
                        
                        <div class="frebix-form-row">
                            <label class="frebix-toggle">
                                <input type="checkbox" name="frebix_measurements_profiles_on" value="yes" <?php checked($profiles_enabled, 'yes'); ?>>
                                <span class="frebix-toggle-label"><?php esc_html_e('Enable customer profiles', 'frebix-measurements'); ?></span>
                            </label>
                        </div>
                        
                        <?php  ?>
                        <?php
                        ?>
                    </div>
                    <?php if (defined('FREBIX_MEASUREMENTS_STANDALONE')) : ?>
                    <div class="frebix-card">
                        <h2><?php esc_html_e('Your data', 'frebix-measurements'); ?></h2>
                        <p class="frebix-help"><?php esc_html_e('Customers can ask for a copy of their measurements or have them erased with Tools > Export Personal Data and Erase Personal Data.', 'frebix-measurements'); ?></p>
                        <div class="frebix-form-row">
                            <label class="frebix-toggle">
                                <input type="checkbox" name="frebix_measurements_delete_data" value="yes" <?php checked($delete_data, 'yes'); ?>>
                                <span class="frebix-toggle-label"><?php esc_html_e('Delete settings and saved customer measurements when the plugin is deleted', 'frebix-measurements'); ?></span>
                            </label>
                            <p class="frebix-help"><?php esc_html_e('Off: everything is kept, so reinstalling picks up where you left off. Measurements on orders are always kept.', 'frebix-measurements'); ?></p>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                
                <?php Frebix_UI_V1::savebar(); ?>
            </form>
            <?php
            ?>
            </div>
        </div>
        <?php
    }
    
    /**
     * Fields page (unchanged functionality, cleaner UI)
     */
    public function render_fields_page() {
        $fields = get_option('frebix_measurements_fields', array());
        $fields = is_array($fields) ? Frebix_Measurements::normalise_fields($fields) : array();
        ?>
        <div class="fxui frebix-app">
            <?php $this->header('frebix-fields'); ?>
            <div class="frebix-wrap">
            <h2 class="frebix-section-title"><?php esc_html_e('Measurement fields', 'frebix-measurements'); ?></h2>
            
            <div class="frebix-card">
                <div class="frebix-card-header">
                    <p class="frebix-help" style="margin:0;"><?php esc_html_e('Drag to reorder. These fields appear in the panel on every product where measurements are enabled. Renaming a field keeps the values customers already saved for it. Min and max are in the store unit.', 'frebix-measurements'); ?></p>
                    <?php  ?>
                    <button type="button" class="button button-primary" id="frebix-add-field">
                        <?php echo wp_kses($this->icon('plus'), Frebix_Measurements::kses_svg()); ?> <?php esc_html_e('Add field', 'frebix-measurements'); ?>
                    </button>
                </div>
                
                <div id="frebix-fields-list" class="frebix-fields-list">
                    <?php if (empty($fields)) : ?>
                        <p class="frebix-empty"><?php esc_html_e('No fields yet. Add your first measurement field.', 'frebix-measurements'); ?></p>
                    <?php else : ?>
                        <?php foreach ($fields as $i => $field) : 
                            if (!is_array($field)) continue;
                            $field = wp_parse_args($field, array(
                                'id' => '', 'name' => '', 'group' => '', 'min' => '', 'max' => '',
                                'help_text' => '', 'required' => 0, 'placeholder' => '',
                            ));
                        ?>
                        <div class="frebix-field-row" data-index="<?php echo (int) $i; ?>">
                            <span class="frebix-drag-handle"><?php echo wp_kses($this->icon('grip', 18), Frebix_Measurements::kses_svg()); ?></span>
                            
                            <div class="frebix-field-inputs">
                                <div class="frebix-grid-3">
                                    <label>
                                        <span><?php esc_html_e('Field name', 'frebix-measurements'); ?></span>
                                        <input type="text" name="fields[<?php echo (int) $i; ?>][name]" value="<?php echo esc_attr($field['name']); ?>" placeholder="<?php esc_attr_e('e.g. Bust', 'frebix-measurements'); ?>">
                                        <input type="hidden" name="fields[<?php echo (int) $i; ?>][id]" value="<?php echo esc_attr($field['id']); ?>">
                                    </label>
                                    <label>
                                        <span><?php esc_html_e('Group', 'frebix-measurements'); ?></span>
                                        <input type="text" name="fields[<?php echo (int) $i; ?>][group]" value="<?php echo esc_attr($field['group']); ?>" placeholder="<?php esc_attr_e('e.g. Upper body', 'frebix-measurements'); ?>">
                                    </label>
                                    <label>
                                        <span><?php esc_html_e('Placeholder', 'frebix-measurements'); ?></span>
                                        <input type="text" name="fields[<?php echo (int) $i; ?>][placeholder]" value="<?php echo esc_attr($field['placeholder']); ?>">
                                    </label>
                                </div>
                                
                                <div class="frebix-grid-3">
                                    <label>
                                        <span><?php esc_html_e('Min', 'frebix-measurements'); ?></span>
                                        <input type="number" name="fields[<?php echo (int) $i; ?>][min]" value="<?php echo esc_attr($field['min']); ?>">
                                    </label>
                                    <label>
                                        <span><?php esc_html_e('Max', 'frebix-measurements'); ?></span>
                                        <input type="number" name="fields[<?php echo (int) $i; ?>][max]" value="<?php echo esc_attr($field['max']); ?>">
                                    </label>
                                    <label>
                                        <span><?php esc_html_e('Picture', 'frebix-measurements'); ?></span>
                                        <select name="fields[<?php echo (int) $i; ?>][figure]">
                                            <?php $fig = Frebix_Measurements_Look::figure_for($field); foreach (Frebix_Measurements_Look::figure_labels() as $fk => $fl) : ?>
                                                <option value="<?php echo esc_attr('' === $fk ? 'none' : $fk); ?>" <?php selected($fig, $fk); ?>><?php echo esc_html($fl); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                    <label class="frebix-checkbox-inline">
                                        <input type="checkbox" name="fields[<?php echo (int) $i; ?>][required]" value="1" <?php checked($field['required'], 1); ?>>
                                        <span><?php esc_html_e('Required', 'frebix-measurements'); ?></span>
                                    </label>
                                </div>
                                
                                <label class="frebix-full">
                                    <span><?php esc_html_e('Help text', 'frebix-measurements'); ?></span>
                                    <input type="text" name="fields[<?php echo (int) $i; ?>][help_text]" value="<?php echo esc_attr($field['help_text']); ?>">
                                </label>
                            </div>
                            
                            <button type="button" class="frebix-remove-field" title="<?php esc_attr_e('Remove', 'frebix-measurements'); ?>" aria-label="<?php esc_attr_e('Remove', 'frebix-measurements'); ?>" data-fxui-confirm="<?php esc_attr_e('Click again to remove', 'frebix-measurements'); ?>">
                                <?php echo wp_kses($this->icon('trash', 16), Frebix_Measurements::kses_svg()); ?>
                            </button>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                
                <div class="frebix-actions">
                    <button type="button" class="button button-primary button-hero" id="frebix-save-fields">
                        <?php echo wp_kses($this->icon('save'), Frebix_Measurements::kses_svg()); ?> <?php esc_html_e('Save fields', 'frebix-measurements'); ?>
                    </button>
                    <span class="frebix-save-status"></span>
                </div>
            </div>
            </div>
        </div>
        <?php
    }
    
    /** The Customers screen's search and page number, and that page of results. */
    private function customers_view() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        $paged = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
        // phpcs:enable
        $result = Frebix_Measurements_Customers::instance()->query(array('search' => $search, 'paged' => $paged));
        return array($search, $paged, $result);
    }

    /** Page links for the Customers screen. */
    private function customers_pagination($paged, $pages) {
        if ($pages < 2) {
            return '';
        }
        return paginate_links(array(
            'base'      => add_query_arg('paged', '%#%'),
            'format'    => '',
            'current'   => $paged,
            'total'     => $pages,
            'prev_text' => __('Previous', 'frebix-measurements'),
            'next_text' => __('Next', 'frebix-measurements'),
        ));
    }

    /**
     * Customers page: saved measurements, 20 a page, searchable by name or email, with a CSV export.
     */
    public function render_customers_page() {
        list($search, $paged, $result) = $this->customers_view();
        $pagination = $this->customers_pagination($paged, $result['pages']);
        ?>
        <div class="fxui frebix-app">
            <?php $this->header('frebix-customers'); ?>
            <div class="frebix-wrap">
            <h2 class="frebix-section-title"><?php esc_html_e('Customer measurements', 'frebix-measurements'); ?></h2>
            
            <div class="fxui-card frebix-customers">
                <div class="fxui-card__head frebix-customers__head">
                    <form method="get" class="frebix-customers__search" role="search">
                        <input type="hidden" name="page" value="frebix-customers">
                        <label class="screen-reader-text" for="frebix-customer-search"><?php esc_html_e('Search customers', 'frebix-measurements'); ?></label>
                        <input type="search" id="frebix-customer-search" class="fxui-input" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Name or email', 'frebix-measurements'); ?>">
                        <button type="submit" class="button"><?php esc_html_e('Search', 'frebix-measurements'); ?></button>
                    </form>
                    <span><?php
                        /* translators: %s: number of customers. */
                        echo esc_html(sprintf(_n('%s customer', '%s customers', $result['total'], 'frebix-measurements'), number_format_i18n($result['total'])));
                    ?></span>
                    <a class="button frebix-customers__export" href="<?php echo esc_url(Frebix_Measurements_Customers::export_url()); ?>"><?php esc_html_e('Export CSV', 'frebix-measurements'); ?></a>
                </div>
                <?php if (empty($result['rows'])) : ?>
                    <p class="frebix-empty"><?php echo '' !== $search ? esc_html__('No customers match that search.', 'frebix-measurements') : esc_html__('No customer measurements saved yet.', 'frebix-measurements'); ?></p>
                <?php else : ?>
                    <div class="fxui-tablewrap">
                    <table class="fxui-table">
                        <thead>
                            <tr>
                                <th scope="col"><?php esc_html_e('Customer', 'frebix-measurements'); ?></th>
                                <th scope="col"><?php esc_html_e('Measurements', 'frebix-measurements'); ?></th>
                                <th scope="col"><?php esc_html_e('Updated', 'frebix-measurements'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($result['rows'] as $m) : ?>
                                <tr>
                                    <td>
                                        <b><a href="<?php echo esc_url(get_edit_user_link($m['customer_id'])); ?>"><?php echo esc_html($m['customer_name']); ?></a></b>
                                        <small><?php echo esc_html($m['customer_email']); ?></small>
                                    </td>
                                    <td>
                                        <?php foreach ($m['sets'] as $set) : ?>
                                            <div class="frebix-customers__set">
                                                <?php if ('' !== $set['name']) : ?><b><?php echo esc_html($set['name']); ?>:</b> <?php endif; ?>
                                                <?php echo esc_html(Frebix_Measurements_Customers::summary($set)); ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </td>
                                    <td class="fxui-muted"><?php echo esc_html($m['updated_at'] ? mysql2date(get_option('date_format'), $m['updated_at']) : '–'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                <?php endif; ?>
            </div>
            <?php if ($pagination) : ?>
                <nav class="frebix-customers__pages" aria-label="<?php esc_attr_e('Customer pages', 'frebix-measurements'); ?>"><?php echo wp_kses_post($pagination); ?></nav>
            <?php endif; ?>
            </div>
        </div>
        <?php
    }
    
    /** Permission and nonce check for the admin AJAX saves. */
    private function check_admin_request() {
        if (!check_ajax_referer('frebix_measurements_admin_nonce', 'nonce', false)) {
            wp_send_json_error(array('message' => __('This page has expired. Reload it and try again.', 'frebix-measurements')));
        }
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => __('You do not have permission to change these settings.', 'frebix-measurements')));
        }
    }

    /**
     * The look settings from the form, each one checked (L1): texts are plain text (empty = default),
     * colours are hex colours, sizes whole numbers in range, the position a known one.
     */
    public static function clean_ui_settings($posted, $existing = array()) {
        $d = Frebix_Measurements::ui_defaults();
        $ui = is_array($existing) ? $existing : array();
        $posted = is_array($posted) ? $posted : array();
        foreach (array('button_text', 'offcanvas_header', 'form_save_text') as $key) {
            if (isset($posted[$key]) && !is_array($posted[$key])) {
                $text = sanitize_text_field((string) $posted[$key]);
                // Empty, or the default as shown in the admin's language: store the default, so it stays translatable.
                $ui[$key] = ('' === $text || Frebix_Measurements::translate_default($d[$key]) === $text) ? $d[$key] : $text;
            }
        }
        foreach (array('button_bg', 'button_color') as $key) {
            if (isset($posted[$key]) && !is_array($posted[$key])) {
                $ui[$key] = Frebix_Measurements::hex_or_default((string) $posted[$key], $d[$key]);
            }
        }
        $ranges = array('button_radius' => array(0, 50), 'button_width' => array(10, 100), 'offcanvas_width' => array(300, 700));
        foreach ($ranges as $key => $range) {
            if (isset($posted[$key]) && !is_array($posted[$key])) {
                $ui[$key] = (string) Frebix_Measurements::clamp($posted[$key], $range[0], $range[1], (int) $d[$key]);
            }
        }
        if (isset($posted['button_position']) && !is_array($posted['button_position'])) {
            $position = sanitize_key((string) $posted['button_position']);
            $ui['button_position'] = in_array($position, Frebix_Measurements::POSITIONS, true) ? $position : $d['button_position'];
        }
        // Only known keys are kept.
        return array_intersect_key($ui, $d);
    }

    /**
     * AJAX: Save all settings
     */
    public function ajax_save_settings() {
        $this->check_admin_request();
        // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- check_admin_request() checked the nonce and capability; every value below is whitelisted, cast or cleaned.

        $posted_ui = isset($_POST['frebix_measurements_ui']) ? map_deep(wp_unslash($_POST['frebix_measurements_ui']), 'sanitize_text_field') : array();
        update_option('frebix_measurements_ui', self::clean_ui_settings($posted_ui, get_option('frebix_measurements_ui', array())));
        Frebix_Measurements_Look::save_posted();

        if (isset($_POST['frebix_measurements_unit'])) {
            $unit = sanitize_key(wp_unslash($_POST['frebix_measurements_unit']));
            if (in_array($unit, array('inches', 'cm'), true)) {
                update_option('frebix_measurements_unit', $unit);
            }
        }

        if (isset($_POST['frebix_measurements_display_mode'])) {
            $mode = sanitize_key(wp_unslash($_POST['frebix_measurements_display_mode']));
            if (in_array($mode, array('global', 'category', 'product'), true)) {
                update_option('frebix_measurements_display_mode', $mode);
            }
        }

        $cats = array();
        if (isset($_POST['frebix_measurements_categories']) && is_array($_POST['frebix_measurements_categories'])) {
            $cats = array_values(array_filter(array_map('absint', wp_unslash($_POST['frebix_measurements_categories']))));
        }
        update_option('frebix_measurements_categories', $cats);

        update_option('frebix_measurements_unit_switch', (isset($_POST['frebix_measurements_unit_switch']) && 'yes' === $_POST['frebix_measurements_unit_switch']) ? 'yes' : 'no');
        update_option('frebix_measurements_profiles_on', (isset($_POST['frebix_measurements_profiles_on']) && 'yes' === $_POST['frebix_measurements_profiles_on']) ? 'yes' : 'no');

        if (isset($_POST['frebix_measurements_max_profiles'])) {
            update_option('frebix_measurements_max_profiles', Frebix_Measurements::clamp(absint(wp_unslash($_POST['frebix_measurements_max_profiles'])), 1, 20, 5));
        }

        if (defined('FREBIX_MEASUREMENTS_STANDALONE')) {
            update_option('frebix_measurements_delete_data', (isset($_POST['frebix_measurements_delete_data']) && 'yes' === $_POST['frebix_measurements_delete_data']) ? 'yes' : 'no', false);
        }

        // phpcs:enable
        wp_send_json_success(array('message' => __('Settings saved', 'frebix-measurements')));
    }

    /**
     * The fields from the Fields page. A field keeps the id it came with (so renaming keeps its saved
     * values); a new field gets one from its name.
     */
    public static function clean_fields($posted) {
        $fields = array();
        $posted = is_array($posted) ? array_values(array_filter($posted, function ($field) {
            return is_array($field) && !empty($field['name']) && !is_array($field['name']) && '' !== sanitize_text_field((string) $field['name']);
        })) : array();
        // Existing fields first claim their ids, so a new field can never take one.
        $used = array();
        $keep = array();
        foreach ($posted as $i => $field) {
            $id = isset($field['id']) && !is_array($field['id']) ? (string) $field['id'] : '';
            if (Frebix_Measurements::is_safe_id($id) && !isset($used[strtolower($id)])) {
                $used[strtolower($id)] = true;
                $keep[$i] = $id;
            }
        }
        foreach ($posted as $i => $field) {
            $name = sanitize_text_field((string) $field['name']);
            if (isset($keep[$i])) {
                $id = $keep[$i];
            } else {
                $id = Frebix_Measurements::new_field_id($name, $used);
                $used[strtolower($id)] = true;
            }
            $num = function ($key) use ($field) {
                $v = isset($field[$key]) && !is_array($field[$key]) ? str_replace(',', '.', trim((string) $field[$key])) : '';
                return is_numeric($v) && (float) $v >= 0 ? (string) (0 + $v) : '';
            };
            $fields[] = array(
                'id'          => $id,
                'name'        => $name,
                'type'        => 'number',
                'required'    => !empty($field['required']) ? 1 : 0,
                'placeholder' => sanitize_text_field((string) ($field['placeholder'] ?? '')),
                'min'         => $num('min'),
                'max'         => $num('max'),
                'help_text'   => sanitize_text_field((string) ($field['help_text'] ?? '')),
                'group'       => sanitize_text_field((string) ($field['group'] ?? '')),
                'figure'      => self::clean_figure($field['figure'] ?? ''),
            );
        }
        return $fields;
    }

    /** A field's picture: a known figure, or 'none' (no line, no guessing from the name). */
    public static function clean_figure($value) {
        $value = is_string($value) ? sanitize_key($value) : '';
        if ('none' === $value) {
            return 'none';
        }
        return in_array($value, Frebix_Measurements_Look::FIGURES, true) ? $value : '';
    }

    /**
     * AJAX: Save fields
     */
    public function ajax_save_fields() {
        $this->check_admin_request();

        $fields = self::clean_fields(isset($_POST['fields']) ? map_deep(wp_unslash($_POST['fields']), 'sanitize_text_field') : array()); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce and capability checked in check_admin_request().

        if (empty($fields)) {
            wp_send_json_error(array('message' => __('Add at least one field.', 'frebix-measurements')));
        }

        update_option('frebix_measurements_fields', $fields);
        Frebix_Measurements::instance()->reset_fields();
        wp_send_json_success(array('message' => __('Fields saved', 'frebix-measurements')));
    }
}

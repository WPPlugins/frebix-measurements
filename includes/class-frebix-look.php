<?php
/**
 * How the measuring drawer looks and behaves on the product page: the drawer style (Dress form,
 * One at a time, Tape), the "Standard size / Made to measure" choice, the extra questions (fit,
 * note for the tailor), the reassurance line, and the dress-form drawing with its tape lines.
 */
if (!defined('ABSPATH')) {
    exit;
}

class Frebix_Measurements_Look {

    const OPTION = 'frebix_measurements_look';

    const STYLES = array('dressform', 'steps', 'tape');

    /** Where a field's tape goes on the dress form ('' = no line). */
    const FIGURES = array('', 'neck', 'shoulder', 'bust', 'underbust', 'waist', 'hips', 'arm', 'length', 'height');

    /**
     * Ordinary adult ranges in cm, per figure. Used only for the gentle "did you mean…?" question in
     * the drawer (a value that fits the other unit's range); never to refuse a value.
     */
    const HUMAN_CM = array(
        'neck'      => array(25, 60),
        'shoulder'  => array(28, 60),
        'bust'      => array(60, 170),
        'underbust' => array(55, 150),
        'waist'     => array(45, 160),
        'hips'      => array(65, 180),
        'arm'       => array(35, 85),
        'length'    => array(35, 180),
        'height'    => array(120, 215),
    );

    public static function defaults() {
        return array(
            'style'        => 'dressform',
            'fit_choice'   => 'yes',
            'size_mode'    => 'closest', // closest | skip
            'fit_pref'     => 'yes',
            'tailor_note'  => 'yes',
            'reassure'     => 'We check every set before cutting. If a number looks unusual, we message you first.',
            'tape_color'   => '#fcc419',
        );
    }

    /** The saved look, every value checked. */
    public static function get() {
        $saved = get_option(self::OPTION, array());
        $saved = is_array($saved) ? $saved : array();
        $d = self::defaults();
        $l = wp_parse_args($saved, $d);
        $out = array(
            'style'       => 'dressform',
            'fit_choice'  => 'no' === $l['fit_choice'] ? 'no' : 'yes',
            'size_mode'   => 'skip' === $l['size_mode'] ? 'skip' : 'closest',
            'fit_pref'    => 'no',
            'tailor_note' => 'no',
            'reassure'    => is_string($l['reassure']) ? $l['reassure'] : $d['reassure'],
            'tape_color'  => Frebix_Measurements::hex_or_default($l['tape_color'], $d['tape_color']),
        );
        
        return $out;
    }


    public static function on($key) {
        $l = self::get();
        return isset($l[$key]) && 'yes' === $l[$key];
    }

    /** The reassurance line in the visitor's language when it is still the default. */
    public static function reassure_text() {
        $text = trim(self::get()['reassure']);
        // The first default named a tailor; shops that never changed it get the plainer one.
        if ($text === self::defaults()['reassure'] || $text === 'Our tailor checks every set before cutting. If a number looks unusual, we message you first.') {
            return __('We check every set before cutting. If a number looks unusual, we message you first.', 'frebix-measurements');
        }
        return $text;
    }

    /** Clean the posted look (from the Settings screen). */
    public static function clean($posted) {
        $posted = is_array($posted) ? $posted : array();
        $d = self::defaults();
        $style = isset($posted['style']) && !is_array($posted['style']) ? sanitize_key($posted['style']) : $d['style'];
        $reassure = isset($posted['reassure']) && !is_array($posted['reassure']) ? sanitize_text_field((string) $posted['reassure']) : '';
        if (__('We check every set before cutting. If a number looks unusual, we message you first.', 'frebix-measurements') === $reassure) {
            $reassure = $d['reassure'];
        }
        $saved = get_option(self::OPTION, array());
        $saved = is_array($saved) ? $saved : array();
        foreach (array('fit_pref', 'tailor_note') as $k) {
            // Switches that are not on the screen keep what was saved.
            if (!array_key_exists($k, $posted) && empty($posted['_pro_shown']) && isset($saved[$k])) {
                $posted[$k] = $saved[$k];
            }
        }
        if (!isset($posted['style']) && isset($saved['style'])) {
            $style = sanitize_key((string) $saved['style']);
        }
        return array(
            'style'       => in_array($style, self::STYLES, true) ? $style : $d['style'],
            'fit_choice'  => !empty($posted['fit_choice']) && 'yes' === $posted['fit_choice'] ? 'yes' : 'no',
            'size_mode'   => isset($posted['size_mode']) && 'skip' === $posted['size_mode'] ? 'skip' : 'closest',
            'fit_pref'    => !empty($posted['fit_pref']) && 'yes' === $posted['fit_pref'] ? 'yes' : 'no',
            'tailor_note' => !empty($posted['tailor_note']) && 'yes' === $posted['tailor_note'] ? 'yes' : 'no',
            'reassure'    => mb_substr($reassure, 0, 240),
            'tape_color'  => Frebix_Measurements::hex_or_default(isset($posted['tape_color']) && !is_array($posted['tape_color']) ? (string) $posted['tape_color'] : '', $d['tape_color']),
        );
    }

    public static function save_posted() {
        // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the caller checked the nonce and capability; cleaned in clean().
        $posted = isset($_POST['frebix_look']) ? map_deep(wp_unslash($_POST['frebix_look']), 'sanitize_text_field') : null;
        if (null !== $posted) {
            update_option(self::OPTION, self::clean($posted));
        }
    }


    /** Figure choices for the Fields screen. */
    public static function figure_labels() {
        return array(
            ''          => __('No picture', 'frebix-measurements'),
            'neck'      => __('Neck', 'frebix-measurements'),
            'shoulder'  => __('Shoulder width', 'frebix-measurements'),
            'bust'      => __('Bust / chest', 'frebix-measurements'),
            'underbust' => __('Under-bust', 'frebix-measurements'),
            'waist'     => __('Waist', 'frebix-measurements'),
            'hips'      => __('Hips', 'frebix-measurements'),
            'arm'       => __('Arm length', 'frebix-measurements'),
            'length'    => __('Length (shoulder to hem)', 'frebix-measurements'),
            'height'    => __('Height', 'frebix-measurements'),
        );
    }

    /** A field's figure: its own setting, else guessed from its name (so existing fields get a line). */
    public static function figure_for($field) {
        if (isset($field['figure']) && in_array($field['figure'], self::FIGURES, true) && '' !== $field['figure']) {
            return $field['figure'];
        }
        if (isset($field['figure']) && 'none' === $field['figure']) {
            return '';
        }
        $name = strtolower(isset($field['name']) ? (string) $field['name'] : '');
        $guess = array(
            'under' => 'underbust', 'bust' => 'bust', 'chest' => 'bust', 'waist' => 'waist', 'hip' => 'hips',
            'shoulder' => 'shoulder', 'neck' => 'neck', 'height' => 'height', 'arm' => 'arm', 'sleeve' => 'arm', 'length' => 'length',
        );
        foreach ($guess as $needle => $figure) {
            if (false !== strpos($name, $needle)) {
                return $figure;
            }
        }
        return '';
    }

    /**
     * The dress form with a tape line for each figure in $figures (data-line="<figure>").
     * Colours come from CSS (.fxm-form, .fxm-line), so the drawer style decides them.
     */
    public static function dress_form($figures) {
        $lines = array(
            'neck'      => '<path d="M86 30 A14 4 0 0 0 114 30"/>',
            'shoulder'  => '<path d="M54 50 L146 50"/>',
            'bust'      => '<path d="M42 122 A58 9 0 0 0 158 122"/>',
            'underbust' => '<path d="M50 146 A50 7 0 0 0 150 146"/>',
            'waist'     => '<path d="M62 172 A38 6 0 0 0 138 172"/>',
            'hips'      => '<path d="M48 222 A52 8 0 0 0 152 222"/>',
            'arm'       => '<path d="M150 54 L170 190 M164 190 L176 190"/>',
            'length'    => '<path d="M100 40 L100 246"/>',
            'height'    => '<path d="M184 10 L184 304 M178 10 L190 10 M178 304 L190 304"/>',
        );
        $out = '';
        foreach (array_unique((array) $figures) as $figure) {
            if (isset($lines[$figure])) {
                $out .= '<g class="fxm-line" data-line="' . esc_attr($figure) . '">' . $lines[$figure] . '</g>';
            }
        }
        return '<svg class="fxm-figure" viewBox="0 0 200 322" aria-hidden="true" focusable="false">'
            . '<rect class="fxm-stand" x="89" y="8" width="22" height="26" rx="5"/>'
            . '<path class="fxm-form" d="M70 40 C80 32 120 32 130 40 L150 52 C158 56 160 70 156 84 C150 100 152 112 156 124 C160 140 150 156 138 168 C132 176 132 186 140 198 C152 214 156 232 148 248 L52 248 C44 232 48 214 60 198 C68 186 68 176 62 168 C50 156 40 140 44 124 C48 112 50 100 44 84 C40 70 42 56 50 52 Z"/>'
            . '<rect class="fxm-stand" x="97" y="248" width="6" height="52"/><ellipse class="fxm-stand" cx="100" cy="304" rx="34" ry="6"/>'
            . $out . '</svg>';
    }


    /** The Look card on the Settings screen (inside the settings form). */
    public static function render_settings_card() {
        $l = self::get();
        $styles = array(
            'dressform' => array(__('Dress form', 'frebix-measurements'), __('A dress form with the tape drawn where each measurement goes. All fields on one screen.', 'frebix-measurements')),
        );
        
        ?>
        <div class="frebix-card">
            <h2><?php esc_html_e('Drawer style', 'frebix-measurements'); ?></h2>
            <p class="frebix-help"><?php esc_html_e('How the measuring drawer looks on the product page.', 'frebix-measurements'); ?></p>
            <div class="frebix-radio-group">
                <?php foreach ($styles as $key => $s) : ?>
                    <label class="frebix-radio <?php echo $l['style'] === $key ? 'is-active' : ''; ?>">
                        <input type="radio" name="frebix_look[style]" value="<?php echo esc_attr($key); ?>" <?php checked($l['style'], $key); ?>>
                        <span class="frebix-radio-title"><?php echo esc_html($s[0]); ?></span>
                        <span class="frebix-radio-desc"><?php echo esc_html($s[1]); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <?php
            ?>
            <div class="frebix-form-row">
                <label for="frebix_look_tape"><?php esc_html_e('Tape colour', 'frebix-measurements'); ?></label>
                <input type="text" id="frebix_look_tape" name="frebix_look[tape_color]" value="<?php echo esc_attr($l['tape_color']); ?>" class="frebix-color-picker">
                <p class="frebix-help"><?php esc_html_e('The tape lines on the dress form and the tape strips.', 'frebix-measurements'); ?></p>
            </div>
        </div>

        <div class="frebix-card">
            <h2><?php esc_html_e('On the product page', 'frebix-measurements'); ?></h2>
            <div class="frebix-form-row">
                <label class="frebix-toggle">
                    <input type="checkbox" name="frebix_look[fit_choice]" value="yes" <?php checked($l['fit_choice'], 'yes'); ?>>
                    <span class="frebix-toggle-label"><?php esc_html_e('Offer "Standard size" or "Made to measure"', 'frebix-measurements'); ?></span>
                </label>
                <p class="frebix-help"><?php esc_html_e('A choice next to the sizes instead of a separate button. After saving, the customer sees their measurements under it with an Edit link. Off: the button above is shown.', 'frebix-measurements'); ?></p>
            </div>
            <div class="frebix-form-row">
                <label for="frebix_look_size"><?php esc_html_e('When made to measure, the size is', 'frebix-measurements'); ?></label>
                <select id="frebix_look_size" name="frebix_look[size_mode]">
                    <option value="closest" <?php selected($l['size_mode'], 'closest'); ?>><?php esc_html_e('Still asked, as the closest standard size', 'frebix-measurements'); ?></option>
                    <option value="skip" <?php selected($l['size_mode'], 'skip'); ?>><?php esc_html_e('Not asked (the first size is picked behind the scenes)', 'frebix-measurements'); ?></option>
                </select>
                <p class="frebix-help"><?php esc_html_e('"Not asked" only hides a size option (one whose name contains "size"); other options such as colour are still asked. Orders show "Made to measure" so the size picked behind the scenes is not mistaken for the customer\'s.', 'frebix-measurements'); ?></p>
            </div>
            <?php  ?>
            <?php
            ?>
            <div class="frebix-form-row">
                <label for="frebix_look_reassure"><?php esc_html_e('Reassurance line in the drawer', 'frebix-measurements'); ?></label>
                <input type="text" id="frebix_look_reassure" name="frebix_look[reassure]" value="<?php echo esc_attr(self::reassure_text()); ?>" class="large-text">
                <p class="frebix-help"><?php esc_html_e('Leave empty to hide it.', 'frebix-measurements'); ?></p>
            </div>
        </div>
        <?php
    }
}

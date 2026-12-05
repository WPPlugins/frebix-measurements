<?php
/**
 * The measuring drawer (printed in the footer of product pages). One form for all three styles
 * (Dress form, One at a time, Tape): the style is a class, and frontend.css / frontend.js shape it.
 *
 * @var array  $fields Configured fields (each with a stable 'id').
 * @var string $unit   Store unit ('cm' or 'inches').
 */
if (!defined('ABSPATH')) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from Frebix_Measurements::display_measurement_offcanvas(), so these are local to that method.

if (!is_array($fields)) {
    $fields = json_decode($fields, true);
}

if (!is_array($fields) || empty($fields)) {
    return;
}

$fields = array_values(array_filter($fields, function ($field) {
    return is_array($field) && !empty($field['id']);
}));

$ui = Frebix_Measurements::ui_settings();
$look = Frebix_Measurements_Look::get();
$offcanvas_header = Frebix_Measurements::translate_default($ui['offcanvas_header']);
$form_save_text = Frebix_Measurements::translate_default($ui['form_save_text']);
$panel_width = (int) $ui['offcanvas_width'];
$unit_label = Frebix_Measurements::unit_label($unit);
$show_unit_switch = Frebix_Measurements::unit_switch_on();
$profiles = Frebix_Measurements::instance()->profiles_for_panel();
$show_profiles = is_user_logged_in() && Frebix_Measurements::profiles_on();
$reassure = Frebix_Measurements_Look::reassure_text();
$product_name = get_the_title();
$figures = array();
foreach ($fields as $field) {
    $figures[] = Frebix_Measurements_Look::figure_for($field);
}
$has_figure = (bool) array_filter($figures);
$index = 0;
$style_vars = sprintf(
    '--fxm-w:%dpx;--fxm-tape:%s;--fxm-btn:%s;--fxm-btn-ink:%s;',
    $panel_width,
    $look['tape_color'],
    $ui['button_bg'],
    $ui['button_color']
);
?>
<div class="frebix-offcanvas-overlay" aria-hidden="true"></div>
<div class="frebix-offcanvas fxm fxm--<?php echo esc_attr($look['style']); ?>" id="frebix-measurements-offcanvas" role="dialog" aria-modal="true" aria-labelledby="frebix-offcanvas-title" aria-hidden="true" tabindex="-1" data-style="<?php echo esc_attr($look['style']); ?>" style="<?php echo esc_attr($style_vars); ?>">
    <div class="fxm-head">
        <div class="fxm-head-text">
            <h2 id="frebix-offcanvas-title"><?php echo esc_html($offcanvas_header); ?></h2>
            <?php if ($product_name) : ?>
                <p class="fxm-sub">
                    <?php
                    /* translators: %s: product name. */
                    printf(esc_html__('For %s', 'frebix-measurements'), esc_html($product_name));
                    ?>
                </p>
            <?php endif; ?>
        </div>
        <button type="button" class="frebix-close" aria-label="<?php esc_attr_e('Close', 'frebix-measurements'); ?>">
            <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/></svg>
        </button>
    </div>

    <?php if ($show_unit_switch) : ?>
        <div class="frebix-unit-toggle fxm-bar" role="group" aria-labelledby="frebix-unit-label">
            <span class="frebix-unit-label-text" id="frebix-unit-label"><?php esc_html_e('Units', 'frebix-measurements'); ?></span>
            <span class="frebix-unit-buttons">
                <button type="button" class="frebix-unit-btn<?php echo 'inches' === $unit ? ' active' : ''; ?>" data-unit="inches" aria-pressed="<?php echo 'inches' === $unit ? 'true' : 'false'; ?>"><?php esc_html_e('in', 'frebix-measurements'); ?></button>
                <button type="button" class="frebix-unit-btn<?php echo 'cm' === $unit ? ' active' : ''; ?>" data-unit="cm" aria-pressed="<?php echo 'cm' === $unit ? 'true' : 'false'; ?>"><?php esc_html_e('cm', 'frebix-measurements'); ?></button>
            </span>
        </div>
    <?php endif; ?>

    <form id="frebix-measurements-form" class="fxm-form-wrap" method="post" novalidate>
        <div class="frebix-offcanvas-body fxm-body">
            <input type="hidden" name="unit" value="<?php echo esc_attr($unit); ?>">

            <?php if ($show_profiles) : ?>
                <div class="fxm-section frebix-profile-picker">
                    <?php if (!empty($profiles)) : ?>
                        <div class="fxm-row">
                            <label class="fxm-label" for="frebix-profile-select"><?php esc_html_e('Measurements for', 'frebix-measurements'); ?></label>
                            <select id="frebix-profile-select" name="profile_id" class="fxm-select frebix-profile-select">
                                <?php foreach ($profiles as $profile) : ?>
                                    <option value="<?php echo esc_attr($profile['id']); ?>"><?php echo esc_html($profile['name']); ?></option>
                                <?php endforeach; ?>
                                <option value=""><?php esc_html_e('Someone new', 'frebix-measurements'); ?></option>
                            </select>
                        </div>
                    <?php else : ?>
                        <input type="hidden" name="profile_id" value="">
                    <?php endif; ?>
                    <div class="fxm-row">
                        <label class="fxm-label" for="frebix-profile-name"><?php esc_html_e('Name for these measurements', 'frebix-measurements'); ?></label>
                        <input type="text" id="frebix-profile-name" name="profile_name" class="fxm-text frebix-profile-name" maxlength="60" autocomplete="off" placeholder="<?php esc_attr_e('For example: Me, My son', 'frebix-measurements'); ?>" aria-describedby="frebix-profile-help">
                        <p class="fxm-help" id="frebix-profile-help">
                            <?php
                            $frebix_max = (int) Frebix_Measurements::max_profiles();
                            printf(
                                /* translators: %d: how many sets of measurements a customer can keep. */
                                esc_html(_n('Keep %d set of measurements in your account.', 'Keep up to %d sets of measurements in your account.', $frebix_max, 'frebix-measurements')),
                                (int) $frebix_max
                            );
                            ?>
                        </p>
                    </div>
                    <label class="fxm-check frebix-save-to-account">
                        <input type="checkbox" name="save_to_account" value="yes" checked>
                        <span><?php esc_html_e('Save to my account', 'frebix-measurements'); ?></span>
                    </label>
                </div>
            <?php endif; ?>

            <?php if ($has_figure) : ?>
                <div class="fxm-figbox" aria-hidden="true">
                    <?php echo wp_kses(Frebix_Measurements_Look::dress_form($figures), Frebix_Measurements::kses_svg()); ?>
                    <div class="fxm-how"><b></b><span></span></div>
                </div>
            <?php endif; ?>

            <p class="fxm-steps-intro"><?php esc_html_e('Grab a soft tape. Keep it level and snug, not tight.', 'frebix-measurements'); ?></p>
            <div class="fxm-steps" role="list" aria-label="<?php esc_attr_e('Measurements', 'frebix-measurements'); ?>"></div>

            <div class="fxm-fields">
                <?php foreach ($fields as $i => $field) :
                    $field = wp_parse_args($field, array(
                        'id' => '',
                        'name' => '',
                        'type' => 'number',
                        'required' => 0,
                        'placeholder' => '',
                        'help_text' => '',
                        'min' => '',
                        'max' => '',
                        'group' => '',
                    ));
                    $html_id = 'frebix-field-' . (++$index);
                    $help_id = $html_id . '-help';
                    $unit_id = $html_id . '-unit';
                    $warn_id = '';
                    
                    $help_text = Frebix_Measurements::translate_default($field['help_text']);
                    $is_number = 'number' === $field['type'];
                    $has_min = is_numeric($field['min']);
                    $has_max = is_numeric($field['max']);
                    $figure = $figures[$i];
                    $human = null;
                    
                    $name = Frebix_Measurements::translate_default($field['name']);
                ?>
                    <div class="frebix-field-group fxm-field" data-figure="<?php echo esc_attr($figure); ?>" data-name="<?php echo esc_attr($name); ?>" data-help="<?php echo esc_attr($help_text); ?>"<?php if ($human) echo ' data-human="' . esc_attr($human[0] . ',' . $human[1]) . '"'; ?>>
                        <label class="fxm-label" for="<?php echo esc_attr($html_id); ?>">
                            <?php echo esc_html($name); ?>
                            <?php if (!empty($field['required'])) : ?>
                                <span class="required" aria-hidden="true">*</span>
                            <?php endif; ?>
                        </label>

                        <div class="frebix-input-wrapper fxm-box">
                            <input type="<?php echo $is_number ? 'number' : 'text'; ?>"
                                   id="<?php echo esc_attr($html_id); ?>"
                                   name="measurements[<?php echo esc_attr($field['id']); ?>]"
                                   data-field="<?php echo esc_attr($field['id']); ?>"
                                   placeholder="<?php echo esc_attr(Frebix_Measurements::translate_default($field['placeholder'])); ?>"
                                   <?php if ($has_min) echo 'min="' . esc_attr($field['min']) . '" data-min="' . esc_attr($field['min']) . '"'; ?>
                                   <?php if ($has_max) echo 'max="' . esc_attr($field['max']) . '" data-max="' . esc_attr($field['max']) . '"'; ?>
                                   <?php if ($is_number) echo 'step="any" inputmode="decimal"'; ?>
                                   <?php echo !empty($field['required']) ? 'required aria-required="true"' : ''; ?>
                                   aria-describedby="<?php echo esc_attr(trim($unit_id . ($help_text ? ' ' . $help_id : '') . ($warn_id ? ' ' . $warn_id : ''))); ?>"
                                   autocomplete="off"
                                   class="frebix-input">
                            <span class="frebix-unit" id="<?php echo esc_attr($unit_id); ?>"><?php echo esc_html($unit_label); ?></span>
                        </div>

                        <?php if (!empty($help_text)) : ?>
                            <p class="frebix-help-text fxm-help" id="<?php echo esc_attr($help_id); ?>"><?php echo esc_html($help_text); ?></p>
                        <?php endif; ?>
                        <?php if ('' !== $warn_id) : ?>
                            <p class="fxm-warn" id="<?php echo esc_attr($warn_id); ?>" hidden></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php  ?>

            <?php  ?>

            <?php if ('' !== trim($reassure)) : ?>
                <p class="fxm-section fxm-reassure"><?php echo esc_html($reassure); ?></p>
            <?php endif; ?>

            <div class="frebix-form-message" role="status" aria-live="polite"></div>
        </div>

        <div class="frebix-form-actions fxm-foot">
            <button type="button" class="fxm-btn fxm-btn--ghost fxm-back" hidden><?php esc_html_e('Back', 'frebix-measurements'); ?></button>
            <button type="button" class="fxm-btn fxm-next" hidden></button>
            <button type="submit" class="fxm-btn frebix-save-btn"><?php echo esc_html($form_save_text); ?></button>
        </div>
    </form>
</div>

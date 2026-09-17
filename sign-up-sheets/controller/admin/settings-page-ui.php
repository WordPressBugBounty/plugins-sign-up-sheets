<?php

/**
 * Reusable modern settings page renderer.
 *
 * Usage:
 *   $renderer = new SettingsPageUi();
 *   $renderer->render($sections, [
 *       'title'         => 'My Plugin Settings',
 *       'form_action'   => admin_url('...'),
 *       'nonces'        => [['action' => 'my-save', 'name' => '_my_nonce']],
 *       'hidden_fields' => [['name' => 'screen', 'value' => 'my-screen']],
 *   ]);
 *
 * $sections format is identical to SettingsMetaBoxes::getData().
 */

namespace FDSUS\Controller\Admin;

if (!defined('ABSPATH')) {
    exit;
}

class SettingsPageUi
{
    /**
     * @param array $sections From SettingsMetaBoxes::getData() or compatible format.
     * @param array $config   title, subtitle, form_action, nonces[], hidden_fields[]
     */
    public function render(array $sections, array $config = []): void
    {
        $config = array_merge([
            'title'         => __('Settings', 'sign-up-sheets'),
            'subtitle'      => '',
            'notice'        => '',
            'form_action'   => '',
            'nonces'        => [],
            'hidden_fields' => [],
        ], $config);
        ?>
        <div class="wrap fdsus-settings">
            <form method="post" action="<?php echo esc_url($config['form_action']); ?>" class="fdsus-settings-form">
                <div class="fdsus-settings-layout">
                    <?php $this->sidebar($sections, $config); ?>
                    <div class="fdsus-settings-content" id="fdsus-settings-content">
                        <?php if (!empty($config['notice'])) : ?>
                            <p class="fdsus-settings-revamp-notice"><span class="dashicons dashicons-lightbulb" aria-hidden="true"></span><span><?php echo wp_kses_post($config['notice']); ?></span></p>
                        <?php endif; ?>
                        <hr class="wp-header-end">
                        <?php foreach ($sections as $section) : ?>
                            <?php $this->section($section); ?>
                        <?php endforeach; ?>
                        <div role="status" id="fdsus-search-status" class="screen-reader-text"></div>
                    <div class="fdsus-settings-no-results">
                        <p class="fdsus-settings-no-results-heading"><?php esc_html_e('No settings found', 'sign-up-sheets'); ?></p>
                        <p class="fdsus-settings-no-results-sub"><?php esc_html_e('Nothing matched', 'sign-up-sheets'); ?> <strong class="fdsus-settings-no-results-query"></strong></p>
                    </div>
                    <div class="fdsus-settings-bottom-bar">
                            <p class="fdsus-settings-filter-note" hidden><?php esc_html_e('Some settings hidden, filtered by', 'sign-up-sheets'); ?> "<strong class="fdsus-settings-filter-note-query"></strong>". <button type="button" class="fdsus-settings-filter-clear button-link"><?php esc_html_e('Clear search', 'sign-up-sheets'); ?></button></p>
                            <?php $this->formFields($config); ?>
                            <input type="submit" class="button button-primary" value="<?php esc_attr_e('Save Changes', 'sign-up-sheets'); ?>">
                        </div>
                    </div>
                </div>
            </form>
        </div>
        <?php
    }

    private function sidebar(array $sections, array $config): void
    {
        ?>
        <aside class="fdsus-settings-sidebar">
            <div class="fdsus-settings-sidebar-header">
                <h1 class="fdsus-settings-plugin-name"><?php echo wp_kses_post($config['title']); ?></h1>
                <?php if ($config['subtitle']) : ?>
                    <span class="fdsus-settings-subtitle"><?php echo wp_kses_post($config['subtitle']); ?></span>
                <?php endif; ?>
            </div>
            <div class="fdsus-settings-search-wrap">
                <div class="fdsus-search-field">
                    <label for="fdsus-settings-search">
                        <?php esc_html_e('Search settings', 'sign-up-sheets'); ?>
                    </label>
                    <input
                        type="search"
                        id="fdsus-settings-search"
                        class="fdsus-settings-search"
                        autocomplete="off"
                    >
                </div>
            </div>
            <noscript><style>.fdsus-settings-search-wrap{display:none}</style></noscript>
            <nav class="fdsus-settings-nav" aria-label="<?php esc_attr_e('Settings sections', 'sign-up-sheets'); ?>">
                <ul role="list">
                    <?php foreach ($sections as $section) : ?>
                        <li class="fdsus-settings-nav-item" data-section="<?php echo esc_attr($section['id']); ?>">
                            <a href="#section-<?php echo esc_attr($section['id']); ?>">
                                <?php echo wp_kses_post($section['title']); ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </nav>
            <div class="fdsus-settings-sidebar-save">
                <input type="submit" class="button button-primary" value="<?php esc_attr_e('Save Changes', 'sign-up-sheets'); ?>">
            </div>
        </aside>
        <?php
    }

    private function formFields(array $config): void
    {
        if (empty($config['nonces']) && defined('WP_DEBUG') && WP_DEBUG) {
            _doing_it_wrong(
                __METHOD__,
                'SettingsPageUi::render() called with no nonces — form saves will fail.',
                '2.4.0'
            );
        }
        foreach ($config['nonces'] as $nonce) {
            wp_nonce_field($nonce['action'], $nonce['name'], $nonce['referer'] ?? true);
        }
        foreach ($config['hidden_fields'] as $field) {
            echo '<input type="hidden" name="' . esc_attr($field['name']) . '" value="' . esc_attr($field['value']) . '">';
        }
    }

    private function section(array $section): void
    {
        ?>
        <section
            id="section-<?php echo esc_attr($section['id']); ?>"
            class="fdsus-settings-section"
            data-section-id="<?php echo esc_attr($section['id']); ?>"
        >
            <h2 class="fdsus-settings-section-title"><?php echo wp_kses_post($section['title']); ?></h2>
            <div class="fdsus-settings-fields">
                <?php foreach ($section['options'] as $field) : ?>
                    <?php $this->field($field); ?>
                <?php endforeach; ?>
            </div>
        </section>
        <?php
    }

    private function field(array $f): void
    {
        $name     = $f['name']  ?? $f[1] ?? '';
        $label    = $f['label'] ?? $f[0] ?? null;
        $type     = $f['type']  ?? $f[2] ?? 'text';
        $note     = $f['note']  ?? $f[3] ?? null;
        $disabled = !empty($f['disabled']);
        $value    = array_key_exists('value', $f) ? $f['value'] : get_option($name);

        if (!empty($f['note_before']) && $type !== 'repeater') {
            echo '<div class="fdsus-settings-callout notice notice-info inline">' . wp_kses_post($f['note_before']) . '</div>';
        }

        if ($type === 'repeater') {
            $this->repeaterField($f, $name, $value, $note);
            return;
        }

        $rowClass  = 'fdsus-settings-field';
        $rowClass .= !empty($f['class']) ? ' ' . $f['class'] : '';
        if ($type === 'checkbox') {
            $rowClass .= ' fdsus-settings-field--toggle';
        }

        // show_when: evaluate against saved option values for initial render
        $showWhen      = $f['show_when'] ?? null;
        $initialHidden = false;
        if ($showWhen) {
            foreach ($showWhen as $depName => $depValue) {
                if (get_option($depName, '') !== $depValue) {
                    $initialHidden = true;
                    break;
                }
            }
        }

        $labelText = wp_strip_all_tags($label ?? '');
        $searchableParts = array($labelText, wp_strip_all_tags($note ?? ''));
        if (!empty($f['options']) && is_array($f['options'])) {
            $searchableParts[] = implode(' ', array_map('wp_strip_all_tags', $f['options']));
        }
        $searchableText = strtolower(trim(implode(' ', $searchableParts)));
        $isGroupLabel   = in_array($type, array('radio', 'checkboxes'), true);
        $wrapperTag     = $isGroupLabel ? 'fieldset' : 'div';
        ?>
        <?php echo '<' . $wrapperTag; ?>
            class="<?php echo esc_attr($rowClass); ?>"
            data-label="<?php echo esc_attr(strtolower($labelText)); ?>"
            data-searchable="<?php echo esc_attr($searchableText); ?>"
            <?php if ($showWhen) :
                ?>data-show-when="<?php echo esc_attr(wp_json_encode($showWhen)); ?>"<?php
            endif; ?>
            <?php if ($initialHidden) :
                ?>hidden<?php
            endif; ?>
        >
            <?php if ($label !== false) : ?>
                <div class="fdsus-settings-field-label">
                    <?php if ($label) : ?>
                        <?php if ($isGroupLabel) : ?>
                            <legend><?php echo wp_kses_post($label); ?></legend>
                        <?php else : ?>
                            <label id="<?php echo esc_attr($name); ?>-label" for="<?php echo esc_attr($name); ?>">
                                <?php echo wp_kses_post($label); ?>
                            </label>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <div class="fdsus-settings-field-control">
                <?php $this->input($f, $name, $type, $value, $disabled); ?>
                <?php if ($note) : ?>
                    <p class="description"><?php echo wp_kses_post($note); ?></p>
                <?php endif; ?>
            </div>
        <?php echo '</' . $wrapperTag . '>'; ?>
        <?php
    }

    private function input(array $f, string $name, string $type, $value, bool $disabled): void
    {
        $options  = $f['options'] ?? $f[4] ?? [];
        $label    = $f['label']   ?? $f[0] ?? null;
        $dis      = $disabled ? ' disabled' : '';
        $ariaLbl  = isset($f['aria-labelledby']) && $f['aria-labelledby'] === false
            ? ''
            : ' aria-labelledby="' . esc_attr($f['aria-labelledby'] ?? ($name . '-label')) . '"';
        $ariaDesc = !empty($f['aria-describedby'])
            ? ' aria-describedby="' . esc_attr($f['aria-describedby']) . '"' : '';

        switch ($type) {
            case 'text':
            case 'number':
                echo '<input type="' . esc_attr($type) . '" id="' . esc_attr($name)
                    . '" name="' . esc_attr($name) . '" value="' . esc_attr($value ?? '') . '" class="regular-text"'
                    . $dis . $ariaLbl . $ariaDesc . '>';
                break;

            case 'checkbox':
                ?>
                <label class="fdsus-settings-toggle">
                    <input
                        type="checkbox"
                        role="switch"
                        id="<?php echo esc_attr($name); ?>"
                        name="<?php echo esc_attr($name); ?>"
                        value="true"
                        <?php checked($value, 'true');
                        echo $dis . $ariaLbl . $ariaDesc; ?>
                    >
                    <span class="fdsus-settings-toggle-track" aria-hidden="true">
                        <span class="fdsus-settings-toggle-thumb"></span>
                    </span>
                </label>
                <?php
                break;

            case 'checkboxes':
                $i = 0;
                foreach ($options as $k => $v) {
                    $checked = is_array($value) && in_array($k, $value) ? ' checked' : '';
                    echo '<label class="fdsus-settings-check-label"><input type="checkbox" name="' . esc_attr($name)
                        . '[]" value="' . esc_attr($k) . '" id="' . esc_attr($name) . '-' . $i . '"'
                        . $checked . $dis . '> ' . esc_html($v) . '</label><br>';
                    $i++;
                }
                break;

            case 'radio':
                $i = 0;
                foreach ($options as $k => $v) {
                    $checked = $value === (string)$k ? ' checked' : '';
                    echo '<label class="fdsus-settings-check-label"><input type="radio" name="' . esc_attr($name)
                        . '" value="' . esc_attr($k) . '" id="' . esc_attr($name) . '-' . $i . '"'
                        . $checked . $dis . '> ' . esc_html($v) . '</label><br>';
                    $i++;
                }
                break;

            case 'textarea':
                echo '<textarea id="' . esc_attr($name) . '" name="' . esc_attr($name)
                    . '" rows="8" class="large-text"' . $dis . $ariaLbl . $ariaDesc . '>'
                    . esc_html($value ?? '') . '</textarea>';
                break;

            case 'dropdown':
                echo '<select id="' . esc_attr($name) . '" name="' . esc_attr($name) . '"'
                    . $dis . $ariaLbl . $ariaDesc . '>';
                foreach ($options as $k => $v) {
                    echo '<option value="' . esc_attr($k) . '"' . ($value == $k ? ' selected' : '') . '>'
                        . esc_html($v) . '</option>';
                }
                echo '</select>';
                break;

            case 'multiselect':
                echo '<select multiple id="' . esc_attr($name) . '" name="' . esc_attr($name)
                    . '[]" class="dlsmb-enhanced-select" data-dlsmb-ui="tom"'
                    . $dis . $ariaLbl . $ariaDesc . '>';
                foreach ($options as $k => $v) {
                    $sel = is_array($value) && in_array($k, $value) ? ' selected' : '';
                    echo '<option value="' . esc_attr($k) . '"' . $sel . '>' . esc_html($v) . '</option>';
                }
                echo '</select>';
                break;

            case 'button':
                echo sprintf(
                    '<a href="%s" class="button button-secondary%s" id="%s"%s%s>%s</a>',
                    esc_url($options['href']),
                    !empty($options['class']) ? ' ' . esc_attr($options['class']) : '',
                    esc_attr($name),
                    !empty($options['target']) ? ' target="' . esc_attr($options['target']) . '"' : '',
                    !empty($options['data-confirm']) ? ' data-confirm="' . esc_attr($options['data-confirm']) . '"' : '',
                    wp_kses_post($label ?? '')
                );
                break;
        }
    }

    private function repeaterField(array $f, string $name, $value, ?string $note): void
    {
        $allowAdd   = !isset($f['repeater_allow_add']) || (bool) $f['repeater_allow_add'];
        $cols       = $f['options'] ?? [];
        $label      = $f['label']   ?? $f[0] ?? null;
        $disabled   = !empty($f['disabled']);
        $class      = !empty($f['class']) ? ' ' . $f['class'] : '';
        $noteBefore = $f['note_before'] ?? null;
        $hasData    = !empty($value) && is_array($value);

        if (!$allowAdd && !$hasData && !$noteBefore) {
            return;
        }

        $labelText = strtolower(wp_strip_all_tags($label ?? ''));
        echo '<div class="fdsus-settings-field fdsus-settings-field--wide' . esc_attr($class) . '" data-label="' . esc_attr($labelText) . '">';

        if ($label !== false && $label) {
            echo '<div class="fdsus-settings-field-label">'
                . '<label id="' . esc_attr($name) . '-label">' . wp_kses_post($label) . '</label>'
                . '</div>';
        }

        if (!$hasData && !$allowAdd) {
            if ($noteBefore) {
                echo '<div class="fdsus-settings-callout notice notice-info inline">' . wp_kses_post($noteBefore) . '</div>';
            }
            echo '</div>';
            return;
        }

        echo '<div class="fdsus-settings-field-control">';
        echo '<table class="dls-sus-repeater fdsus-settings-repeater"><thead><tr>';
        foreach ($cols as $k => $col) {
            $desc = !empty($col['note'])
                ? ' <span class="description">' . wp_kses_post($col['note']) . '</span>' : '';
            echo '<th><label id="' . esc_attr($name . '_' . $k) . '-label">'
                . wp_kses($col['label'] . $desc, ['span' => ['class' => [], 'id' => [], 'aria-describedby' => []]])
                . '</label></th>';
        }
        echo '</tr></thead><tbody>';

        if (!empty($value) && is_array($value)) {
            foreach ($value as $rowK => $rowV) {
                echo '<tr>';
                foreach ($cols as $k => $col) {
                    $col['aria-labelledby'] = $name . '_' . $k . '-label';
                    $colName = $name . '[' . $rowK . '][' . $col['name'] . ']';
                    $colVal  = $rowV[$col['name']] ?? null;
                    $col['name'] = $colName;
                    echo '<td>';
                    $this->input($col, $colName, $col['type'], $colVal, $disabled);
                    echo '</td>';
                }
                echo '</tr>';
            }
        }

        if ($allowAdd) {
            $nextKey = !empty($value) && is_array($value) ? ((int) max(array_keys($value)) + 1) : 0;
            echo '<tr>';
            foreach ($cols as $k => $col) {
                $col['aria-labelledby'] = $name . '_' . $k . '-label';
                $colName = $name . '[' . $nextKey . '][' . $col['name'] . ']';
                $col['name'] = $colName;
                echo '<td>';
                $this->input($col, $colName, $col['type'], null, false);
                echo '</td>';
            }
            echo '</tr>';
        }

        echo '</tbody></table>';

        if ($note) {
            echo '<p class="description">' . wp_kses_post($note) . '</p>';
        }

        echo '</div>';

        if ($noteBefore) {
            echo '<div class="fdsus-settings-callout notice notice-info inline">' . wp_kses_post($noteBefore) . '</div>';
        }

        echo '</div>';
    }
}

<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Field;
use WpSeo\Input;
use WpSeo\Stored;

/** Fields on one of WordPress's own editing screens, and what comes back from them. */
final readonly class Form
{
    /**
     * @param string                     $about  what is edited, such as "post 12": a form sent for one thing never changes another
     * @param array<string, list<Field>> $groups by heading
     * @param \Closure(string): string   $stored the value a field has now
     */
    public function __construct(private string $about, private array $groups, private \Closure $stored) {}

    public function html(): string
    {
        $html = wp_nonce_field("wp-seo {$this->about}", 'wp_seo_nonce', false, false);
        foreach ($this->groups as $heading => $fields) {
            $html .= sprintf('<h3>%s</h3><table class="form-table" role="presentation">', esc_html($heading));
            foreach ($fields as $field) {
                $html .= $this->row($field);
            }
            $html .= '</table>';
        }

        return $html;
    }

    /** @return array<string, string> by name, only the fields that were on the form; an empty text means the default */
    public function posted(): array
    {
        if (wp_verify_nonce(Stored::text($_POST['wp_seo_nonce'] ?? null), "wp-seo {$this->about}") === false) {
            return [];
        }
        $posted = Stored::list(wp_unslash(Stored::list($_POST['wp_seo'] ?? null)));
        $values = [];
        foreach (array_merge(...array_values($this->groups)) as $field) {
            if (!isset($posted[$field->name])) {
                continue;
            }
            $values[$field->name] = $value = self::clean($field, $posted[$field->name]);
            if ($field->pictureId !== '' && $value !== ($this->stored)($field->name)) {
                $values[$field->pictureId] = (string) (attachment_url_to_postid($value) ?: '');
            }
        }

        return $values;
    }

    /** Not sanitize_text_field(): that takes the "%da" out of "%%date%%". */
    private static function clean(Field $field, mixed $value): string
    {
        $text = trim(Stored::text($value));

        return match ($field->input) {
            Input::Line, Input::Lines => wp_strip_all_tags(wp_pre_kses_less_than(wp_check_invalid_utf8($text)), true),
            Input::Markup => trim(wp_kses_post($text)),
            Input::Address => self::address($text),
            Input::Addresses => implode("\n", array_filter(array_map(self::address(...), preg_split('/\s+/', $text) ?: []))),
            Input::Switch => $text === '1' ? '1' : '',
            Input::Choice, Input::Choices => $field->choice(Stored::texts((array) $value)),
        };
    }

    private static function address(string $text): string
    {
        return preg_match('~^(https?://|/)~i', $text) === 1 ? sanitize_url($text, ['http', 'https']) : '';
    }

    private function row(Field $field): string
    {
        $id = "wp-seo-{$field->name}";
        $label = $field->input === Input::Choices
            ? esc_html($field->label)
            : sprintf('<label for="%s">%s</label>', esc_attr($id), esc_html($field->label));
        $hint = $field->hint === '' ? '' : sprintf('<p class="description">%s</p>', esc_html($field->hint));

        return sprintf('<tr><th scope="row">%s</th><td>%s%s</td></tr>', $label, $this->control($field, $id), $hint);
    }

    private function control(Field $field, string $id): string
    {
        $value = ($this->stored)($field->name);
        $name = "wp_seo[{$field->name}]";
        $named = sprintf('id="%s" name="%s"', esc_attr($id), esc_attr($name));

        return match ($field->input) {
            Input::Line => sprintf('<input type="text" class="large-text" %s value="%s" placeholder="%s">', $named, esc_attr($value), esc_attr($field->placeholder)),
            // Not type="url": browsers refuse an address on this site that starts with "/".
            Input::Address => sprintf('<input type="text" inputmode="url" class="large-text code" %s value="%s" placeholder="https://">', $named, esc_attr($value)) . ($field->pictureId === '' ? '' : self::chooser($id)),
            Input::Switch => sprintf('<input type="hidden" name="%s" value=""><input type="checkbox" %s value="1"%s>', esc_attr($name), $named, checked($value, '1', false)),
            Input::Lines, Input::Markup, Input::Addresses => sprintf('<textarea rows="3" class="large-text" %s placeholder="%s">%s</textarea>', $named, esc_attr($field->placeholder), esc_textarea($value)),
            Input::Choice => sprintf('<select %s>%s</select>', $named, self::options($field, $value)),
            Input::Choices => self::boxes($field, "{$name}[]", explode(',', $value)),
        };
    }

    /** The button that puts the address of an upload in the field; src/admin/picture.ts does the work. */
    private static function chooser(string $id): string
    {
        if (!current_user_can('upload_files')) {
            return '';
        }
        $script = dirname(__DIR__, 2) . '/assets/js/picture.js';
        wp_enqueue_media();
        wp_enqueue_script('wp-seo-picture', plugins_url('picture.js', $script), ['media-editor'], (string) filemtime($script), true);

        return sprintf('<p><button type="button" class="button hide-if-no-js" data-wp-seo-picture="%s">%s</button></p>', esc_attr($id), esc_html__('Choose a picture', 'wp-seo'));
    }

    private static function options(Field $field, string $value): string
    {
        $html = '';
        foreach ($field->options as $key => $label) {
            $html .= sprintf('<option value="%s"%s>%s</option>', esc_attr((string) $key), selected($value, (string) $key, false), esc_html($label));
        }

        return $html;
    }

    /** @param list<string> $chosen */
    private static function boxes(Field $field, string $name, array $chosen): string
    {
        // Browsers send nothing for an empty box; the hidden one says the boxes were there.
        $html = sprintf('<fieldset><legend class="screen-reader-text">%s</legend><input type="hidden" name="%s" value="">', esc_html($field->label), esc_attr($name));
        foreach ($field->options as $key => $label) {
            $html .= sprintf('<label><input type="checkbox" name="%s" value="%s"%s> %s</label><br>', esc_attr($name), esc_attr((string) $key), checked(in_array((string) $key, $chosen, true), true, false), esc_html($label));
        }

        return $html . '</fieldset>';
    }
}

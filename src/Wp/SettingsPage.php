<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Field;
use WpSeo\Input;
use WpSeo\Settings;
use WpSeo\Stored;

/** Yoast's settings, changed in Yoast's own options. */
final readonly class SettingsPage
{
    private const GENERAL = [
        'enable_xml_sitemap', 'enable_schema', 'enable_enhanced_slack_sharing', 'disableadvanced_meta', 'redirect_search_pretty_urls',
        'enable_llms_txt', 'googleverify', 'msverify', 'yandexverify', 'baiduverify', 'ahrefsverify',
    ];
    private const SOCIAL = ['facebook_site', 'twitter_site', 'other_social_urls', 'og_default_image', 'og_default_image_id', 'opengraph', 'twitter', 'pinterestverify'];

    public function __construct(private Settings $settings) {}

    public function register(): void
    {
        add_action('admin_menu', function (): void {
            add_options_page(__('WP SEO', 'wp-seo'), __('WP SEO', 'wp-seo'), 'manage_options', 'wp-seo', $this->show(...));
        });
        add_action('admin_post_wp_seo', $this->save(...));
    }

    private function show(): void
    {
        $tab = self::tab($_GET['tab'] ?? null);
        echo '<div class="wrap"><h1>' . esc_html__('WP SEO', 'wp-seo') . '</h1>';
        if (isset($_GET['saved'])) {
            wp_admin_notice(esc_html__('Saved.', 'wp-seo'), ['type' => 'success']);
        }
        echo '<nav class="nav-tab-wrapper">';
        foreach (SettingList::tabs() as $name => $label) {
            printf('<a href="%s" class="nav-tab%s">%s</a>', esc_url(self::address($name)), $name === $tab ? ' nav-tab-active' : '', esc_html($label));
        }
        echo '</nav>';
        if (in_array($tab, ['content', 'groups', 'other'], true)) {
            echo '<p>' . esc_html__('Words between %% are filled in for each page, such as %%title%%, %%sitename%% and %%sep%%.', 'wp-seo') . '</p>';
        }
        printf('<form id="wp-seo-settings" method="post" action="%s"><input type="hidden" name="action" value="wp_seo"><input type="hidden" name="tab" value="%s">', esc_url(admin_url('admin-post.php')), esc_attr($tab));
        echo $this->form($tab)->html(), get_submit_button(), '</form></div>';
    }

    private function save(): void
    {
        $tab = self::tab($_POST['tab'] ?? null);
        $fields = [];
        foreach (array_merge(...array_values(SettingList::of($tab))) as $field) {
            $fields[$field->name] = $field;
        }
        $changed = [];
        foreach (current_user_can('manage_options') ? $this->form($tab)->posted() : [] as $name => $value) {
            $field = $fields[$name] ?? null;
            if ($field === null || $value !== $this->value($field)) {
                $changed[self::option($name)][$name] = self::typed($field, $name, $value);
            }
        }
        foreach ($changed as $option => $values) {
            $all = $values + Stored::list(get_option($option));
            // What Yoast noted about a logo that is no longer there.
            update_option($option, array_diff_key($all, array_fill_keys(array_map(static fn(string $name): string => "{$name}_meta", array_keys($values)), true)));
        }
        wp_safe_redirect(self::address($tab) . '&saved=1', 302, 'WP SEO') && exit;
    }

    private function form(string $tab): Form
    {
        $groups = SettingList::of($tab);
        $values = [];
        foreach (array_merge(...array_values($groups)) as $field) {
            $values[$field->name] = $this->value($field);
        }

        return new Form("settings {$tab}", $groups, static fn(string $name): string => $values[$name] ?? '');
    }

    /** What holds now, as the form shows it. */
    private function value(Field $field): string
    {
        $name = $field->name;

        return match (true) {
            $field->input === Input::Switch => $this->settings->flag($name) ? '1' : '',
            $field->input === Input::Addresses => implode("\n", $this->settings->texts($name)),
            // In the order of the form, and without pages that are gone, so that saving something else leaves the setting alone.
            $field->input === Input::Choices => implode(',', array_intersect(array_map(strval(...), array_keys($field->options)), $this->settings->texts($name))),
            in_array($name, ModelText::CHOSEN, true) => isset($field->options[$this->settings->id($name)]) ? (string) $this->settings->id($name) : '',
            str_starts_with($name, 'title-') => $this->settings->title($name),
            default => $this->settings->text($name),
        };
    }

    /**
     * As Yoast stores it.
     *
     * @return list<int|string>|bool|int|string
     */
    private static function typed(?Field $field, string $name, string $value): array|bool|int|string
    {
        return match (true) {
            $field === null, $name === 'company_or_person_user_id', $name === 'search_character_limit', in_array($name, ModelText::CHOSEN, true) => (int) $value, // also the number of an upload
            $field->input === Input::Switch => $value === '1',
            $field->input === Input::Addresses => $value === '' ? [] : explode("\n", $value),
            $field->input === Input::Choices => $value === '' ? [] : array_map(intval(...), explode(',', $value)),
            $value === '' && preg_match('/-(?:maintax|ptparent)$/', $name) === 1 => 0,
            default => $value,
        };
    }

    private static function option(string $name): string
    {
        return match (true) {
            in_array($name, self::GENERAL, true), preg_match('/^(?:clean|deny|remove|search)_/', $name) === 1 => 'wpseo',
            in_array($name, self::SOCIAL, true) => 'wpseo_social',
            in_array($name, [...ModelText::CHOSEN, 'llms_txt_selection_mode', 'other_included_pages'], true) => 'wpseo_llmstxt',
            default => 'wpseo_titles',
        };
    }

    private static function tab(mixed $asked): string
    {
        $tab = sanitize_key(Stored::text($asked));

        return isset(SettingList::tabs()[$tab]) ? $tab : 'site';
    }

    private static function address(string $tab): string
    {
        return admin_url("options-general.php?page=wp-seo&tab={$tab}");
    }
}

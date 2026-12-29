<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Entry;
use WpSeo\Field;
use WpSeo\Input;
use WpSeo\Settings;

/** Which of Yoast's settings are on each tab of the settings page, by heading. */
final readonly class SettingList
{
    /** @return array<string, string> the tabs by name */
    public static function tabs(): array
    {
        return [
            'site' => __('This site', 'wp-seo'),
            'content' => __('Content', 'wp-seo'),
            'groups' => __('Categories and tags', 'wp-seo'),
            'other' => __('Other pages', 'wp-seo'),
            'breadcrumbs' => __('Breadcrumbs', 'wp-seo'),
            'cleanup' => __('Clean-up', 'wp-seo'),
            'ai' => __('AI tools', 'wp-seo'),
            'more' => __('More', 'wp-seo'),
        ];
    }

    /** @return array<string, list<Field>> */
    public static function of(string $tab): array
    {
        return match ($tab) {
            'content' => self::content(),
            'groups' => self::groups(),
            'other' => self::other(),
            'breadcrumbs' => self::breadcrumbs(),
            'cleanup' => self::cleanup(),
            'ai' => self::ai(),
            'more' => self::more(),
            default => self::site(),
        };
    }

    /** @return array<string, list<Field>> */
    private static function site(): array
    {
        $people = ['' => __('Nobody', 'wp-seo')];
        /** @var list<\WP_User> $users */
        $users = get_users(['capability' => 'edit_posts', 'orderby' => 'display_name']);
        foreach ($users as $user) {
            $people[$user->ID] = $user->display_name;
        }

        return [
            __('Name', 'wp-seo') => [
                new Field('website_name', __('Name of the site', 'wp-seo'), placeholder: get_bloginfo('name')),
                new Field('alternate_website_name', __('Another name for it', 'wp-seo')),
                new Field('separator', __('Sign between the parts of a title', 'wp-seo'), Input::Choice, Settings::SEPARATORS),
            ],
            __('Who is behind it', 'wp-seo') => [
                new Field('company_or_person', __('A company or a person', 'wp-seo'), Input::Choice, ['company' => __('Company or organization', 'wp-seo'), 'person' => __('Person', 'wp-seo')], hint: __('Below, only the fields of the one you choose are used.', 'wp-seo')),
                new Field('company_name', __('Name of the company', 'wp-seo')),
                new Field('company_alternate_name', __('Another name for the company', 'wp-seo')),
                self::picture('company_logo', __('Logo of the company', 'wp-seo')),
                new Field('company_or_person_user_id', __('Which person', 'wp-seo'), Input::Choice, $people),
                self::picture('person_logo', __('Picture of the person', 'wp-seo')),
            ],
            __('Elsewhere', 'wp-seo') => [
                new Field('facebook_site', __('Facebook page', 'wp-seo'), Input::Address),
                new Field('twitter_site', __('Name on X, without @', 'wp-seo')),
                new Field('other_social_urls', __('Other profiles', 'wp-seo'), Input::Addresses, hint: __('One address on each line.', 'wp-seo')),
                self::picture('og_default_image', __('Picture for pages that have none', 'wp-seo')),
            ],
        ];
    }

    /** @return array<string, list<Field>> */
    private static function content(): array
    {
        $groups = [];
        foreach (get_post_types(['public' => true], 'objects') as $type) {
            $name = $type->name;
            $groups["{$type->label} ({$name})"] = [
                ...($name === 'attachment' ? [new Field('disable-attachment', __('No page for each upload: lead visitors to the file', 'wp-seo'), Input::Switch)] : []),
                ...self::texts($name),
                self::hidden("noindex-{$name}"),
                self::kind("schema-page-type-{$name}", __('Kind of page', 'wp-seo'), FieldList::PAGES),
                self::kind("schema-article-type-{$name}", __('Kind of article', 'wp-seo'), Entry::ARTICLES),
                self::editable("display-metabox-pt-{$name}"),
            ];
            if ($type->has_archive !== false) {
                /* translators: %s: a kind of content, such as Products. */
                $groups[sprintf(__('List of all: %s', 'wp-seo'), "{$type->label} ({$name})")] = [
                    ...self::texts("ptarchive-{$name}"),
                    self::hidden("noindex-ptarchive-{$name}"),
                    new Field("bctitle-ptarchive-{$name}", __('Name in breadcrumbs', 'wp-seo')),
                ];
            }
        }

        return $groups;
    }

    /** @return array<string, list<Field>> */
    private static function groups(): array
    {
        $groups = [];
        foreach (get_taxonomies(['public' => true], 'objects') as $taxonomy) {
            $name = $taxonomy->name;
            $groups["{$taxonomy->label} ({$name})"] = [
                ...($name === 'post_format' ? [new Field('disable-post_format', __('Switch these pages off', 'wp-seo'), Input::Switch)] : []),
                ...self::texts("tax-{$name}"),
                self::hidden("noindex-tax-{$name}"),
                self::editable("display-metabox-tax-{$name}"),
            ];
        }

        return $groups;
    }

    /** @return array<string, list<Field>> */
    private static function other(): array
    {
        $home = get_option('show_on_front') === 'page' ? [] : [__('Front page', 'wp-seo') => [
            ...self::texts('home-wpseo'),
            new Field('open_graph_frontpage_title', __('Title when shared', 'wp-seo')),
            new Field('open_graph_frontpage_desc', __('Description when shared', 'wp-seo'), Input::Lines),
            self::picture('open_graph_frontpage_image', __('Picture when shared', 'wp-seo')),
        ]];

        return [
            ...$home,
            __('Authors', 'wp-seo') => [
                self::off('disable-author'),
                ...self::texts('author-wpseo'),
                self::hidden('noindex-author-wpseo'),
                new Field('noindex-author-noposts-wpseo', __('Keep authors without posts out of search results', 'wp-seo'), Input::Switch),
            ],
            __('Dates', 'wp-seo') => [self::off('disable-date'), ...self::texts('archive-wpseo'), self::hidden('noindex-archive-wpseo')],
            __('Search', 'wp-seo') => [new Field('title-search-wpseo', __('Title', 'wp-seo'))],
            __('Page not found', 'wp-seo') => [new Field('title-404-wpseo', __('Title', 'wp-seo'))],
        ];
    }

    /** @return array<string, list<Field>> */
    private static function breadcrumbs(): array
    {
        $lists = ['' => __('None', 'wp-seo'), 'post' => __('Posts', 'wp-seo')];
        foreach (get_post_types(['public' => true, 'has_archive' => true], 'objects') as $type) {
            $lists[$type->name] = $type->label;
        }
        $within = [];
        foreach (get_post_types(['public' => true], 'objects') as $type) {
            $choices = array_filter(get_object_taxonomies($type->name, 'objects'), static fn(\WP_Taxonomy $taxonomy): bool => $taxonomy->public);
            if ($choices !== []) {
                $within[] = new Field("post_types-{$type->name}-maintax", $type->label, Input::Choice, ['' => __('None', 'wp-seo'), ...array_map(static fn(\WP_Taxonomy $taxonomy): string => $taxonomy->label, $choices)]);
            }
        }
        $parents = [];
        foreach (get_taxonomies(['public' => true, '_builtin' => false], 'objects') as $taxonomy) {
            $parents[] = new Field("taxonomy-{$taxonomy->name}-ptparent", $taxonomy->label, Input::Choice, $lists);
        }

        return array_filter([
            __('Breadcrumbs', 'wp-seo') => [
                new Field('breadcrumbs-enable', __('Show breadcrumbs where the theme has a place for them', 'wp-seo'), Input::Switch),
                new Field('breadcrumbs-sep', __('Sign between the steps', 'wp-seo'), Input::Markup),
                new Field('breadcrumbs-home', __('Name of the front page', 'wp-seo'), Input::Markup),
                new Field('breadcrumbs-prefix', __('Text before them', 'wp-seo'), Input::Markup),
                new Field('breadcrumbs-archiveprefix', __('Text before a date or an author', 'wp-seo'), Input::Markup),
                new Field('breadcrumbs-searchprefix', __('Text before what was searched for', 'wp-seo'), Input::Markup),
                new Field('breadcrumbs-404crumb', __('Name of a page that was not found', 'wp-seo'), Input::Markup),
                new Field('breadcrumbs-display-blog-page', __('Show the page with all posts', 'wp-seo'), Input::Switch),
                new Field('breadcrumbs-boldlast', __('Last step in bold', 'wp-seo'), Input::Switch),
            ],
            __('Which grouping comes before', 'wp-seo') => $within,
            __('Which list comes before', 'wp-seo') => $parents,
        ]);
    }

    /** @return array<string, list<Field>> */
    private static function more(): array
    {
        $switch = static fn(string $name, string $label): Field => new Field($name, $label, Input::Switch);

        return [
            __('Parts', 'wp-seo') => [
                $switch('enable_xml_sitemap', __('Sitemaps', 'wp-seo')),
                $switch('enable_schema', __('Structured data', 'wp-seo')),
                $switch('opengraph', __('Tags for social media', 'wp-seo')),
                $switch('twitter', __('Tags for X', 'wp-seo')),
                $switch('enable_enhanced_slack_sharing', __('Author and reading time when shared', 'wp-seo')),
                $switch('disableadvanced_meta', __('Only editors can change the advanced fields', 'wp-seo')),
            ],
            __('Feeds', 'wp-seo') => [
                new Field('rssbefore', __('Text before each post', 'wp-seo'), Input::Markup),
                new Field('rssafter', __('Text after each post', 'wp-seo'), Input::Markup, hint: __('%%POSTLINK%%, %%BLOGLINK%%, %%AUTHORLINK%% and %%BLOGDESCLINK%% become links.', 'wp-seo')),
            ],
            __('Keep out of robots.txt', 'wp-seo') => [
                $switch('deny_search_crawling', __('Search results of this site', 'wp-seo')),
                $switch('deny_wp_json_crawling', __('The WordPress API', 'wp-seo')),
                $switch('deny_adsbot_crawling', __('Google AdsBot', 'wp-seo')),
            ],
            __('Proof that this site is yours', 'wp-seo') => [
                new Field('googleverify', 'Google'),
                new Field('msverify', 'Bing'),
                new Field('yandexverify', 'Yandex'),
                new Field('baiduverify', 'Baidu'),
                new Field('ahrefsverify', 'Ahrefs'),
                new Field('pinterestverify', 'Pinterest'),
            ],
        ];
    }

    /**
     * @param array<string, string> $labels by the name of the setting
     *
     * @return list<Field>
     */
    private static function switches(array $labels): array
    {
        return array_map(static fn(string $name, string $label): Field => new Field($name, $label, Input::Switch), array_keys($labels), array_values($labels));
    }

    /** @return array<string, list<Field>> */
    private static function cleanup(): array
    {
        return [
            __('Leave out of every page', 'wp-seo') => self::switches([
                'remove_shortlinks' => __('Short links', 'wp-seo'),
                'remove_rest_api_links' => __('Links to the WordPress API', 'wp-seo'),
                'remove_rsd_wlw_links' => __('Links for old blog editors', 'wp-seo'),
                'remove_oembed_links' => __('Links for embedding on other sites', 'wp-seo'),
                'remove_generator' => __('The version of WordPress', 'wp-seo'),
                'remove_emoji_scripts' => __('The script for emoji in old browsers', 'wp-seo'),
                'remove_pingback_header' => __('The pingback address', 'wp-seo'),
                'remove_powered_by_header' => __('The version of PHP', 'wp-seo'),
            ]),
            __('Switch these feeds off', 'wp-seo') => self::switches([
                'remove_feed_global' => __('All posts', 'wp-seo'),
                'remove_feed_global_comments' => __('All comments', 'wp-seo'),
                'remove_feed_post_comments' => __('Comments of each post', 'wp-seo'),
                'remove_feed_authors' => __('Authors', 'wp-seo'),
                'remove_feed_post_types' => __('Lists of other content', 'wp-seo'),
                'remove_feed_categories' => __('Categories', 'wp-seo'),
                'remove_feed_tags' => __('Tags', 'wp-seo'),
                'remove_feed_custom_taxonomies' => __('Other groupings', 'wp-seo'),
                'remove_feed_search' => __('Search results', 'wp-seo'),
                'remove_atom_rdf_feeds' => __('The Atom and RDF versions', 'wp-seo'),
            ]),
            __('Search on this site', 'wp-seo') => [
                ...self::switches([
                    'search_cleanup' => __('Check what is searched for', 'wp-seo'),
                    'search_cleanup_emoji' => __('Refuse emoji and other special signs', 'wp-seo'),
                    'search_cleanup_patterns' => __('Refuse known spam', 'wp-seo'),
                    'redirect_search_pretty_urls' => __('Send /search/… on to /?s=…', 'wp-seo'),
                ]),
                new Field('search_character_limit', __('Longest search, in letters', 'wp-seo')),
            ],
            __('Addresses', 'wp-seo') => [
                ...self::switches([
                    'stripcategorybase' => __('Leave "category" out of the addresses of categories', 'wp-seo'),
                    'clean_campaign_tracking_urls' => __('Put campaign names (utm) after a #', 'wp-seo'),
                    'clean_permalinks' => __('Take away what a page does not use', 'wp-seo'),
                ]),
                new Field('clean_permalinks_extra_variables', __('Names that may stay', 'wp-seo'), hint: __('Separated by commas. Shops and other plugins may need theirs, such as "key" for WooCommerce orders.', 'wp-seo')),
            ],
        ];
    }

    /** @return array<string, list<Field>> */
    private static function ai(): array
    {
        $pages = [];
        $found = get_pages();
        foreach ($found === false ? [] : $found as $page) {
            $pages[$page->ID] = $page->post_title !== '' ? $page->post_title : "#{$page->ID}";
        }
        $page = static fn(string $name, string $label): Field => new Field($name, $label, Input::Choice, ['' => __('None', 'wp-seo')] + $pages);

        return [
            __('Summary of the site, at /llms.txt', 'wp-seo') => [
                new Field('enable_llms_txt', __('Offer it', 'wp-seo'), Input::Switch),
                new Field('llms_txt_selection_mode', __('Which pages are in it', 'wp-seo'), Input::Choice, ['auto' => __('Those that changed last', 'wp-seo'), 'manual' => __('The ones chosen below', 'wp-seo')]),
            ],
            __('Chosen pages', 'wp-seo') => [
                $page('about_us_page', __('About us', 'wp-seo')),
                $page('contact_page', __('Contact', 'wp-seo')),
                $page('terms_page', __('Terms', 'wp-seo')),
                $page('privacy_policy_page', __('Privacy', 'wp-seo')),
                $page('shop_page', __('Shop', 'wp-seo')),
                new Field('other_included_pages', __('Other pages', 'wp-seo'), Input::Choices, $pages),
            ],
        ];
    }

    /** @return list<Field> */
    private static function texts(string $of): array
    {
        return [new Field("title-{$of}", __('Title', 'wp-seo')), new Field("metadesc-{$of}", __('Description', 'wp-seo'), Input::Lines)];
    }

    private static function hidden(string $name): Field
    {
        return new Field($name, __('Keep out of search results', 'wp-seo'), Input::Switch);
    }

    private static function off(string $name): Field
    {
        return new Field($name, __('Switch these pages off', 'wp-seo'), Input::Switch);
    }

    private static function editable(string $name): Field
    {
        return new Field($name, __('Show the fields when editing', 'wp-seo'), Input::Switch);
    }

    private static function picture(string $name, string $label): Field
    {
        return new Field($name, $label, Input::Address, pictureId: "{$name}_id");
    }

    /** @param list<string> $types */
    private static function kind(string $name, string $label, array $types): Field
    {
        return new Field($name, $label, Input::Choice, array_combine($types, $types));
    }
}

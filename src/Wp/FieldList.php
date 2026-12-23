<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Entry;
use WpSeo\Field;
use WpSeo\Input;
use WpSeo\Settings;
use WpSeo\Stored;

/** Which fields an editor gets, by heading. */
final readonly class FieldList
{
    /** Yoast's list. */
    public const PAGES = [
        'WebPage', 'ItemPage', 'AboutPage', 'FAQPage', 'QAPage', 'ProfilePage', 'ContactPage', 'MedicalWebPage', 'CollectionPage',
        'CheckoutPage', 'RealEstateListing', 'SearchResultsPage',
    ];

    public function __construct(private Settings $settings) {}

    /** @return array<string, list<Field>> */
    public function ofPost(\WP_Post $post): array
    {
        $type = $post->post_type;

        return array_filter([
            __('Search results', 'wp-seo') => [...$this->search($type, 'metadesc'), ...self::mainTerms($post)],
            __('Sharing', 'wp-seo') => $this->sharing(),
            __('Advanced', 'wp-seo') => $this->advanced([
                $this->index('meta-robots-noindex', $type, '1', '2'),
                new Field('meta-robots-nofollow', __('Links on this page', 'wp-seo'), Input::Choice, [
                    '' => __('Search engines may follow them', 'wp-seo'),
                    '1' => __('Search engines should not follow them', 'wp-seo'),
                ]),
                new Field('meta-robots-adv', __('Search engines should not', 'wp-seo'), Input::Choices, [
                    'noimageindex' => __('show pictures from this page', 'wp-seo'),
                    'noarchive' => __('keep a copy of this page', 'wp-seo'),
                    'nosnippet' => __('show a piece of its text', 'wp-seo'),
                ]),
                $this->schemaType('page', $type, self::PAGES),
                $this->schemaType('article', $type, Entry::ARTICLES),
            ]),
        ]);
    }

    /** @return array<string, list<Field>> */
    public function ofTerm(string $taxonomy): array
    {
        return array_filter([
            __('Search results', 'wp-seo') => $this->search("tax-{$taxonomy}", 'desc'),
            __('Sharing', 'wp-seo') => $this->sharing(),
            __('Advanced', 'wp-seo') => $this->advanced([$this->index('noindex', "tax-{$taxonomy}", 'noindex', 'index')]),
        ]);
    }

    /** @return array<string, list<Field>> */
    public function ofAuthor(): array
    {
        $page = $this->settings->flag('disable-author') ? [] : [
            ...$this->search('author-wpseo', 'metadesc'),
            new Field('noindex_author', __('In search results', 'wp-seo'), Input::Choice, [
                '' => __('Show this author\'s page', 'wp-seo'),
                'on' => __('Do not show this author\'s page', 'wp-seo'),
            ]),
        ];

        return [__('Search engines', 'wp-seo') => [
            ...$page,
            new Field('pronouns', __('Pronouns', 'wp-seo'), hint: __('For search engines, such as she/her, he/him or they/them.', 'wp-seo')),
        ]];
    }

    /** @return list<Field> */
    private function search(string $of, string $description): array
    {
        $name = match (true) {
            str_starts_with($of, 'tax-') => '%%term_title%%',
            $of === 'author-wpseo' => '%%name%%',
            default => '%%title%%',
        };
        /* translators: 1: a word that is filled in, such as %%title%%. 2: %%sitename%%. */
        $hint = sprintf(__('Words between two percent signs are filled in for each page, such as %1$s and %2$s.', 'wp-seo'), $name, '%%sitename%%');

        return [
            new Field('title', __('Title', 'wp-seo'), placeholder: $this->settings->title("title-{$of}"), hint: $hint),
            new Field($description, __('Description', 'wp-seo'), Input::Lines, placeholder: $this->settings->text("metadesc-{$of}")),
        ];
    }

    /** @return list<Field> */
    private function sharing(): array
    {
        $fields = [];
        foreach (['opengraph' => __('Social media', 'wp-seo'), 'twitter' => __('X', 'wp-seo')] as $network => $name) {
            if (!$this->settings->flag($network)) {
                continue;
            }
            $fields[] = new Field("{$network}-title", $name . ': ' . __('title', 'wp-seo'), hint: __('Left empty, the title and description above are used.', 'wp-seo'));
            $fields[] = new Field("{$network}-description", $name . ': ' . __('description', 'wp-seo'), Input::Lines);
            $fields[] = new Field("{$network}-image", $name . ': ' . __('picture', 'wp-seo'), Input::Address, hint: __('The address of a picture. In the media library: "Copy URL to clipboard".', 'wp-seo'), pictureId: "{$network}-image-id");
        }

        return $fields;
    }

    /**
     * Yoast keeps these from authors, unless its setting says otherwise.
     *
     * @param list<Field> $fields
     *
     * @return list<Field>
     */
    private function advanced(array $fields): array
    {
        if ($this->settings->flag('disableadvanced_meta') && !current_user_can('edit_others_posts')) {
            return [];
        }

        return [
            ...$fields,
            ...($this->settings->flag('breadcrumbs-enable') ? [new Field('bctitle', __('Name in breadcrumbs', 'wp-seo'))] : []),
            new Field('canonical', __('Main address', 'wp-seo'), Input::Address, hint: __('Only when the same text is also at another address, and search engines should show that one.', 'wp-seo')),
        ];
    }

    private function index(string $name, string $of, string $hidden, string $shown): Field
    {
        $no = __('Do not show', 'wp-seo');
        $yes = __('Show', 'wp-seo');

        return new Field($name, __('In search results', 'wp-seo'), Input::Choice, [
            '' => self::byDefault($this->settings->flag("noindex-{$of}") ? $no : $yes),
            $shown => $yes,
            $hidden => $no,
        ]);
    }

    /** @param list<string> $types */
    private function schemaType(string $kind, string $of, array $types): Field
    {
        return new Field(
            "schema_{$kind}_type",
            $kind === 'page' ? __('Kind of page', 'wp-seo') : __('Kind of article', 'wp-seo'),
            Input::Choice,
            ['' => self::byDefault($this->settings->text("schema-{$kind}-type-{$of}")), ...array_combine($types, $types)],
        );
    }

    private static function byDefault(string $what): string
    {
        /* translators: %s: what holds when nothing is chosen. */
        return sprintf(__('Default (%s)', 'wp-seo'), $what);
    }

    /**
     * Which of its categories a post mainly belongs to. With one category there is nothing to choose.
     *
     * @return list<Field>
     */
    private static function mainTerms(\WP_Post $post): array
    {
        $fields = [];
        foreach (get_object_taxonomies($post, 'objects') as $taxonomy) {
            $terms = get_the_terms($post, $taxonomy->name);
            if (!$taxonomy->hierarchical || !is_array($terms) || count($terms) < 2) {
                continue;
            }
            $options = ['' => __('The first one', 'wp-seo')];
            foreach ($terms as $term) {
                $options[$term->term_id] = $term->name;
            }
            /* translators: %s: a kind of grouping, such as Category. */
            $fields[] = new Field("primary_{$taxonomy->name}", sprintf(__('Main one: %s', 'wp-seo'), Stored::text($taxonomy->labels->singular_name)), Input::Choice, $options, hint: __('Used in breadcrumbs and in the address of the page.', 'wp-seo'));
        }

        return $fields;
    }
}

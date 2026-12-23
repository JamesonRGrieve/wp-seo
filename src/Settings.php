<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** Yoast's stored settings, with its defaults for what the site never changed. Names are Yoast's own. */
final readonly class Settings
{
    /** Yoast's list. It has "less than" and "greater than" swapped, and a site's titles depend on that. */
    private const SEPARATORS = [
        'sc-dash' => '-', 'sc-ndash' => '–', 'sc-mdash' => '—', 'sc-colon' => ':', 'sc-middot' => '·', 'sc-bull' => '•', 'sc-star' => '*',
        'sc-smstar' => '⋆', 'sc-pipe' => '|', 'sc-tilde' => '~', 'sc-laquo' => '«', 'sc-raquo' => '»', 'sc-lt' => '>', 'sc-gt' => '<',
    ];

    /** @param array<array-key, mixed> $stored the options wpseo, wpseo_titles and wpseo_social together, as their names don't overlap */
    public function __construct(private array $stored, private Phrases $phrases = new Phrases()) {}

    public function text(string $name): string
    {
        return is_scalar($this->stored[$name] ?? null) ? Stored::text($this->stored[$name]) : $this->defaultText($name);
    }

    /** A title setting that was emptied means the default, not a page without a title. */
    public function title(string $name): string
    {
        $text = $this->text($name);

        return $text !== '' ? $text : $this->defaultText($name);
    }

    public function flag(string $name): bool
    {
        return is_scalar($this->stored[$name] ?? null) ? (bool) $this->stored[$name] : self::defaultFlag($name);
    }

    /** @return list<string> those that are filled in */
    public function texts(string $name): array
    {
        return array_values(array_filter(Stored::texts(Stored::list($this->stored[$name] ?? null)), static fn(string $text): bool => $text !== ''));
    }

    /** The id of a post, term, user or image; 0 for none. */
    public function id(string $name): int
    {
        return Stored::number($this->stored[$name] ?? null);
    }

    public function separator(): string
    {
        return self::SEPARATORS[$this->text('separator')] ?? self::SEPARATORS['sc-dash'];
    }

    private function defaultText(string $name): string
    {
        $words = $this->phrases;

        return match ($name) {
            'separator' => 'sc-dash',
            'title-home-wpseo' => '%%sitename%% %%page%% %%sep%% %%sitedesc%%',
            'title-author-wpseo' => sprintf($words->author, '%%name%%', '%%sitename%%') . ' %%page%% ',
            'title-archive-wpseo' => '%%date%% %%page%% %%sep%% %%sitename%%',
            'title-search-wpseo' => sprintf($words->search, '%%searchphrase%%') . ' %%page%% %%sep%% %%sitename%%',
            'title-404-wpseo' => $words->notFound . ' %%sep%% %%sitename%%',
            'social-title-author-wpseo' => '%%name%%',
            'social-title-archive-wpseo' => '%%date%%',
            'open_graph_frontpage_title' => '%%sitename%%',
            'rssafter' => sprintf($words->feedCredit, '%%POSTLINK%%', '%%BLOGLINK%%'),
            'breadcrumbs-home' => $words->crumbHome,
            'breadcrumbs-404crumb' => $words->crumbNotFound,
            'breadcrumbs-archiveprefix' => $words->crumbArchive,
            'breadcrumbs-searchprefix' => $words->crumbSearch,
            'breadcrumbs-sep' => '»',
            'company_or_person' => 'company',
            'twitter_card_type' => 'summary_large_image',
            'schema-article-type-post' => 'Article',
            default => $this->defaultOfType($name),
        };
    }

    /** The settings Yoast has once per post type and taxonomy. The longer prefix comes first. */
    private function defaultOfType(string $name): string
    {
        $archive = sprintf($this->phrases->archive, '%%pt_plural%%');
        $archives = sprintf($this->phrases->archives, '%%term_title%%');

        return match (true) {
            str_starts_with($name, 'title-ptarchive-') => $archive . ' %%page%% %%sep%% %%sitename%%',
            str_starts_with($name, 'title-tax-') => $archives . ' %%page%% %%sep%% %%sitename%%',
            str_starts_with($name, 'title-') => '%%title%% %%page%% %%sep%% %%sitename%%',
            str_starts_with($name, 'social-title-ptarchive-') => $archive,
            str_starts_with($name, 'social-title-tax-') => $archives,
            str_starts_with($name, 'social-title-') => '%%title%%',
            str_starts_with($name, 'schema-page-type-') => 'WebPage',
            str_starts_with($name, 'schema-article-type-') => 'None',
            default => '',
        };
    }

    private static function defaultFlag(string $name): bool
    {
        return str_starts_with($name, 'display-metabox-') || in_array($name, [
            'disableadvanced_meta', 'noindex-author-noposts-wpseo', 'noindex-archive-wpseo', 'noindex-tax-post_format', 'disable-attachment',
            'breadcrumbs-enable', 'breadcrumbs-display-blog-page', 'opengraph', 'twitter', 'enable_xml_sitemap', 'enable_schema',
            'enable_enhanced_slack_sharing', // the "Written by" labels
        ], true);
    }
}

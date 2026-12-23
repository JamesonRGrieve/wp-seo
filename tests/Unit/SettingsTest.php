<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WpSeo\Phrases;
use WpSeo\Settings;
use WpSeo\Template;

final class SettingsTest extends TestCase
{
    public function testTexts(): void
    {
        $settings = new Settings(['other_social_urls' => ['https://example.com', '', 7], 'damaged' => 'x']);

        self::assertSame([['https://example.com', '7'], [], []], [$settings->texts('other_social_urls'), $settings->texts('damaged'), $settings->texts('missing')]);
    }

    /** @return iterable<string, array{string, array<string, string>, string}> the titles Yoast SEO 29.1 printed as installed */
    public static function defaultTitles(): iterable
    {
        yield 'post' => ['title-post', ['title' => 'A plain post'], 'A plain post - Sample Roastery'];
        yield 'own post type' => ['title-product', ['title' => 'Stoneware mug'], 'Stoneware mug - Sample Roastery'];
        yield 'taxonomy' => ['title-tax-category', ['term_title' => 'Beans', 'page' => '- Page 2 of 2'], 'Beans Archives - Page 2 of 2 - Sample Roastery'];
        yield 'author' => ['title-author-wpseo', ['name' => 'Morgan Demo'], 'Morgan Demo, Author at Sample Roastery'];
        yield 'date' => ['title-archive-wpseo', ['date' => 'January 2026'], 'January 2026 - Sample Roastery'];
        yield 'search' => ['title-search-wpseo', ['searchphrase' => 'coffee'], 'You searched for coffee - Sample Roastery'];
        yield 'not found' => ['title-404-wpseo', [], 'Page not found - Sample Roastery'];
    }

    /** @param array<string, string> $values */
    #[DataProvider('defaultTitles')]
    public function testDefaultTitles(string $name, array $values, string $expected): void
    {
        $settings = new Settings([]);
        $values += ['sep' => $settings->separator(), 'sitename' => 'Sample Roastery'];

        self::assertSame($expected, (new Template($settings->title($name)))->fill(static fn(string $variable): ?string => $values[$variable] ?? null));
    }

    /** @return iterable<string, array{string, string}> from Yoast's source */
    public static function defaultTexts(): iterable
    {
        yield 'home' => ['title-home-wpseo', '%%sitename%% %%page%% %%sep%% %%sitedesc%%'];
        yield 'archive of a post type' => ['title-ptarchive-event', '%%pt_plural%% Archive %%page%% %%sep%% %%sitename%%'];
        yield 'social title of a post type' => ['social-title-page', '%%title%%'];
        yield 'social title of an archive' => ['social-title-ptarchive-event', '%%pt_plural%% Archive'];
        yield 'social title of a taxonomy' => ['social-title-tax-category', '%%term_title%% Archives'];
        yield 'social title of an author' => ['social-title-author-wpseo', '%%name%%'];
        yield 'social title of a date' => ['social-title-archive-wpseo', '%%date%%'];
        yield 'social title of the front page' => ['open_graph_frontpage_title', '%%sitename%%'];
        yield 'credit in the feed' => ['rssafter', 'The post %%POSTLINK%% appeared first on %%BLOGLINK%%.'];
        yield 'breadcrumb home' => ['breadcrumbs-home', 'Home'];
        yield 'breadcrumb not found' => ['breadcrumbs-404crumb', 'Error 404: Page not found'];
        yield 'breadcrumb archive' => ['breadcrumbs-archiveprefix', 'Archives for'];
        yield 'breadcrumb search' => ['breadcrumbs-searchprefix', 'You searched for'];
        yield 'breadcrumb separator' => ['breadcrumbs-sep', '»'];
        yield 'company or person' => ['company_or_person', 'company'];
        yield 'card' => ['twitter_card_type', 'summary_large_image'];
        yield 'page type' => ['schema-page-type-product', 'WebPage'];
        yield 'article type of posts' => ['schema-article-type-post', 'Article'];
        yield 'article type of others' => ['schema-article-type-page', 'None'];
        yield 'description' => ['metadesc-post', ''];
    }

    #[DataProvider('defaultTexts')]
    public function testDefaultTexts(string $name, string $expected): void
    {
        self::assertSame($expected, (new Settings([]))->text($name));
    }

    public function testStoredValuesWin(): void
    {
        $settings = new Settings(['separator' => 'sc-pipe', 'title-post' => '%%title%%', 'opengraph' => false, 'noindex-tax-post_tag' => true, 'company_logo_id' => '12']);

        self::assertSame('|', $settings->separator());
        self::assertSame('%%title%%', $settings->title('title-post'));
        self::assertFalse($settings->flag('opengraph'));
        self::assertTrue($settings->flag('noindex-tax-post_tag'));
        self::assertSame(12, $settings->id('company_logo_id'));
    }

    public function testAnEmptiedTitleIsTheDefaultButAnEmptiedTextStaysEmpty(): void
    {
        $settings = new Settings(['title-page' => '', 'rssafter' => '']);

        self::assertSame('%%title%% %%page%% %%sep%% %%sitename%%', $settings->title('title-page'));
        self::assertSame('', $settings->text('rssafter'));
    }

    public function testDamagedValuesCountAsNeverSet(): void
    {
        $settings = new Settings(['separator' => ['sc-pipe'], 'opengraph' => [], 'company_logo_id' => -3, 'og_default_image_id' => '']);

        self::assertSame('-', $settings->separator());
        self::assertTrue($settings->flag('opengraph'));
        self::assertSame(0, $settings->id('company_logo_id'));
        self::assertSame(0, $settings->id('og_default_image_id'));
        self::assertFalse($settings->flag('noindex-post'));
        self::assertTrue($settings->flag('enable_enhanced_slack_sharing'));
    }

    public function testSwappedAndUnknownSeparators(): void
    {
        self::assertSame('>', (new Settings(['separator' => 'sc-lt']))->separator());
        self::assertSame('-', (new Settings(['separator' => 'sc-gone']))->separator());
    }

    public function testTranslatedWords(): void
    {
        $settings = new Settings([], new Phrases(notFound: 'Page non trouvée'));

        self::assertSame('Page non trouvée %%sep%% %%sitename%%', $settings->title('title-404-wpseo'));
    }
}

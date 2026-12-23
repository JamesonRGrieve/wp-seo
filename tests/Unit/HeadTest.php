<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WpSeo\Credits;
use WpSeo\Head;
use WpSeo\Image;
use WpSeo\Kind;
use WpSeo\Page;
use WpSeo\Robots;
use WpSeo\Settings;
use WpSeo\Tag;

/** Pages and their tags as Yoast SEO 29.1 printed them (builder-tooling wordpress-seo-compare), unless a test says otherwise. */
final class HeadTest extends TestCase
{
    private const SITE = 'https://example.com';

    /**
     * @param array<string, scalar> $settings
     *
     * @return list<string>
     */
    private static function printed(Page $page, array $settings = ['twitter_site' => 'example']): array
    {
        $tags = (new Head(new Settings($settings), 'Sample Roastery', 'en_US'))->tags($page);

        return array_map(static fn(Tag $tag): string => "{$tag->kind} {$tag->name} = {$tag->value}", $tags);
    }

    private static function wide(): Image
    {
        return new Image(self::SITE . '/wide.png', 1600, 900, 'image/png');
    }

    public function testAPost(): void
    {
        $page = new Page(
            Kind::Single,
            title: 'A plain post | Sample Roastery',
            description: 'A plain post.',
            url: self::SITE . '/a-plain-post/',
            canonical: self::SITE . '/a-plain-post/',
            image: self::wide(),
            credits: new Credits('Morgan Demo', creator: 'example', publisher: 'https://www.facebook.com/example', published: '2026-01-15T10:00:00+00:00'),
        );

        self::assertSame([
            'name description = A plain post.',
            'link canonical = https://example.com/a-plain-post/',
            'property og:locale = en_US',
            'property og:type = article',
            'property og:title = A plain post | Sample Roastery',
            'property og:description = A plain post.',
            'property og:url = https://example.com/a-plain-post/',
            'property og:site_name = Sample Roastery',
            'property article:publisher = https://www.facebook.com/example',
            'property article:published_time = 2026-01-15T10:00:00+00:00',
            'property og:image = https://example.com/wide.png',
            'property og:image:width = 1600',
            'property og:image:height = 900',
            'property og:image:type = image/png',
            'name author = Morgan Demo',
            'name twitter:card = summary_large_image',
            'name twitter:creator = @example',
            'name twitter:site = @example',
            'name twitter:label1 = Written by',
            'name twitter:data1 = Morgan Demo',
        ], self::printed($page));
    }

    public function testOwnSocialTexts(): void
    {
        $tags = self::printed(new Page(
            Kind::Single,
            title: 'Own social fields | Sample Roastery',
            socialTitle: 'Title for sharing',
            socialDescription: 'Description for sharing',
            xTitle: 'Title for X',
            xDescription: 'Description for X',
            xImage: new Image(self::SITE . '/x.png'),
        ));

        self::assertContains('property og:title = Title for sharing', $tags);
        self::assertContains('property og:description = Description for sharing', $tags);
        self::assertContains('name twitter:title = Title for X', $tags);
        self::assertContains('name twitter:description = Description for X', $tags);
        self::assertContains('name twitter:image = https://example.com/x.png', $tags);
    }

    public function testKeptOutOfSearchEnginesHasNoAddressesForThem(): void
    {
        $tags = self::printed(new Page(Kind::Single, new Robots(index: false), url: self::SITE . '/kept-out/', canonical: self::SITE . '/kept-out/', next: self::SITE . '/kept-out/2/'));

        self::assertSame([], preg_grep('/^link /', $tags));
        self::assertContains('property og:url = https://example.com/kept-out/', $tags);
    }

    public function testAnAddressOutsideTheLatinAlphabet(): void
    {
        $tags = self::printed(new Page(Kind::Single, canonical: self::SITE . '/%d1%87%d0%b0%d0%b9/', next: self::SITE . '/%d1%87%d0%b0%d0%b9/2/'));

        self::assertContains('link canonical = https://example.com/чай/', $tags);
        self::assertContains('link next = https://example.com/%d1%87%d0%b0%d0%b9/2/', $tags);
    }

    public function testACanonicalElsewhereIsAlsoTheSharedAddress(): void
    {
        $page = ['url' => self::SITE . '/here/', 'canonical' => self::SITE . '/original/', 'written' => self::SITE . '/original/'];

        self::assertContains('property og:url = https://example.com/original/', self::printed(new Page(Kind::Single, ...$page)));
        self::assertContains('property og:url = https://example.com/чай/', self::printed(new Page(Kind::Single, ...['written' => 'https://example.com/%d1%87%d0%b0%d0%b9/'] + $page)));
        self::assertContains('property og:url = https://example.com/here/', self::printed(new Page(Kind::PostsPage, ...$page))); // from Yoast's source
    }

    public function testThePartsOfAPost(): void
    {
        $tags = self::printed(new Page(Kind::Single, previous: self::SITE . '/in-three-parts/', next: self::SITE . '/in-three-parts/3/'));

        self::assertSame(['link prev = https://example.com/in-three-parts/', 'link next = https://example.com/in-three-parts/3/'], array_slice($tags, 0, 2));
    }

    /** @return iterable<string, array{Kind, string}> */
    public static function socialTypes(): iterable
    {
        yield 'front page' => [Kind::FrontPage, 'website'];
        yield 'latest posts' => [Kind::LatestPosts, 'website'];
        yield 'posts page' => [Kind::PostsPage, 'article'];
        yield 'category' => [Kind::Term, 'article'];
        yield 'archive of a post type' => [Kind::PostTypeArchive, 'website'];
        yield 'author' => [Kind::Author, 'profile'];
        yield 'date' => [Kind::Date, 'website'];
    }

    #[DataProvider('socialTypes')]
    public function testSocialTypes(Kind $kind, string $type): void
    {
        self::assertContains("property og:type = {$type}", self::printed(new Page($kind)));
    }

    public function testOnlyOnePostOrPageNamesItsAuthorAndPublisher(): void
    {
        $tags = self::printed(new Page(Kind::Term, title: 'Beans', credits: new Credits('Morgan Demo', creator: 'morgan', publisher: 'https://www.facebook.com/example')));

        self::assertSame([
            'property og:locale = en_US', 'property og:type = article', 'property og:title = Beans', 'property og:site_name = Sample Roastery',
            'name twitter:card = summary_large_image', 'name twitter:site = @example',
        ], $tags);
    }

    public function testASearchRepeatsItsTitleForX(): void
    {
        self::assertContains('name twitter:title = Results for coffee', self::printed(new Page(Kind::Search, title: 'Results for coffee')));
    }

    public function testNotFound(): void
    {
        self::assertSame(
            ['property og:locale = en_US', 'property og:title = Not here | Sample Roastery', 'property og:site_name = Sample Roastery'],
            self::printed(new Page(Kind::NotFound, new Robots(index: false), title: 'Not here | Sample Roastery')),
        );
        self::assertSame([], self::printed(new Page(Kind::NotFound, title: 'Not here'), ['opengraph' => false]));
    }

    public function testTheFrontPageCarriesTheVerificationCodes(): void
    {
        $settings = ['googleverify' => 'google-demo-code', 'msverify' => 'ABCDEF0123456789'];
        $tags = self::printed(new Page(Kind::FrontPage, credits: new Credits('Morgan Demo')), $settings);

        self::assertSame(['name msvalidate.01 = ABCDEF0123456789', 'name google-site-verification = google-demo-code'], array_slice($tags, -2));
        self::assertNotContains('name twitter:label1 = Written by', $tags);
        self::assertNotContains('name google-site-verification = google-demo-code', self::printed(new Page(Kind::Single), $settings));
    }

    /** From Yoast's source: the recorded site has Open Graph switched on. */
    public function testWithoutOpenGraphXGetsItsOwnTexts(): void
    {
        $page = new Page(Kind::Single, title: 'A plain post', description: 'Plain.', image: self::wide(), credits: new Credits('Morgan Demo', readingTime: '3 minutes'));

        self::assertSame([
            'name description = Plain.',
            'name twitter:card = summary_large_image',
            'name twitter:title = A plain post',
            'name twitter:description = Plain.',
            'name twitter:image = https://example.com/wide.png',
            'name twitter:label1 = Written by',
            'name twitter:data1 = Morgan Demo',
            'name twitter:label2 = Est. reading time',
            'name twitter:data2 = 3 minutes',
        ], self::printed($page, ['opengraph' => false]));
        self::assertSame(['name description = Plain.'], self::printed($page, ['opengraph' => false, 'twitter' => false, 'enable_enhanced_slack_sharing' => false]));
    }

    public function testAnAccountStoredAsAnAddress(): void
    {
        self::assertContains('name twitter:site = @example', self::printed(new Page(Kind::Single), ['twitter_site' => 'https://x.com/example']));
    }
}

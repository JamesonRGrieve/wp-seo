<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WpSeo\Composer;
use WpSeo\Fields;
use WpSeo\Kind;
use WpSeo\Numbering;
use WpSeo\Page;
use WpSeo\Settings;
use WpSeo\Subject;

final class ComposerTest extends TestCase
{
    private const URL = 'https://example.com/journal/';

    /** @param array<string, scalar> $settings */
    private static function page(Subject $subject, array $settings = []): Page
    {
        $values = ['title' => 'A plain post', 'sitename' => 'Sample Roastery', 'sep' => '-', 'excerpt' => 'From the text.'];

        return (new Composer(new Settings($settings), static fn(string $name): ?string => $values[$name] ?? null))->page($subject);
    }

    /** @return iterable<string, array{Kind, string, string}> the kind, its type, and how Yoast ends its settings */
    public static function kinds(): iterable
    {
        yield 'post' => [Kind::Single, 'post', 'post'];
        yield 'front page' => [Kind::FrontPage, 'page', 'page'];
        yield 'posts page' => [Kind::PostsPage, 'page', 'page'];
        yield 'latest posts' => [Kind::LatestPosts, '', 'home-wpseo'];
        yield 'category' => [Kind::Term, 'category', 'tax-category'];
        yield 'archive of a post type' => [Kind::PostTypeArchive, 'event', 'ptarchive-event'];
        yield 'author' => [Kind::Author, '', 'author-wpseo'];
        yield 'date' => [Kind::Date, '', 'archive-wpseo'];
        yield 'search' => [Kind::Search, '', 'search-wpseo'];
        yield 'not found' => [Kind::NotFound, '', '404-wpseo'];
    }

    #[DataProvider('kinds')]
    public function testEachKindHasItsOwnSettings(Kind $kind, string $type, string $suffix): void
    {
        $page = self::page(new Subject($kind, $type), ["title-{$suffix}" => 'Its title %%sep%% %%sitename%%', "metadesc-{$suffix}" => 'Its description']);

        self::assertSame('Its title - Sample Roastery', $page->title);
        self::assertSame('Its description', $page->description);
    }

    public function testThePagesOwnFieldsComeFirst(): void
    {
        $fields = new Fields('Own %%title%%', 'Own description', socialTitle: 'Shared %%title%%', socialDescription: 'Shared', xTitle: 'X %%title%%', xDescription: 'X');
        $page = self::page(new Subject(Kind::Single, 'post', $fields), ['title-post' => 'Setting', 'metadesc-post' => 'Setting']);

        self::assertSame(
            ['Own A plain post', 'Own description', 'Shared A plain post', 'Shared', 'X A plain post', 'X'],
            [$page->title, $page->description, $page->socialTitle, $page->socialDescription, $page->xTitle, $page->xDescription],
        );
    }

    public function testTheSummaryIsSharedOnlyWithoutADescription(): void
    {
        $subject = new Subject(Kind::Single, 'post', summary: 'An excerpt.');

        self::assertSame('An excerpt.', self::page($subject)->socialDescription);
        self::assertSame('', self::page($subject, ['metadesc-post' => '%%excerpt%%'])->socialDescription);
        self::assertSame('', self::page($subject, ['metadesc-post' => '%%focuskw%%'])->socialDescription, 'a description that comes out empty');
    }

    public function testAShopIsTitledLikeItsProductsAndSharedLikeAPage(): void
    {
        $page = self::page(new Subject(Kind::Single, 'page', listed: 'product', summary: 'Its excerpt.'), ['title-page' => 'Shop |', 'metadesc-product' => 'Mugs.']);

        self::assertSame(['A plain post - Sample Roastery', 'Mugs.', 'Shop |', 'Its excerpt.'], [$page->title, $page->description, $page->socialTitle, $page->socialDescription]);
    }

    /** @return iterable<string, array{Subject, array<string, bool>, bool}> */
    public static function indexing(): iterable
    {
        $refused = new Fields(index: false);
        $allowed = new Fields(index: true);
        yield 'post' => [new Subject(Kind::Single, 'post'), [], true];
        yield 'post type kept out' => [new Subject(Kind::Single, 'post'), ['noindex-post' => true], false];
        yield 'post type kept out, this one not' => [new Subject(Kind::Single, 'post', $allowed), ['noindex-post' => true], true];
        yield 'private post' => [new Subject(Kind::Single, 'post', hidden: true), [], false];
        yield 'post kept out' => [new Subject(Kind::Single, 'post', $refused), [], false];
        yield 'tags kept out' => [new Subject(Kind::Term, 'post_tag'), ['noindex-tax-post_tag' => true], false];
        yield 'several categories at once' => [new Subject(Kind::Term, 'category', $allowed, mixed: true), [], false];
        yield 'dates as installed' => [new Subject(Kind::Date), [], false];
        yield 'dates let in' => [new Subject(Kind::Date), ['noindex-archive-wpseo' => false], true];
        yield 'search' => [new Subject(Kind::Search), [], false];
        yield 'not found' => [new Subject(Kind::NotFound), [], false];
        yield 'latest posts' => [new Subject(Kind::LatestPosts), [], true];
    }

    /** @param array<string, bool> $settings */
    #[DataProvider('indexing')]
    public function testIndexing(Subject $subject, array $settings, bool $index): void
    {
        self::assertSame($index, self::page($subject, $settings)->robots->index);
    }

    /** @return iterable<string, array{Kind, int, array{string, string, string}}> canonical, previous and next of three parts */
    public static function parts(): iterable
    {
        yield 'first' => [Kind::PostsPage, 1, [self::URL, '', self::URL . 'page/2/']];
        yield 'second' => [Kind::PostsPage, 2, [self::URL . 'page/2/', self::URL, self::URL . 'page/3/']];
        yield 'last' => [Kind::PostsPage, 3, [self::URL . 'page/3/', self::URL . 'page/2/', '']];
        yield 'second of a post' => [Kind::Single, 2, [self::URL . '2/', self::URL, self::URL . '3/']];
        yield 'beyond the last' => [Kind::Single, 9, [self::URL, '', '']];
    }

    /** @param array{string, string, string} $expected */
    #[DataProvider('parts')]
    public function testParts(Kind $kind, int $number, array $expected): void
    {
        $page = self::page(new Subject($kind, 'post', url: self::URL, numbering: new Numbering($number, 3, $kind !== Kind::Single)));

        self::assertSame($expected, [$page->canonical, $page->previous, $page->next]);
        self::assertSame(self::URL, $page->url);
    }

    public function testAWrittenCanonicalHoldsForEveryPart(): void
    {
        $page = self::page(new Subject(Kind::Single, 'post', new Fields(canonical: 'https://example.com/original/'), url: self::URL, numbering: new Numbering(2, 3)));

        self::assertSame(['https://example.com/original/', 'https://example.com/original/'], [$page->canonical, $page->written]);
    }
}

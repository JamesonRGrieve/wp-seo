<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit\Wp;

use PHPUnit\Framework\Attributes\DataProvider;
use WpSeo\Page;
use WpSeo\Settings;
use WpSeo\Wp\CurrentPage;
use WpSeo\Wp\ListLinks;
use WpSeo\Wp\Shown;

final class ListLinksTest extends WordPressTestCase
{
    private const URL = 'https://example.com/journal/';

    protected function setUp(): void
    {
        parent::setUp();
        remove_all_filters('render_block'); // WordPress's own want a whole block
    }

    protected function tearDown(): void
    {
        remove_all_filters('render_block');
        $_GET = [];
    }

    /** @param array<string, mixed> $attributes */
    private static function shows(string $name, string $html = '', array $attributes = []): void
    {
        self::assertSame($html, apply_filters('render_block', $html, ['blockName' => $name, 'attrs' => $attributes]));
    }

    private static function started(): ListLinks
    {
        $links = new ListLinks();
        $links->register();
        self::shows('core/query-pagination-previous', '<a href="/journal/?query-3-page=1" class="before">Before</a>');
        self::shows('core/query-pagination-next', '<a href="/journal/?query-3-page=3&#038;lang=fr">After</a>');

        return $links;
    }

    public function testTheButtonsOfAListWithItsOwnQuery(): void
    {
        $links = self::started();
        self::shows('core/query', '', ['query' => ['inherit' => false]]);
        self::shows('core/query', '', ['query' => ['inherit' => true]]);
        self::shows('core/paragraph', '<p>Text</p>');

        self::assertSame([self::URL . '?query-3-page=1', self::URL . '?query-3-page=3&lang=fr'], [$links->previous(self::URL), $links->next(self::URL)]);
    }

    public function testTheListOfThePageItselfHasOtherAddresses(): void
    {
        $links = self::started();
        self::shows('core/query', '', ['query' => ['inherit' => true]]);

        self::assertSame(['', ''], [$links->previous(self::URL), $links->next(self::URL)]);
    }

    /** @return iterable<string, array{string, string}> */
    public static function buttons(): iterable
    {
        yield 'whole address' => ['<a href="https://example.org/?query-3-page=2">After</a>', 'https://example.org/?query-3-page=2'];
        yield 'last page' => ['', ''];
        yield 'no link' => ['<span>After</span>', ''];
        yield 'link to nowhere' => ['<a>After</a>', ''];
        yield 'neither kind' => ['<a href="?query-3-page=2">After</a>', ''];
    }

    #[DataProvider('buttons')]
    public function testButtons(string $button, string $address): void
    {
        $links = self::started();
        self::shows('core/query', '', ['query' => ['inherit' => false]]);
        self::shows('core/query-pagination-next', $button);

        self::assertSame($address, $links->next(self::URL));
    }

    /** @param array<string, mixed> $query */
    private static function page(array $query): Page
    {
        return (new CurrentPage(new Settings([]), Shown::by(self::visit($query))))->page();
    }

    public function testAnArchiveCountsThePagesOfAListInIt(): void
    {
        $term = self::term('Pages of a list');
        $url = (string) get_category_link($term);
        $_GET = ['lang' => 'fr', 'query-3-page' => '3'];
        $page = self::page(['cat' => $term->term_id]);

        self::assertSame([$url, "{$url}?query-3-page=3", "{$url}?query-3-page=2", ''], [$page->url, $page->canonical, $page->previous, $page->next]);
    }

    public function testAPostDoesNot(): void
    {
        $post = self::post();
        $_GET = ['query-3-page' => '3'];
        $page = self::page(['p' => $post->ID]);

        self::assertSame([$page->url, '', ''], [$page->canonical, $page->previous, $page->next]);
    }

    public function testAPostInPartsTakesItForThePart(): void
    {
        $post = self::post(['post_content' => 'One<!--nextpage-->Two<!--nextpage-->Three']);
        $_GET = ['query-3-page' => '2'];
        $page = self::page(['p' => $post->ID]);

        self::assertSame(["{$page->url}?query-3-page=2", $page->url, "{$page->url}?query-3-page=3"], [$page->canonical, $page->previous, $page->next]);
    }
}

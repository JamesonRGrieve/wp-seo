<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WpSeo\Numbering;

final class NumberingTest extends TestCase
{
    /** @return iterable<string, array{array{base?: string, pretty?: bool, slash?: bool, loop?: string}, string, int, bool, string}> */
    public static function addresses(): iterable
    {
        yield 'part of a post' => [[], 'https://example.com/in-three-parts/', 2, false, 'https://example.com/in-three-parts/2/'];
        yield 'part of a list' => [[], 'https://example.com/journal/', 3, true, 'https://example.com/journal/page/3/'];
        yield 'first part' => [[], 'https://example.com/journal/', 1, true, 'https://example.com/journal/'];
        yield 'front page' => [[], 'https://example.com/', 2, true, 'https://example.com/page/2/'];
        yield 'with a query' => [[], 'https://example.com/journal/?lang=fr', 2, true, 'https://example.com/journal/page/2/?lang=fr'];
        yield 'own word and no slash' => [['base' => 'seite', 'slash' => false], 'https://example.com/journal', 2, true, 'https://example.com/journal/seite/2'];
        yield 'plain addresses' => [['pretty' => false], 'https://example.com/?cat=2', 2, true, 'https://example.com/?cat=2&page=2'];
        yield 'plain front page' => [['pretty' => false], 'https://example.com', 2, true, 'https://example.com?page=2'];
        yield 'list in a page' => [['loop' => 'query-3-page'], 'https://example.com/journal/', 2, true, 'https://example.com/journal/?query-3-page=2'];
        yield 'list in a page with a query' => [['loop' => 'query-3-page'], 'https://example.com/journal/?lang=fr', 2, false, 'https://example.com/journal/?lang=fr&query-3-page=2'];
        yield 'no address' => [[], '', 2, true, ''];
    }

    /** @param array{base?: string, pretty?: bool, slash?: bool, loop?: string} $site */
    #[DataProvider('addresses')]
    public function testAddresses(array $site, string $first, int $number, bool $list, string $expected): void
    {
        self::assertSame($expected, (new Numbering(1, 1, $list, ...$site))->address($first, $number));
    }

    public function testTheNumberOfAListInThePageIsTakenOnTrust(): void
    {
        $own = new Numbering(2, 3);
        self::assertSame([2, false, true, true, false], [$own->current(), $own->has(0), $own->has(1), $own->has(3), $own->has(4)]);

        $list = new Numbering(1, 2, loop: 'query-3-page', turned: 5);
        self::assertSame([5, true, false], [$list->current(), $list->has(5), $list->has(6)]);
    }
}

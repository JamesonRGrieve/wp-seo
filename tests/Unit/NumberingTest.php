<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WpSeo\Numbering;

final class NumberingTest extends TestCase
{
    /** @return iterable<string, array{array{base?: string, pretty?: bool, slash?: bool}, string, int, bool, string}> */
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
        yield 'no address' => [[], '', 2, true, ''];
    }

    /** @param array{base?: string, pretty?: bool, slash?: bool} $site */
    #[DataProvider('addresses')]
    public function testAddresses(array $site, string $first, int $number, bool $list, string $expected): void
    {
        self::assertSame($expected, (new Numbering(1, 1, $list, ...$site))->address($first, $number));
    }
}

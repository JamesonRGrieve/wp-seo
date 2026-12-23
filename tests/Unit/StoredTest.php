<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpSeo\Stored;

final class StoredTest extends TestCase
{
    public function testTexts(): void
    {
        self::assertSame(['title' => 'Beans', 'id' => '7', 'damaged' => '', 'missing' => ''], Stored::texts(['title' => 'Beans', 'id' => 7, 'damaged' => ['x'], 'missing' => null]));
    }

    public function testNumbers(): void
    {
        self::assertSame([12, 7, 0, 0, 0, 0], array_map(Stored::number(...), ['12', 7, -3, '', 'x', ['1']]));
    }

    public function testLists(): void
    {
        self::assertSame([['a'], []], [Stored::list(['a']), Stored::list('a')]);
        self::assertSame(['page', 'page', '', ''], array_map(Stored::firstText(...), ['page', ['page', 'post'], [], null]));
    }
}

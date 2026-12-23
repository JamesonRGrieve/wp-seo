<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WpSeo\Robots;

/** The expected lines are the ones Yoast SEO 29.1 printed (builder-tooling wordpress-seo-compare), but for the last two. */
final class RobotsTest extends TestCase
{
    /** @return iterable<string, array{bool, bool, string, string}> */
    public static function pages(): iterable
    {
        yield 'ordinary' => [true, true, '', 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1'];
        yield 'kept out' => [false, false, '', 'noindex, nofollow'];
        yield 'search results' => [false, true, '', 'noindex, follow'];
        yield 'every refusal' => [true, true, 'noarchive,nosnippet,noimageindex', 'index, follow, max-image-preview:none, max-video-preview:-1, noimageindex, noarchive, nosnippet'];
        yield 'one refusal' => [true, true, 'noarchive', 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1, noarchive'];
        yield 'refusals of a page kept out' => [false, true, 'noarchive,nosnippet', 'noindex, follow'];
    }

    // The object is made here: coverage doesn't count what a data provider runs.
    #[DataProvider('pages')]
    public function testWritesTheTag(bool $index, bool $follow, string $advanced, string $expected): void
    {
        self::assertSame($expected, Robots::fromStored($index, $follow, $advanced)->content());
    }
}

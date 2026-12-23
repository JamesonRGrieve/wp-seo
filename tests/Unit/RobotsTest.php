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
    /** @return iterable<string, array{Robots, string}> */
    public static function pages(): iterable
    {
        yield 'ordinary' => [new Robots(), 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1'];
        yield 'kept out' => [Robots::fromStored(false, false, ''), 'noindex, nofollow'];
        yield 'search results' => [new Robots(index: false), 'noindex, follow'];
        yield 'every refusal' => [Robots::fromStored(true, true, 'noarchive,nosnippet,noimageindex'), 'index, follow, max-image-preview:none, max-video-preview:-1, noimageindex, noarchive, nosnippet'];
        yield 'one refusal' => [Robots::fromStored(true, true, 'noarchive'), 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1, noarchive'];
        yield 'refusals of a page kept out' => [Robots::fromStored(false, true, 'noarchive,nosnippet'), 'noindex, follow'];
    }

    #[DataProvider('pages')]
    public function testWritesTheTag(Robots $robots, string $expected): void
    {
        self::assertSame($expected, $robots->content());
    }
}

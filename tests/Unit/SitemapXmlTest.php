<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpSeo\SitemapEntry;
use WpSeo\SitemapXml;

final class SitemapXmlTest extends TestCase
{
    public function testAnIndex(): void
    {
        $xml = simplexml_load_string(SitemapXml::index([new SitemapEntry('https://example.com/post-sitemap.xml', '2026-01-15T10:00:00+00:00'), new SitemapEntry('https://example.com/author-sitemap.xml')]));

        self::assertNotFalse($xml);
        self::assertSame(['sitemapindex', 2, '2026-01-15T10:00:00+00:00', 0], [$xml->getName(), count($xml->sitemap), (string) $xml->sitemap[0]?->lastmod, count($xml->sitemap[1]->lastmod ?? [])]);
    }

    public function testAddressesAreEncodedOnce(): void
    {
        $xml = SitemapXml::pages([new SitemapEntry('https://example.com/café/caf%C3%A9/?a=1&b=2&amp;c=3', images: ["https://example.com/o'clock <1>.png"])]);

        self::assertStringContainsString('<loc>https://example.com/caf%C3%A9/caf%C3%A9/?a=1&amp;b=2&amp;c=3</loc>', $xml);
        self::assertStringContainsString('<image:loc>https://example.com/o&apos;clock%20%3C1%3E.png</image:loc>', $xml);
        self::assertNotFalse(simplexml_load_string($xml));
    }
}

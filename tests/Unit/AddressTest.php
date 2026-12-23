<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpSeo\Address;

final class AddressTest extends TestCase
{
    public function testTheCampaignGoesAside(): void
    {
        self::assertSame('https://example.com/a/?x=1#utm_source=news&UTM_term=y', (new Address('https://example.com/a/?utm_source=news&x=1&UTM_term=y'))->withCampaignAside());
        self::assertSame('https://example.com/a/#utm_source=news', (new Address('https://example.com/a/?utm_source=news'))->withCampaignAside());
        self::assertSame('', (new Address('https://example.com/a/?x=utm_source'))->withCampaignAside());
        self::assertSame('', (new Address('https://example.com/a/'))->withCampaignAside());
    }

    public function testWhatWasAdded(): void
    {
        self::assertSame([['gclid' => '1', 'key' => 'k'], ['x' => ['2']]], (new Address('/a/?gclid=1&x[]=2&key=k'))->added(['', ' key']));
        self::assertSame([[], []], (new Address('/a/'))->added([]));
    }
}

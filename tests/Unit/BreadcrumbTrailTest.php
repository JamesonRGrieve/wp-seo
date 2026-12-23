<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpSeo\BreadcrumbTrail;
use WpSeo\Crumb;
use WpSeo\Settings;

final class BreadcrumbTrailTest extends TestCase
{
    public function testATrail(): void
    {
        $crumbs = [new Crumb('Home', 'https://example.com/?a=1&b=2'), new Crumb(' '), new Crumb('Shelf'), new Crumb('Mug', 'https://example.com/mug/')];

        self::assertSame(
            '<span><span><a href="https://example.com/?a=1&amp;b=2">Home</a></span> » <span>Shelf</span> » <span class="breadcrumb_last" aria-current="page">Mug</span></span>',
            BreadcrumbTrail::html($crumbs, new Settings([])),
        );
        self::assertSame(
            "\tYou are here:\n<span><span class=\"breadcrumb_last\" aria-current=\"page\"><strong>Mug</strong></span></span>",
            BreadcrumbTrail::html([new Crumb('Mug')], new Settings(['breadcrumbs-boldlast' => true, 'breadcrumbs-prefix' => 'You are here:'])),
        );
        self::assertSame('', BreadcrumbTrail::html([new Crumb('')], new Settings([])));
    }
}

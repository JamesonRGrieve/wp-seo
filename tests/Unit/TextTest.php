<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpSeo\Text;

final class TextTest extends TestCase
{
    public function testPlain(): void
    {
        self::assertSame('One two Three • four five', Text::plain("<p>One<br/>two</p><p>Three</p>\n<ul><li class=\"x\">four</li></ul> five<script>alert(1)</script>"));
        self::assertSame('Own title &#038; description', Text::plain('Own title &#038; description'));
    }

    public function testFormatted(): void
    {
        self::assertSame('<p>Roasted <strong>weekly</strong>.</p>', Text::formatted('<div><p>Roasted <strong>weekly</strong>.</p></div>'));
    }

    public function testWords(): void
    {
        self::assertSame(6, Text::words('A plain post', '<p>One</p><p>two</p><pre>not counted</pre> three'));
        self::assertSame(3, Text::words('', 'one&nbsp;two'), 'Yoast counts the "nbsp" too');
        self::assertSame(3, Text::words('Свежий кофе', 'каждый'));
    }
}

<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpSeo\HowTo;
use WpSeo\Image;
use WpSeo\Step;

final class HowToTest extends TestCase
{
    public function testOfABlock(): void
    {
        $image = static fn(string $address): Image => new Image($address, 10);
        $howTo = HowTo::ofBlock([
            'jsonDescription' => 'Brew <em>well</em>.',
            'hasDuration' => true,
            'minutes' => '5',
            'steps' => [
                ['id' => 's1', 'jsonName' => 'Grind', 'jsonText' => 'Coarse.', 'images' => [['type' => 'img', 'props' => ['src' => 'https://example.com/grind.png']]]],
                ['id' => 's2', 'text' => ['old', ['type' => 'img', 'props' => ['src' => 'https://example.com/old.png']]]],
                ['id' => 's3'],
            ],
        ], $image);

        self::assertSame(['Brew <em>well</em>.', 'P0DT0H5M'], [$howTo->description, $howTo->duration]);
        self::assertEquals([
            new Step('s1', 'Grind', 'Coarse.', new Image('https://example.com/grind.png', 10)),
            new Step('s2', image: new Image('https://example.com/old.png', 10)),
        ], $howTo->steps);
        self::assertSame('', HowTo::ofBlock(['hasDuration' => true], $image)->duration);
        self::assertSame('', HowTo::ofBlock(['minutes' => 5], $image)->duration);
    }
}

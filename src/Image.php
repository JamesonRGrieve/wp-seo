<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

final readonly class Image
{
    public function __construct(public string $url, public int $width = 0, public int $height = 0, public string $type = '') {}
}

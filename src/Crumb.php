<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** One step on the way from the home page to this page. */
final readonly class Crumb
{
    public function __construct(public string $text, public string $url = '') {}
}

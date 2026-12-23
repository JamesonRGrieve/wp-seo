<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

final readonly class Company
{
    /** @param list<string> $links its social profiles */
    public function __construct(public string $name, public Image $logo, public string $otherName = '', public array $links = []) {}
}

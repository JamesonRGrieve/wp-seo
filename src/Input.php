<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** How a field is filled in. */
enum Input
{
    case Line;
    case Lines;
    case Address;
    case Addresses; // one on each line
    case Markup;
    case Switch;
    case Choice;
    case Choices;
}

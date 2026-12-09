<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace TheliaCMS\Theme;

use OpenStudio\CmsBundle\Theme\Place\PlaceWriters;
use Thelia\Core\Hook\Theme\ThemeHookInterface;

/**
 * The one theme hook of the module: every place the writers of the product write is handed to the core, which
 * writes it. A place no writer writes is left to the other modules.
 *
 * Thelia renders a place by asking each hook in turn, and concatenates what they print: this class puts all the
 * fragments of the product at one position of that order.
 */
final readonly class PlacesThemeHook implements ThemeHookInterface
{
    public function __construct(
        private PlaceWriters $places,
    ) {
    }

    public function supports(string $hookName): bool
    {
        return $this->places->writes($hookName);
    }

    public function render(string $hookName, array $parameters): string
    {
        return $this->places->write($hookName, $parameters);
    }
}

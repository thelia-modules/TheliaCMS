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

namespace TheliaCMS\Tests\Fixtures\Legacy2x;

use OpenStudio\CmsBundle\Theme\Place\PlaceWriter;

/**
 * A writer of a place registered by the old tag `thelia_cms.place_writer`.
 */
final readonly class TaggedPlaceWriter implements PlaceWriter
{
    public const string PLACE = 'legacy2x.place';

    public function writes(string $place): bool
    {
        return self::PLACE === $place;
    }

    public function write(string $place, array $parameters): string
    {
        return '<!-- legacy2x -->';
    }
}

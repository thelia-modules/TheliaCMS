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

namespace TheliaCMS\Catalogue;

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Catalogue\OfferedItemTypes;

/**
 * The items of a shop: the four of the core, and the stores while the Dealer module is active.
 */
final readonly class TheliaItemTypes implements OfferedItemTypes
{
    public function all(): array
    {
        return array_filter(
            CatalogueItemType::cases(),
            static fn (CatalogueItemType $type): bool => CatalogueItemType::Dealer !== $type || DealerStores::available(),
        );
    }
}

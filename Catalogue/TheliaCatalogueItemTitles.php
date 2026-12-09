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

use OpenStudio\CmsBundle\Catalogue\CatalogueItemTitles;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;

/**
 * The titles of the items of the shop, read where `CatalogueItems` reads an item: a product, a category, a content, a
 * folder or a store of the dealers.
 */
final readonly class TheliaCatalogueItemTitles implements CatalogueItemTitles
{
    public function __construct(private CatalogueItems $items)
    {
    }

    public function titleOf(CatalogueItemType $type, int $id, string $locale): ?string
    {
        return $this->items->find($type, $id, $locale)?->title;
    }
}

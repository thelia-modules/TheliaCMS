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

namespace TheliaCMS\Tests\Integration\Catalogue;

use OpenStudio\CmsBundle\Catalogue\CatalogueItemKeys;
use OpenStudio\CmsBundle\Tests\Contract\Catalogue\CatalogueItemKeysContract;
use TheliaCMS\Catalogue\TheliaCatalogueItemKeys;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The keys of the items of a shop. The ones that name an item are played by the round trips of the export.
 */
final class CatalogueItemKeysTest extends CmsIntegrationTestCase
{
    use CatalogueItemKeysContract;

    protected function catalogueItemKeys(): CatalogueItemKeys
    {
        return $this->getService(TheliaCatalogueItemKeys::class);
    }
}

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

use OpenStudio\CmsBundle\Catalogue\CatalogueItemTitles;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Tests\Contract\Catalogue\CatalogueItemTitlesContract;
use OpenStudio\CmsBundle\Tests\Contract\Catalogue\CatalogueItemTitlesOfAShopContract;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Catalogue\TheliaCatalogueItemTitles;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The names the page drawers give the items of the shop, on the tables of the shop: a product, a category, a content, a
 * folder, a store of the dealers.
 */
final class TheliaCatalogueItemTitlesTest extends CmsIntegrationTestCase
{
    use CatalogueItemTitlesContract;
    use CatalogueItemTitlesOfAShopContract;

    private FixtureFactory $factory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->factory = new FixtureFactory($this->getPropelConnection());
    }

    protected function titles(): CatalogueItemTitles
    {
        return $this->getService(TheliaCatalogueItemTitles::class);
    }

    protected function typesOfTheShop(): array
    {
        return [CatalogueItemType::Product, CatalogueItemType::Category, CatalogueItemType::Content, CatalogueItemType::Folder];
    }

    protected function itemCalled(CatalogueItemType $type, array $titles): int
    {
        $first = array_key_first($titles);
        $item = match ($type) {
            CatalogueItemType::Product => $this->factory->product($this->factory->category(), $this->factory->taxRule(), $this->factory->currency(), ['title' => $titles[$first], 'locale' => $first]),
            CatalogueItemType::Category => $this->factory->category(),
            CatalogueItemType::Content => $this->factory->content($this->factory->folder(), ['title' => $titles[$first], 'locale' => $first, 'visible' => 0]),
            CatalogueItemType::Folder => $this->factory->folder(0, ['title' => $titles[$first], 'locale' => $first]),
            CatalogueItemType::Dealer => throw new \LogicException('The store of the Dealer module is read by DealerStoreContentTest: this repository does not require the module.'),
        };

        foreach ($titles as $locale => $title) {
            $item->setLocale($locale)->setTitle($title);
        }

        $item->save($this->getPropelConnection());

        return (int) $item->getId();
    }
}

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

use OpenStudio\CmsBundle\Catalogue\CatalogueRecords;
use OpenStudio\CmsBundle\Tests\Contract\Catalogue\CatalogueRecordsContract;
use Thelia\Test\FixtureFactory;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Catalogue\TheliaCatalogueRecords;
use TheliaCMS\Tests\Integration\CountsStatements;

/**
 * The products, categories and folders of the shop, read through the models of the core of Thelia.
 */
final class TheliaCatalogueRecordsTest extends IntegrationTestCase
{
    use CatalogueRecordsContract;
    use CountsStatements;

    protected function catalogueRecords(): CatalogueRecords
    {
        return new TheliaCatalogueRecords();
    }

    public function testNoIdAsksNoStatementAndSeveralAreOneStatementOfTheKind(): void
    {
        $records = $this->catalogueRecords();

        self::assertSame(0, $this->statementsFor(static fn () => $records->existing(CatalogueRecords::PRODUCT, [])));
        self::assertSame(0, $this->statementsFor(static fn () => $records->existing('gadget', [1, 2])));

        foreach ([CatalogueRecords::PRODUCT, CatalogueRecords::CATEGORY, CatalogueRecords::FOLDER] as $kind) {
            self::assertSame(1, $this->statementsFor(static fn () => $records->existing($kind, [1, 2, 987654])), $kind);
        }
    }

    public function testTheRecordsOfAKindAreFoundByTheirIdInAscendingOrderAndTheKindsDoNotMix(): void
    {
        $fixtures = new FixtureFactory($this->getPropelConnection());
        $firstCategory = $fixtures->category();
        $firstProduct = $fixtures->product($firstCategory, $fixtures->taxRule(), $fixtures->currency());
        $secondProduct = $fixtures->product($firstCategory, $fixtures->taxRule(), $fixtures->currency());
        $secondCategory = $fixtures->category();
        $firstFolder = $fixtures->folder();
        $secondFolder = $fixtures->folder();

        // The tables count on their own: put the last category above every product, the last folder above every
        // category, so that an id of one kind is surely no id of the kind below it.
        while ($secondCategory->getId() <= $secondProduct->getId()) {
            $secondCategory = $fixtures->category();
        }

        while ($secondFolder->getId() <= $secondCategory->getId()) {
            $secondFolder = $fixtures->folder();
        }

        $missing = 987654;
        $records = $this->catalogueRecords();

        $products = [(int) $firstProduct->getId(), (int) $secondProduct->getId()];
        $categories = [(int) $firstCategory->getId(), (int) $secondCategory->getId()];
        $folders = [(int) $firstFolder->getId(), (int) $secondFolder->getId()];

        self::assertSame($products, $records->existing(CatalogueRecords::PRODUCT, [$products[1], $missing, $products[0]]));
        self::assertSame($categories, $records->existing(CatalogueRecords::CATEGORY, [$categories[1], $missing, $categories[0]]));
        self::assertSame($folders, $records->existing(CatalogueRecords::FOLDER, [$folders[1], $missing, $folders[0]]));
        self::assertSame([$products[0]], $records->existing(CatalogueRecords::PRODUCT, [$products[0], $products[0]]));
        self::assertSame([], $records->existing(CatalogueRecords::PRODUCT, [$missing]));
        self::assertSame([], $records->existing(CatalogueRecords::PRODUCT, [$categories[1], $folders[1]]), 'A category or a folder is no product.');
        self::assertSame([], $records->existing('gadget', [...$products, ...$categories, ...$folders]), 'A kind nobody knows asks no table.');
        self::assertSame([], $records->existing(CatalogueRecords::CATEGORY, [$folders[1]]), 'A folder is no category.');
    }
}

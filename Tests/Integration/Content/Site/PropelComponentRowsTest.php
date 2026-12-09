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

namespace TheliaCMS\Tests\Integration\Content\Site;

use OpenStudio\CmsBundle\Content\Site\Storage\ComponentRows;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerValues;
use OpenStudio\CmsBundle\Tests\Contract\Content\ComponentRowsContract;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Content\Site\PropelComponentRows;
use TheliaCMS\Generation\PropelGenerationLedger;

/**
 * The components on Thelia: rows of `cms_component` through the Propel model
 * of the module, the key of `generation_id` to `cms_page_generation` held by
 * the database. Without the instance pool, so that a read reads the table.
 */
final class PropelComponentRowsTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use ComponentRowsContract;

    protected function setUp(): void
    {
        parent::setUp();

        Propel::disableInstancePooling();
    }

    protected function tearDown(): void
    {
        Propel::enableInstancePooling();

        parent::tearDown();
    }

    protected function componentRows(): ComponentRows
    {
        return new PropelComponentRows();
    }

    protected function aGeneration(): int
    {
        return (new PropelGenerationLedger())->add(new LedgerValues('page', 1, 'fr_FR', 'brief', 'done'));
    }

    protected function dropGeneration(int $id): void
    {
        Propel::getConnection('TheliaMain')->prepare('DELETE FROM cms_page_generation WHERE id = ?')->execute([$id]);
    }

    protected function storedComponentDates(int $id): array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT created_at, updated_at FROM cms_component WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch(\PDO::FETCH_NUM);
        self::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }
}

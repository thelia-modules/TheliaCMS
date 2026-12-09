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

namespace TheliaCMS\Tests\Integration\Script;

use OpenStudio\CmsBundle\Script\Storage\ScriptRows;
use OpenStudio\CmsBundle\Tests\Contract\Script\ScriptRowsContract;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Script\PropelScriptRows;

/**
 * The snippets on Thelia: rows of `cms_script` through the Propel model of the
 * module. Without the instance pool, so that a read reads the table.
 */
final class PropelScriptRowsTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use ScriptRowsContract;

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

    protected function scriptRows(): ScriptRows
    {
        return new PropelScriptRows();
    }

    protected function storedScriptDates(int $id): array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT created_at, updated_at FROM cms_script WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch(\PDO::FETCH_NUM);
        self::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }
}

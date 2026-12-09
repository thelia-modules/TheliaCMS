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

namespace TheliaCMS\Tests\Integration\Media;

use OpenStudio\CmsBundle\Media\Icon\IconNameRows;
use OpenStudio\CmsBundle\Tests\Contract\Media\IconNameRowsContract;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Media\Icon\PropelIconNameRows;

/**
 * The icon names on Thelia: rows of `cms_icon` through the Propel models of
 * the module. Without the instance pool, so that a read reads the table.
 */
final class PropelIconNameRowsTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use IconNameRowsContract;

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

    protected function iconNames(): IconNameRows
    {
        return new PropelIconNameRows();
    }

    protected function storedIconDates(int $imageId): array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT created_at, updated_at FROM cms_icon WHERE image_id = ?');
        $statement->execute([$imageId]);
        $row = $statement->fetch(\PDO::FETCH_NUM);
        self::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }
}

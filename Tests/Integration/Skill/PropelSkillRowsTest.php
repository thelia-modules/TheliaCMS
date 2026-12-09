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

namespace TheliaCMS\Tests\Integration\Skill;

use OpenStudio\CmsBundle\Skill\Storage\SkillRows;
use OpenStudio\CmsBundle\Tests\Contract\Skill\SkillRowsContract;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Skill\PropelSkillRows;

/**
 * The skills on Thelia: rows of `cms_skill` through the Propel model of the
 * module. Without the instance pool, so that a read reads the table.
 */
final class PropelSkillRowsTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use SkillRowsContract;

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

    protected function skillRows(): SkillRows
    {
        return new PropelSkillRows();
    }

    protected function storedSkillDates(string $code): array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT created_at, updated_at FROM cms_skill WHERE code = ?');
        $statement->execute([$code]);
        $row = $statement->fetch(\PDO::FETCH_NUM);
        self::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }
}

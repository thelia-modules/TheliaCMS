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

namespace TheliaCMS\Tests\Integration\Content;

use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\Storage\ContentStepRows;
use OpenStudio\CmsBundle\Tests\Contract\Content\ContentStepRowsContract;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Content\Editing\PropelContentStepRows;

/**
 * The steps of Undo on Thelia, through the Propel model of `cms_content_step`.
 *
 * Without the instance pool of Propel: a read would otherwise give back the object written, whatever the
 * table holds.
 */
final class PropelContentStepRowsTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use ContentStepRowsContract;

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

    protected function stepRows(): ContentStepRows
    {
        return new PropelContentStepRows();
    }

    protected function storedStepDates(int $id): array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT created_at, updated_at FROM cms_content_step WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch(\PDO::FETCH_NUM);
        self::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }

    protected function storedStepCount(ContentKey $key): int
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT COUNT(*) FROM cms_content_step WHERE content_kind = ? AND content_id = ? AND locale = ?');
        $statement->execute([$key->kind, $key->id, $key->locale]);

        return (int) $statement->fetchColumn();
    }
}

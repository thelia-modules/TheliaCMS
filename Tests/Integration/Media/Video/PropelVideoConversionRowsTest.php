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

namespace TheliaCMS\Tests\Integration\Media\Video;

use OpenStudio\CmsBundle\Media\Video\VideoConversionRows;
use OpenStudio\CmsBundle\Tests\Contract\Media\VideoConversionRowsContract;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Media\Video\PropelVideoConversionRows;

/**
 * The conversions of the videos on Thelia: rows of `cms_video_conversion`
 * through the Propel models of the module. Without the instance pool, so that
 * a read reads the table.
 */
final class PropelVideoConversionRowsTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use VideoConversionRowsContract;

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

    protected function conversions(): VideoConversionRows
    {
        return new PropelVideoConversionRows();
    }

    protected function storedConversionDates(int $conversionId): array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT created_at, updated_at FROM cms_video_conversion WHERE id = ?');
        $statement->execute([$conversionId]);
        $row = $statement->fetch(\PDO::FETCH_NUM);
        self::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }
}

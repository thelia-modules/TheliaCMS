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

namespace TheliaCMS\Tests\Integration\ImportExport;

use OpenStudio\CmsBundle\ImportExport\Storage\ImportedMediaRows;
use OpenStudio\CmsBundle\Tests\Contract\ImportExport\ImportedMediaRowsContract;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\ImportExport\PropelImportedMediaRows;

/**
 * Without the instance pool, so that a read reads the table.
 */
final class PropelImportedMediaRowsTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use ImportedMediaRowsContract;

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

    protected function importedMedia(): ImportedMediaRows
    {
        return new PropelImportedMediaRows();
    }

    protected function storedImportedMedia(string $sha256): array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT image_id, created_at, updated_at FROM cms_imported_media WHERE sha256 = ?');
        $statement->execute([$sha256]);

        return array_map(static fn (array $row): array => [(int) $row[0], (string) $row[1], (string) $row[2]], $statement->fetchAll(\PDO::FETCH_NUM));
    }
}

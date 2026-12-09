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

use OpenStudio\CmsBundle\Catalogue\Storage\ItemRevisionRows;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Tests\Contract\Catalogue\ItemRevisionRowsContract;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Catalogue\PropelItemRevisionRows;

/**
 * The versions of the catalogue items on Thelia, through the Propel model of `cms_item_revision`.
 *
 * Without the instance pool of Propel: a read would otherwise give back the object written, whatever the
 * table holds.
 */
final class PropelItemRevisionRowsTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use ItemRevisionRowsContract;

    private int $lastItem = 900000;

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

    /** A site stores four-byte characters as they are: this model has no guard that spells them out. */
    public function testFourByteCharactersAreStoredAsTheyAre(): void
    {
        $item = $this->anItem();
        $this->revisionRows()->add(new ContentKey('product', $item, 'fr_FR'), new ContentSnapshot("{\"t\":\"\u{1F4F7}\"}", null, null), null, null);

        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT document FROM cms_item_revision WHERE item_id = ?');
        $statement->execute([$item]);

        self::assertSame("{\"t\":\"\u{1F4F7}\"}", $statement->fetchColumn());
    }

    protected function revisionRows(): ItemRevisionRows
    {
        return new PropelItemRevisionRows();
    }

    protected function anItem(): int
    {
        return ++$this->lastItem;
    }

    protected function storedRevisionDates(int $id): array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT created_at, updated_at FROM cms_item_revision WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch(\PDO::FETCH_NUM);
        self::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }

    protected function storedRevisionAuthor(int $id): ?int
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT created_by FROM cms_item_revision WHERE id = ?');
        $statement->execute([$id]);
        $value = $statement->fetchColumn();

        return null === $value || false === $value ? null : (int) $value;
    }
}

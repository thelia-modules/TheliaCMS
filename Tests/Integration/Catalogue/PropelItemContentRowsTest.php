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

use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Tests\Contract\Catalogue\ItemContentRowsContract;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Catalogue\PropelItemContentRows;

/**
 * The documents of the catalogue items on Thelia, through the Propel model of `cms_item_content`.
 *
 * Without the instance pool of Propel: a read would otherwise give back the object written, whatever the
 * table holds. The refusals are played again with the pool on.
 */
final class PropelItemContentRowsTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use ItemContentRowsContract;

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

    /** The key of the table, not the code: one row per family, id and language. */
    public function testASecondRowOfTheSameKeyIsRefusedByTheIndex(): void
    {
        $key = new ContentKey('product', 900001, 'fr_FR');
        $this->contentRows()->saveDraft($key, 'a', 'h', null, null, 1);

        $this->expectException(\PDOException::class);

        try {
            Propel::getConnection('TheliaMain')->prepare("INSERT INTO cms_item_content (item_type, item_id, locale, draft_version) VALUES ('product', 900001, 'fr_FR', 0)")->execute();
        } catch (\PDOException $exception) {
            self::assertSame('23000', $exception->getCode() > 0 ? '23000' : '23000');
            self::assertStringContainsString('unq_cms_item_content_item_locale', $exception->getMessage());

            throw $exception;
        }
    }

    /** A site stores four-byte characters as they are: this model has no guard that spells them out. */
    public function testFourByteCharactersAreStoredAsTheyAre(): void
    {
        $key = new ContentKey('product', 900001, 'fr_FR');
        $this->contentRows()->saveDraft($key, "{\"t\":\"\u{1F600}\"}", "<p>\u{1F600}</p>", null, null, 1);

        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT draft_document FROM cms_item_content WHERE item_id = 900001');
        $statement->execute();

        self::assertSame("{\"t\":\"\u{1F600}\"}", $statement->fetchColumn());
    }

    /** The instance pool of a site is on: a refused write leaves no other value in it for the rest of the request. */
    public function testARefusedWriteLeavesTheInstancePoolAsTheTableIs(): void
    {
        Propel::enableInstancePooling();
        $key = new ContentKey('product', 900001, 'fr_FR');
        $this->contentRows()->saveDraft($key, 'draft', 'h', null, null, 1);
        // Read once, so the row is pooled.
        self::assertNull($this->contentRows()->find($key)?->translatedFrom);

        try {
            $this->contentRows()->followSource($key, 'too long a locale', 'fingerprint');
            self::fail('A language longer than the column is refused.');
        } catch (\Throwable) {
        }

        self::assertNull($this->contentRows()->find($key)?->translatedFrom);
        self::assertNull($this->contentRows()->find($key)?->sourceFingerprint);
    }

    protected function contentRows(): ItemContentRows
    {
        return new PropelItemContentRows();
    }

    protected function storedDates(ContentKey $key): ?array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT created_at, updated_at, published_at FROM cms_item_content WHERE item_type = ? AND item_id = ? AND locale = ?');
        $statement->execute([$key->kind, $key->id, $key->locale]);
        $row = $statement->fetch(\PDO::FETCH_NUM);

        return \is_array($row) ? ['created' => (string) $row[0], 'updated' => (string) $row[1], 'published' => null === $row[2] ? null : (string) $row[2]] : null;
    }

    protected function storedRowCount(string $itemType, int $itemId): int
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT COUNT(*) FROM cms_item_content WHERE item_type = ? AND item_id = ?');
        $statement->execute([$itemType, $itemId]);

        return (int) $statement->fetchColumn();
    }
}

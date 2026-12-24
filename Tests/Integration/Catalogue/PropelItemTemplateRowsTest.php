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

use OpenStudio\CmsBundle\Catalogue\Storage\ItemTemplateRows;
use OpenStudio\CmsBundle\Tests\Contract\Catalogue\ItemTemplateRowsContract;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Catalogue\PropelItemTemplateRows;

/**
 * The page template of each catalogue item on Thelia, through the Propel model of `cms_item_template`.
 *
 * Without the instance pool of Propel: a read would otherwise give back the object written, whatever the table holds.
 */
final class PropelItemTemplateRowsTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use ItemTemplateRowsContract;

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

    /** One template per item is kept by the table, not by the code alone. */
    public function testASecondRowOfTheSameItemIsRefusedByTheIndex(): void
    {
        $this->templateRows()->assign('product', 900001, 'recipe');

        $this->expectException(\PDOException::class);
        $this->expectExceptionMessage('unq_cms_item_template_item');

        Propel::getConnection('TheliaMain')->prepare("INSERT INTO cms_item_template (item_type, item_id, page_type) VALUES ('product', 900001, 'landing')")->execute();
    }

    public function testTheValuesKeptByLanguageGoWithTheLinkAndStayWhenTheTemplateChanges(): void
    {
        $this->templateRows()->assign('product', 900001, 'recipe');
        $connection = Propel::getConnection('TheliaMain');
        $connection->prepare("UPDATE cms_item_template SET draft_fields = '{\"serves\":4}' WHERE item_id = 900001")->execute();
        $connection->prepare("INSERT INTO cms_item_template_i18n (id, locale, draft_translated_fields) SELECT id, 'fr_FR', '{\"origin\":\"Isère\"}' FROM cms_item_template WHERE item_id = 900001")->execute();

        $this->templateRows()->assign('product', 900001, 'landing');

        self::assertSame(['{"serves":4}', '{"origin":"Isère"}'], $this->values());

        $this->templateRows()->removeOfItem('product', 900001);

        $statement = $connection->prepare('SELECT COUNT(*) FROM cms_item_template_i18n LEFT JOIN cms_item_template USING (id) WHERE cms_item_template.id IS NULL');
        $statement->execute();
        self::assertSame(0, (int) $statement->fetchColumn());
        self::assertNull($this->values());
    }

    protected function templateRows(): ItemTemplateRows
    {
        return new PropelItemTemplateRows();
    }

    protected function storedLinkDates(string $itemType, int $itemId): ?array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT created_at, updated_at FROM cms_item_template WHERE item_type = ? AND item_id = ?');
        $statement->execute([$itemType, $itemId]);
        $row = $statement->fetch(\PDO::FETCH_NUM);

        return \is_array($row) ? [(string) $row[0], (string) $row[1]] : null;
    }

    /**
     * @return array{?string, ?string}|null
     */
    private function values(): ?array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT draft_fields, draft_translated_fields FROM cms_item_template INNER JOIN cms_item_template_i18n USING (id) WHERE item_id = 900001');
        $statement->execute();
        $row = $statement->fetch(\PDO::FETCH_NUM);

        return \is_array($row) ? $row : null;
    }
}

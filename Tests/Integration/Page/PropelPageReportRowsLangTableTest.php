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

namespace TheliaCMS\Tests\Integration\Page;

use Propel\Runtime\Map\TableMap;
use Propel\Runtime\Propel;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageI18n;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Page\PropelPageReportRows;

/**
 * A site come from Thelia 2 can keep `lang` in utf8mb3: the language tried first is compared with a column in utf8mb4.
 *
 * The table is converted for real, never a TEMPORARY copy: the statement reads `lang` several times (the common table
 * expression is expanded once per use), and MySQL refuses to open a temporary table twice in one statement (error 1137,
 * "Can't reopen table"; MariaDB allows it). A conversion is DDL, which commits, so the case runs outside the transaction
 * of the suite, puts the table back as it found it and removes the pages it wrote.
 */
final class PropelPageReportRowsLangTableTest extends IntegrationTestCase
{
    protected bool $useTransaction = false;

    /** @var list<int> */
    private array $pages = [];

    private ?string $collation = null;

    protected function setUp(): void
    {
        parent::setUp();

        Propel::disableInstancePooling();
    }

    protected function tearDown(): void
    {
        $connection = Propel::getConnection('TheliaMain');

        if (null !== $this->collation) {
            $connection->exec(\sprintf('ALTER TABLE lang CONVERT TO CHARACTER SET utf8mb4 COLLATE %s', $this->collation));
            $this->collation = null;
        }

        if ([] !== $this->pages) {
            CmsPageQuery::create()->filterById($this->pages)->delete();
        }

        $this->pages = [];
        Propel::enableInstancePooling();

        parent::tearDown();
    }

    public function testThePickablePagesAreReadWithALangTableKeptInUtf8mb3(): void
    {
        $mark = 'Mb3'.bin2hex(random_bytes(3));
        $root = $this->storePage();
        $other = $this->storePage($root);
        $this->storeTexts($root, 'zz_ZZ', ['title' => $mark]);
        $this->storeTexts($other, 'es_ES', ['title' => 'Solo español']);

        $connection = Propel::getConnection('TheliaMain');
        $statement = $connection->prepare("SELECT TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lang'");
        $statement->execute();
        $this->collation = (string) $statement->fetchColumn();
        self::assertStringStartsWith('utf8mb4', $this->collation, 'The table is in utf8mb4 before the case.');

        $connection->exec('ALTER TABLE lang CONVERT TO CHARACTER SET utf8mb3 COLLATE utf8mb3_unicode_ci');

        $rows = new PropelPageReportRows();

        self::assertSame([$root, $other], array_map(static fn ($item): int => $item->id, $rows->pickable($mark, 'zz_ZZ', [], 20)));
        self::assertSame('Solo español [es] ('.$mark.')', $rows->pickablePage($other, 'zz_ZZ')?->name);
    }

    private function storePage(int $parent = 0): int
    {
        $page = new CmsPage();
        $page->fromArray(['parent' => $parent], TableMap::TYPE_FIELDNAME);
        $page->save();
        $this->pages[] = (int) $page->getId();

        return (int) $page->getId();
    }

    /**
     * @param array<string, string> $columns
     */
    private function storeTexts(int $pageId, string $locale, array $columns): void
    {
        $texts = new CmsPageI18n();
        $texts->fromArray(['id' => $pageId, 'locale' => $locale] + $columns, TableMap::TYPE_FIELDNAME);
        $texts->save();
    }
}

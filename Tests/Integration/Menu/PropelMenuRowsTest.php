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

namespace TheliaCMS\Tests\Integration\Menu;

use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Tests\Contract\Menu\MenuRowsContract;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Menu\PropelMenuRows;
use TheliaCMS\Tests\Integration\CountsStatements;

/**
 * The menus on Thelia: rows of `cms_menu`, `cms_menu_i18n`, `cms_menu_item` and
 * `cms_menu_item_i18n` through the Propel models of the module. Without the
 * instance pool, so that a read reads the table.
 */
final class PropelMenuRowsTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use CountsStatements;
    use MenuRowsContract;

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

    public function testNoIdAsksNoStatementAndSeveralAreOneStatement(): void
    {
        $menu = $this->menuRows()->addMenu($this->aCode(), '', true);

        self::assertSame(0, $this->statementsFor(fn () => $this->menuRows()->existingIds([])));
        self::assertSame(1, $this->statementsFor(fn () => $this->menuRows()->existingIds([$menu, 987654, $menu + 1])));
    }

    protected function menuRows(): MenuRows
    {
        return new PropelMenuRows();
    }

    protected function storedMenuDates(int $menuId): array
    {
        return $this->row('SELECT created_at, updated_at FROM cms_menu WHERE id = ?', $menuId);
    }

    protected function storedEntryDates(int $entryId): array
    {
        return $this->row('SELECT created_at, updated_at FROM cms_menu_item WHERE id = ?', $entryId);
    }

    protected function storedTitleRows(int $menuId): int
    {
        return $this->rowCount('SELECT COUNT(*) FROM cms_menu_i18n WHERE id = ?', $menuId);
    }

    protected function storedLabelRows(int $entryId): int
    {
        return $this->rowCount('SELECT COUNT(*) FROM cms_menu_item_i18n WHERE id = ?', $entryId);
    }

    /**
     * @return array{string, string}
     */
    private function row(string $sql, int $id): array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare($sql);
        $statement->execute([$id]);
        $row = $statement->fetch(\PDO::FETCH_NUM);
        self::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }

    private function rowCount(string $sql, int $id): int
    {
        $statement = Propel::getConnection('TheliaMain')->prepare($sql);
        $statement->execute([$id]);

        return (int) $statement->fetchColumn();
    }

    /** The instance pool of a site is on: a refused change leaves no other code nor title in it for the rest of the request. */
    public function testARefusedChangeLeavesTheInstancePoolAsTheTableIs(): void
    {
        Propel::enableInstancePooling();

        $this->testChangingAMenuToTheCodeAnotherMenuHoldsInItsLanguageIsRefused();
        $this->testRenamingTheDetachedMenusToACodeTheirLanguageHoldsIsRefused();
    }
}

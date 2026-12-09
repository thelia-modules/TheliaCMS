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

use OpenStudio\CmsBundle\Menu\MenuTargetType;
use OpenStudio\CmsBundle\Page\PageInvalidator;
use TheliaCMS\Model\CmsMenu;
use TheliaCMS\Model\CmsMenuItem;
use TheliaCMS\Model\CmsMenuQuery;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Integration\CountsStatements;

/**
 * What emptying the caches after a change costs the database, counted on the code of `main` before the invalidator
 * moved to the core and kept: the walk down the tree is one statement per level (the last finds nobody), the menu
 * check one statement, and a call that only drops caches touches no row.
 */
final class PageInvalidatorCostTest extends CmsIntegrationTestCase
{
    use CountsStatements;

    public function testAPresenceChangeReadsOneStatementPerLevelOfTheTreeAndOneForTheMenus(): void
    {
        $root = $this->createPage('Root');
        $child = $this->createPage('Child', parent: (int) $root->getId());
        $this->createPage('Grandchild', parent: (int) $child->getId());
        $invalidator = $this->getService(PageInvalidator::class);

        $statements = $this->statementsFor(static fn () => $invalidator->presenceChanged((int) $root->getId()));

        // Three levels below the root are read until one finds nobody, then the menus.
        self::assertSame(4, $statements);
    }

    public function testAPresenceChangeOfALeafReadsTheOneLevelThatFindsNobody(): void
    {
        $leaf = $this->createPage('Leaf');
        $invalidator = $this->getService(PageInvalidator::class);

        $statements = $this->statementsFor(static fn () => $invalidator->presenceChanged((int) $leaf->getId()));

        self::assertSame(2, $statements);
    }

    public function testAMenuLinkToTheChangedPageCostsNothingMore(): void
    {
        $root = $this->createPage('Root');
        $this->createPage('Child', parent: (int) $root->getId());
        $menu = CmsMenuQuery::findShared('footer');
        self::assertInstanceOf(CmsMenu::class, $menu);
        (new CmsMenuItem())->setMenuId($menu->getId())->setParent(0)->setPosition(1)->setTargetType(MenuTargetType::Page->value)->setTargetId((int) $root->getId())->save();
        $invalidator = $this->getService(PageInvalidator::class);

        $statements = $this->statementsFor(static fn () => $invalidator->presenceChanged((int) $root->getId()));

        self::assertSame(3, $statements);
    }

    public function testAContentChangeReadsNothing(): void
    {
        $page = $this->createPage('Page');
        $invalidator = $this->getService(PageInvalidator::class);

        self::assertSame(0, $this->statementsFor(static fn () => $invalidator->contentChanged((int) $page->getId())));
        self::assertSame(0, $this->statementsFor(static fn () => $invalidator->listsChanged()));
    }
}

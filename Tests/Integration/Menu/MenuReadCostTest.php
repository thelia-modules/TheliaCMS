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

use OpenStudio\CmsBundle\Menu\CmsMenuProvider;
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Menu\MenuTargetResolver;
use OpenStudio\CmsBundle\Menu\Storage\StoredMenuEntry;
use Thelia\Model\Map\CategoryI18nTableMap;
use Thelia\Model\Map\CategoryTableMap;
use Thelia\Model\Map\ContentI18nTableMap;
use Thelia\Model\Map\ContentTableMap;
use Thelia\Model\Map\FolderI18nTableMap;
use Thelia\Model\Map\FolderTableMap;
use Thelia\Model\Map\ProductI18nTableMap;
use Thelia\Model\Map\ProductTableMap;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Menu\PropelMenuRows;
use TheliaCMS\Model\CmsMenu;
use TheliaCMS\Model\CmsMenuItem;
use TheliaCMS\Model\CmsMenuQuery;
use TheliaCMS\Model\Map\CmsPageI18nTableMap;
use TheliaCMS\Model\Map\CmsPageTableMap;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Integration\CountsStatements;

/**
 * What reading the footer menu costs, entry kind by entry kind and whole, on a
 * cold request: the figures of `main` before the menu moved to the core are
 * the ceiling (`MENU_COUNTS_OUT=<file>` writes the figures instead).
 */
final class MenuReadCostTest extends CmsIntegrationTestCase
{
    use CountsStatements;

    /** Measured on main (`menu-counts-5f1-main.out`). */
    private const array CEILING = [
        'page' => 9,
        'content' => 3,
        'folder' => 3,
        'category' => 3,
        'product' => 3,
        'missing category' => 1,
        'address' => 0,
        'heading' => 0,
        'whole menu' => 23,
    ];

    private const array MAPS = [
        CmsPageTableMap::class, CmsPageI18nTableMap::class,
        ContentTableMap::class, ContentI18nTableMap::class,
        FolderTableMap::class, FolderI18nTableMap::class,
        CategoryTableMap::class, CategoryI18nTableMap::class,
        ProductTableMap::class, ProductI18nTableMap::class,
    ];

    public function testReadingTheMenuCostsNoMoreThanItDidOnMain(): void
    {
        $factory = new FixtureFactory($this->getPropelConnection());
        $menu = CmsMenuQuery::findShared('footer');
        self::assertInstanceOf(CmsMenu::class, $menu);

        $page = $this->createPage('Livraison');
        $folder = $factory->folder();
        $content = $factory->content($folder);
        $category = $factory->category();
        $product = $factory->product($category, $factory->taxRule(), $factory->currency());

        $entries = [
            'page' => $this->entry($menu, 'page', (int) $page->getId()),
            'content' => $this->entry($menu, 'content', (int) $content->getId()),
            'folder' => $this->entry($menu, 'folder', (int) $folder->getId()),
            'category' => $this->entry($menu, 'category', (int) $category->getId()),
            'product' => $this->entry($menu, 'product', (int) $product->getId()),
            'missing category' => $this->entry($menu, 'category', 999999999),
            'address' => $this->entry($menu, 'url', 0, 'https://example.com/a'),
            'heading' => $this->entry($menu, 'none', 0),
        ];

        $resolver = $this->getService(MenuTargetResolver::class);
        $counts = [];

        foreach ($entries as $name => $entry) {
            $this->forgetWhatWasRead(self::MAPS);
            $counts[$name] = $this->statementsFor(fn () => $resolver->resolve($entry, $this->locale()));
        }

        $this->getService(MenuCache::class)->invalidate();
        $this->forgetWhatWasRead(self::MAPS);
        $counts['whole menu'] = $this->statementsFor(fn () => $this->getService(CmsMenuProvider::class)->menu('footer', $this->locale()));

        $out = getenv('MENU_COUNTS_OUT');

        if (\is_string($out) && '' !== $out) {
            $lines = '';

            foreach ($counts as $name => $count) {
                $lines .= $name.': '.$count."\n";
            }

            file_put_contents($out, $lines);
            self::markTestSkipped('Recorded in '.$out);
        }

        foreach (self::CEILING as $name => $ceiling) {
            self::assertLessThanOrEqual($ceiling, $counts[$name], $name.' costs more than on main');
        }

        self::assertSame(array_keys($counts), array_keys(self::CEILING), 'Every figure of main is held');
    }

    private function entry(CmsMenu $menu, string $type, int $targetId, ?string $url = null): StoredMenuEntry
    {
        $item = (new CmsMenuItem())->setMenuId($menu->getId())->setParent(0)->setPosition(1)->setTargetType($type)->setTargetId($targetId);

        if (null !== $url) {
            $item->setUrl($url);
        }

        $item->save();
        $stored = (new PropelMenuRows())->entry((int) $menu->getId(), (int) $item->getId());
        self::assertNotNull($stored);

        return $stored;
    }
}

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

use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Menu\MenuTargetResolver;
use OpenStudio\CmsBundle\Menu\MenuTargetType;
use OpenStudio\CmsBundle\Menu\ResolvedTarget;
use OpenStudio\CmsBundle\Menu\Storage\MenuEntryValues;
use OpenStudio\CmsBundle\Tests\Contract\Menu\MenuTargetResolverContract;
use Thelia\Model\RewritingUrl;
use Thelia\Model\RewritingUrlQuery;
use TheliaCMS\Menu\PropelMenuRows;
use TheliaCMS\Menu\TheliaCatalogueMenuTargets;
use TheliaCMS\Model\CmsMenu;
use TheliaCMS\Model\CmsMenuItem;
use TheliaCMS\Model\CmsMenuQuery;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * What a menu entry resolves to on Thelia: the rows of the contract over the Propel adapters, and the items of the
 * shop read by the adapter of the catalogue (a folder is not a content, a hidden item has no address read).
 */
final class MenuTargetResolverTest extends CmsIntegrationTestCase
{
    use MenuTargetResolverContract;

    protected function setUp(): void
    {
        parent::setUp();

        $this->getService(MenuCache::class)->invalidate();
    }

    protected function tearDown(): void
    {
        $this->getService(MenuCache::class)->invalidate();

        parent::tearDown();
    }

    protected function aPageInFrench(string $title, bool $visible = true): int
    {
        return (int) $this->createPage($title, 'fr_FR', visible: $visible)->getId();
    }

    protected function putInTheBin(int $pageId): void
    {
        $page = CmsPageQuery::create()->findPk($pageId);
        self::assertNotNull($page);
        $page->setDeletedAt(new \DateTimeImmutable('2026-01-02 10:00:00'))->save();
    }

    protected function resolveEntry(MenuEntryValues $values, array $labels, string $locale): ResolvedTarget
    {
        $menu = CmsMenuQuery::findShared('footer');
        self::assertInstanceOf(CmsMenu::class, $menu);
        $item = (new CmsMenuItem())
            ->setMenuId($menu->getId())
            ->setParent($values->parent)
            ->setPosition($values->position)
            ->setTargetType($values->targetType)
            ->setTargetId((int) $values->targetId)
            ->setUrl($values->url);

        foreach ($labels as $labelLocale => $label) {
            $item->setLocale($labelLocale)->setLabel($label);
        }

        $item->save();
        $stored = (new PropelMenuRows())->entry((int) $menu->getId(), (int) $item->getId());
        self::assertNotNull($stored);

        return $this->getService(MenuTargetResolver::class)->resolve($stored, $locale);
    }

    public function testAFolderAndAContentAreEachReadAsTheirOwnKindWithATrimmedTitle(): void
    {
        $factory = $this->createFixtureFactory();
        $folder = $factory->folder();
        $folder->setLocale('fr_FR')->setTitle('  Dossier de presse  ')->save();
        $content = $factory->content($folder);
        $content->setLocale('fr_FR')->setTitle("\tContenu à lire ")->save();
        $this->address('folder', (int) $folder->getId(), 'dossier-de-presse');
        $this->address('content', (int) $content->getId(), 'contenu-a-lire');

        $asFolder = $this->resolveEntry(new MenuEntryValues(0, 1, 'folder', (int) $folder->getId()), [], 'fr_FR');
        $asContent = $this->resolveEntry(new MenuEntryValues(0, 2, 'content', (int) $content->getId()), [], 'fr_FR');

        self::assertSame('Dossier de presse', $asFolder->label);
        self::assertStringEndsWith('/dossier-de-presse', (string) $asFolder->url);
        self::assertSame('Contenu à lire', $asContent->label);
        self::assertStringEndsWith('/contenu-a-lire', (string) $asContent->url);
    }

    public function testTheAdapterAnswersOnlyTheFourKindsOfTheShopAndReadsNoAddressOfAHiddenItem(): void
    {
        $factory = $this->createFixtureFactory();
        $folder = $factory->folder();
        $content = $factory->content($folder);
        $category = $factory->category(['visible' => 0]);
        $category->setLocale('fr_FR')->setTitle('Masquée')->save();
        $this->address('category', (int) $category->getId(), 'masquee');
        $adapter = $this->getService(TheliaCatalogueMenuTargets::class);

        self::assertNull($adapter->find(MenuTargetType::Page, (int) $content->getId(), 'fr_FR'), 'A page is not an item of the shop.');
        self::assertNull($adapter->find(MenuTargetType::Url, (int) $content->getId(), 'fr_FR'));

        $hidden = $adapter->find(MenuTargetType::Category, (int) $category->getId(), 'fr_FR');
        self::assertNotNull($hidden);
        self::assertFalse($hidden->visible);
        self::assertSame('Masquée', $hidden->title);
        self::assertNull($hidden->url, 'The address of an item that is offline is not read.');
    }

    private function address(string $view, int $id, string $url): void
    {
        RewritingUrlQuery::create()->filterByView($view)->filterByViewId((string) $id)->delete();
        (new RewritingUrl())->setUrl($url)->setView($view)->setViewId((string) $id)->setViewLocale('fr_FR')->save();
    }
}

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

use OpenStudio\CmsBundle\Form\Storage\FieldValues;
use OpenStudio\CmsBundle\Form\Storage\FormValues;
use OpenStudio\CmsBundle\ImportExport\SiteExporter;
use OpenStudio\CmsBundle\Menu\Storage\MenuEntryValues;
use TheliaCMS\Form\PropelFormRows;
use TheliaCMS\Menu\PropelMenuRows;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Page\PropelPageContentRows;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The order of the records of the export file, which a round trip depends on: the pages in the order of the tree, the
 * contents of a page by language, the menus shared first then by language, the entries of a menu by parent then
 * position, the forms by id and their fields by position. Each case stores in the reverse of the order it expects.
 */
final class SiteExportOrderTest extends CmsIntegrationTestCase
{
    public function testThePagesComeInTheOrderOfTheTreeAndTheContentsByLanguage(): void
    {
        $a = $this->createPage('Ordre A');
        $b = $this->createPage('Ordre B');
        $underB = $this->createPage('Ordre sous B', parent: (int) $b->getId());
        $underA = $this->createPage('Ordre sous A', parent: (int) $a->getId());
        $a->setPosition(5)->save();
        $b->setPosition(1)->save();
        $underB->setPosition(7)->save();
        $underA->setPosition(9)->save();
        $contents = new PropelPageContentRows();
        // The language of the site last stored: the file still names the languages in the order of the codes.
        $contents->ensure((int) $a->getId(), 'zz_ZZ');
        $contents->ensure((int) $a->getId(), 'aa_AA');

        $file = $this->getService(SiteExporter::class)->export();
        $own = array_map(static fn ($page): string => 'page-'.$page->getId(), [$a, $b, $underB, $underA]);
        $uids = array_values(array_filter(array_column($file['pages'], 'uid'), static fn (string $uid): bool => \in_array($uid, $own, true)));

        self::assertSame(['page-'.$b->getId(), 'page-'.$a->getId(), 'page-'.$underA->getId(), 'page-'.$underB->getId()], $uids);

        $locales = array_keys(array_values(array_filter($file['pages'], static fn (array $page): bool => $page['uid'] === 'page-'.$a->getId()))[0]['contents']);
        $sorted = $locales;
        sort($sorted);

        self::assertContains('aa_AA', $locales);
        self::assertSame($sorted, $locales, 'By language.');
        self::assertSame(1, CmsPageQuery::create()->filterById((int) $a->getId())->count());
    }

    public function testTheMenusComeSharedFirstThenByLanguageAndTheEntriesByParentThenPosition(): void
    {
        $menus = new PropelMenuRows();
        $suffix = bin2hex(random_bytes(3));
        $detached = $menus->addMenu('zz-'.$suffix, 'fr_FR', true);
        $shared = $menus->addMenu('aa-'.$suffix, '', true);
        $top = $menus->addEntry($shared, new MenuEntryValues(0, 2, 'url', url: 'https://a.test'));
        $menus->addEntry($shared, new MenuEntryValues(0, 1, 'url', url: 'https://b.test'));
        $menus->addEntry($shared, new MenuEntryValues($top, 1, 'url', url: 'https://c.test'));

        $file = $this->getService(SiteExporter::class)->export();
        $codes = array_values(array_filter(array_map(static fn (array $menu): string => $menu['code'].'|'.$menu['locale'], $file['menus']), static fn (string $code): bool => str_ends_with(explode('|', $code)[0], $suffix)));
        $ownMenu = array_values(array_filter($file['menus'], static fn (array $menu): bool => 'aa-'.$suffix === $menu['code']))[0];

        self::assertSame(['aa-'.$suffix.'|', 'zz-'.$suffix.'|fr_FR'], $codes, 'Shared first.');
        self::assertSame(['https://b.test', 'https://a.test', 'https://c.test'], array_column($ownMenu['items'], 'url'), 'By parent then position: the child of the second entry comes after the top level.');
        self::assertNotSame($detached, $shared);
    }

    public function testTheFormsComeByIdAndTheirFieldsByPosition(): void
    {
        $forms = new PropelFormRows();
        $suffix = bin2hex(random_bytes(3));
        // The codes sort the other way round than the ids.
        $first = $forms->addForm(new FormValues('zz-'.$suffix));
        $forms->addForm(new FormValues('aa-'.$suffix));
        $forms->addField($first, 2, new FieldValues('text', 'second'));
        $forms->addField($first, 1, new FieldValues('text', 'first'));

        $file = $this->getService(SiteExporter::class)->export();
        $codes = array_values(array_filter(array_column($file['forms'], 'code'), static fn (string $code): bool => str_ends_with($code, $suffix)));
        $own = array_values(array_filter($file['forms'], static fn (array $form): bool => 'zz-'.$suffix === $form['code']))[0];

        self::assertSame(['zz-'.$suffix, 'aa-'.$suffix], $codes);
        self::assertSame(['first', 'second'], array_column($own['fields'], 'name'));
    }

    public function testATitleOrALabelOfSpacesIsNoTranslation(): void
    {
        $page = $this->createPage('Titre', 'fr_FR');
        $page->setLocale('en_US')->setTitle('   ')->save();
        $menus = new PropelMenuRows();
        $menu = $menus->addMenu('spaces-'.bin2hex(random_bytes(3)), '', true);
        $entry = $menus->addEntry($menu, new MenuEntryValues(0, 1, 'url', url: 'https://spaces.test'), ['fr_FR' => '   ', 'en_US' => 'Label']);

        $file = $this->getService(SiteExporter::class)->export();
        $document = array_values(array_filter($file['pages'], static fn (array $document): bool => $document['uid'] === 'page-'.$page->getId()))[0];
        $items = array_values(array_filter($file['menus'], static fn (array $own): bool => $own['code'] === $menus->menu($menu)?->code))[0]['items'];

        self::assertSame(['fr_FR'], array_keys($document['translations']));
        self::assertSame(['en_US'], array_keys($items[0]['translations']));
        self::assertSame('item-'.$entry, $items[0]['uid']);
    }

    /** A content row of a family the CMS does not know (a module's own item type) is left out of the export; a known one goes in. */
    public function testTheContentOfAnItemOfAnUnknownFamilyIsNotExported(): void
    {
        $exporter = $this->getService(SiteExporter::class);
        $before = \count($exporter->export()['catalogue_contents']);

        $connection = \Propel\Runtime\Propel::getConnection();
        $connection->exec("INSERT INTO cms_item_content (item_type, item_id, locale, draft_version) VALUES ('brand', 987001, 'fr_FR', 0), ('content', 987002, 'fr_FR', 0)");

        $after = $exporter->export()['catalogue_contents'];

        self::assertCount($before + 1, $after, 'Only the content of the known family is exported.');
        self::assertSame([], array_values(array_filter($after, static fn (array $item): bool => 'brand' === $item['type'])));
    }

    public function testTheDocumentOfASinglePageCarriesItsContentsByLanguage(): void
    {
        $page = $this->createPage('Seule');
        (new PropelPageContentRows())->ensure((int) $page->getId(), 'aa_AA');
        $stored = (new PropelPageRows())->find((int) $page->getId());
        self::assertNotNull($stored);

        $document = $this->getService(SiteExporter::class)->pageDocument($stored, [$this->locale()]);

        self::assertSame(['aa_AA', $this->locale()], array_keys($document['contents']), 'By language, not in the order the rows were created.');
        self::assertStringContainsString('Seule', (string) $document['contents'][$this->locale()]['published_html']);
        self::assertSame('Seule', $document['translations'][$this->locale()]['title']);
    }
}

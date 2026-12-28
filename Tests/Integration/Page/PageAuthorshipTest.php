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

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Generation\PageHeader;
use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use OpenStudio\CmsBundle\ImportExport\SiteImporter;
use OpenStudio\CmsBundle\Page\Admin\PagePlacement;
use OpenStudio\CmsBundle\Page\Kind\KindContents;
use OpenStudio\CmsBundle\Zone\HeaderZone;
use Symfony\Component\HttpFoundation\RequestStack;
use Thelia\Core\HttpFoundation\Session\Session;
use Thelia\Model\Admin;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageContentQuery;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Integration\Kind\DeclaresTestKinds;
use TheliaCMS\TheliaCMS;

/**
 * Every write of the module that changes a page or its content says who made
 * it (`cms_page.updated_by`), and a creation who created it: the list of
 * pages filters on it. A page is written by one administrator, then changed
 * by another, who must be the one the page names.
 */
final class PageAuthorshipTest extends CmsIntegrationTestCase
{
    use DeclaresTestKinds;

    private Admin $writer;

    private Admin $editor;

    protected function setUp(): void
    {
        parent::setUp();

        $fixtures = new FixtureFactory($this->getPropelConnection());
        $this->writer = $fixtures->admin();
        $this->editor = $fixtures->admin();
        $this->actAs($this->writer);
    }

    protected function tearDown(): void
    {
        $this->session()->clearAdminUser();

        parent::tearDown();
    }

    public function testACreationNamesItsAuthorTwice(): void
    {
        $page = $this->createPage('Tarte aux pommes');

        self::assertSame((int) $this->writer->getId(), $this->createdBy($page));
        self::assertSame((int) $this->writer->getId(), $this->updatedBy($page));
    }

    public function testSavingTheContentSignsThePageWithoutSavingIt(): void
    {
        $page = $this->createPage('Tarte aux poires');
        $this->actAs($this->editor);

        $this->writer()->saveContent((int) $page->getId(), $this->locale(), Document::richText('<h2>Poires</h2>'));

        self::assertSame((int) $this->editor->getId(), $this->updatedBy($page));
        self::assertSame((int) $this->writer->getId(), $this->createdBy($page), 'The creator stays.');
    }

    public function testPublishingAndTakingOfflineSignThePage(): void
    {
        $page = $this->createPage('Tarte aux prunes', published: false);
        $this->actAs($this->editor);
        $this->writer()->publish((int) $page->getId(), $this->locale());

        self::assertSame((int) $this->editor->getId(), $this->updatedBy($page), 'Published.');

        $this->actAs($this->writer);
        $this->writer()->unpublish((int) $page->getId(), $this->locale());

        self::assertSame((int) $this->writer->getId(), $this->updatedBy($page), 'Taken offline.');
    }

    public function testHidingAPageSignsIt(): void
    {
        $page = $this->createPage('Tarte au citron');
        $this->actAs($this->editor);

        $this->writer()->toggleVisibility((int) $page->getId());

        self::assertSame((int) $this->editor->getId(), $this->updatedBy($page));
    }

    public function testMovingAPageSignsThePagesWhosePlaceChangedOnly(): void
    {
        $parent = $this->createPage('Desserts');
        $first = $this->createPage('Clafoutis', parent: (int) $parent->getId());
        $second = $this->createPage('Far breton', parent: (int) $parent->getId());
        $third = $this->createPage('Flan', parent: (int) $parent->getId());

        foreach ([$first, $second, $third] as $position => $page) {
            $page->setPosition($position + 1)->save();
        }

        $this->actAs($this->editor);
        $this->writer()->move((int) $third->getId(), -1);

        self::assertSame((int) $this->editor->getId(), $this->updatedBy($third), 'Moved.');
        self::assertSame((int) $this->editor->getId(), $this->updatedBy($second), 'Moved down by it.');
        self::assertSame((int) $this->writer->getId(), $this->updatedBy($first), 'Left where it was.');
    }

    public function testPlacingAPageSignsThePagesWhosePlaceChanged(): void
    {
        $parent = $this->createPage('Desserts placés');
        $page = $this->createPage('Brioche');
        $left = $this->createPage('Pain');
        $this->actAs($this->editor);

        $this->writer()->place((int) $page->getId(), (int) $parent->getId(), PagePlacement::Inside);

        self::assertSame((int) $this->editor->getId(), $this->updatedBy($page), 'Placed.');
        self::assertSame((int) $this->writer->getId(), $this->updatedBy($left), 'Left where it was.');
    }

    public function testATranslatedHeaderSignsThePageWithTheAdministratorWhoWroteIt(): void
    {
        $page = $this->createPage('Tarte aux coings');
        $this->actAs($this->editor);

        $this->writer()->saveTranslatedHeader((int) $page->getId(), 'xx_XX', new PageHeader('Quince tart'));

        self::assertSame((int) $this->editor->getId(), $this->updatedBy($page));
        self::assertSame((int) $this->writer->getId(), $this->createdBy($page), 'The creation keeps its author.');
    }

    public function testTheBinAndTheRestoreSignTheWholeBranch(): void
    {
        $parent = $this->createPage('Entrées');
        $child = $this->createPage('Velouté', parent: (int) $parent->getId());
        $this->actAs($this->editor);

        $this->writer()->moveToTrash((int) $parent->getId());

        self::assertSame((int) $this->editor->getId(), $this->updatedBy($parent), 'Binned.');
        self::assertSame((int) $this->editor->getId(), $this->updatedBy($child), 'Binned with its parent.');

        $this->actAs($this->writer);
        $this->writer()->restore((int) $parent->getId(), $this->locale());

        self::assertSame((int) $this->writer->getId(), $this->updatedBy($parent), 'Restored.');
        self::assertSame((int) $this->writer->getId(), $this->updatedBy($child), 'Restored with its parent.');
    }

    public function testTheSeoTheFieldsTheBulkVisibilityAndTheTagSignThePages(): void
    {
        $seo = $this->createPage('Page de la référence');
        $fields = $this->createPage('Page des champs');
        $other = $this->createPage('Autre page');
        $tag = (new \TheliaCMS\Page\PropelPageTagRows())->add('Étiquette de signature '.uniqid(), null, null)->id;
        $this->actAs($this->editor);

        $this->writer()->saveSeo((int) $seo->getId(), $this->locale(), ['meta_title' => 'Titre', 'meta_description' => 'Description']);
        $this->writer()->saveFields((int) $fields->getId(), $this->locale(), []);

        self::assertSame((int) $this->editor->getId(), $this->updatedBy($seo), 'The SEO written.');
        self::assertSame((int) $this->editor->getId(), $this->updatedBy($fields), 'The fields written.');

        $this->actAs($this->writer);
        $this->writer()->setVisibility([(int) $seo->getId(), (int) $fields->getId()], false);

        self::assertSame((int) $this->writer->getId(), $this->updatedBy($seo), 'Taken offline.');
        self::assertSame((int) $this->writer->getId(), $this->updatedBy($fields), 'Taken offline.');
        self::assertSame((int) $this->writer->getId(), $this->updatedBy($other), 'Left alone.');

        $this->actAs($this->editor);
        $this->writer()->setTag([(int) $seo->getId()], $tag);

        self::assertSame((int) $this->editor->getId(), $this->updatedBy($seo), 'Tagged.');
        self::assertSame((int) $this->writer->getId(), $this->updatedBy($fields), 'Not tagged.');
    }

    public function testSettingTheHomePageSignsIt(): void
    {
        $page = $this->createPage('Accueil des recettes');
        $formerHome = TheliaCMS::getConfigValue('home_page_id', '0');
        $this->actAs($this->editor);

        try {
            $this->writer()->setAsHome((int) $page->getId());
        } finally {
            TheliaCMS::setConfigValue('home_page_id', (string) $formerHome);
        }

        self::assertSame((int) $this->editor->getId(), $this->updatedBy($page));
    }

    public function testACopyIsCreatedAndChangedByWhoeverCopiedIt(): void
    {
        $page = $this->createPage('Quiche');
        $this->actAs($this->editor);

        $copy = CmsPageQuery::create()->findPk($this->writer()->duplicate((int) $page->getId(), $this->locale(), '(copie)'));

        self::assertSame((int) $this->editor->getId(), $this->createdBy($copy));
        self::assertSame((int) $this->editor->getId(), $this->updatedBy($copy));
        self::assertSame((int) $this->writer->getId(), $this->updatedBy($page), 'The page copied is not changed.');
    }

    public function testRemovingTheAiMarkSignsThePage(): void
    {
        $page = $this->createPage('Gaspacho');
        CmsPageContentQuery::create()->filterByPageId($page->getId())->update(['DraftProvenance' => '{"model":"test"}']);
        $this->actAs($this->editor);

        self::assertTrue($this->writer()->removeProvenance((int) $page->getId(), $this->locale()));
        self::assertSame((int) $this->editor->getId(), $this->updatedBy($page));
    }

    public function testTheHeaderZoneIsCreatedByWhoeverMadeIt(): void
    {
        CmsPageQuery::create()->filterByModel(HeaderZone::MODEL)->delete();
        $this->actAs($this->editor);

        $zone = $this->ensuredZone();

        self::assertSame((int) $this->editor->getId(), $this->createdBy($zone));
        self::assertSame((int) $this->editor->getId(), $this->updatedBy($zone));
    }

    public function testAnImportedPageIsChangedByWhoeverRanTheImport(): void
    {
        $page = $this->createPage('Pot-au-feu');
        $document = $this->exportedPage($page);
        $this->actAs($this->editor);

        $this->getService(SiteImporter::class)->import(SiteDocument::fromArray($document), new ImportOptions(replace: true));

        self::assertSame((int) $this->editor->getId(), $this->updatedBy($page));
    }

    public function testAContentOfAKindIsCreatedByWhoeverMadeIt(): void
    {
        $this->declareTestKinds();

        $content = $this->getService(KindContents::class)->create('test_guide', [$this->locale() => 'Guide signé']);

        self::assertSame([(int) $this->writer->getId(), (int) $this->writer->getId()], [$content->createdBy, $content->updatedBy]);
    }

    public function testBinningRestoringAndAdoptingAContentOfAKindSignTheirAuthor(): void
    {
        $this->declareTestKinds();
        $contents = $this->getService(KindContents::class);
        $id = $contents->create('test_guide', [$this->locale() => 'Guide changé'])->id;
        $this->actAs($this->editor);

        $contents->moveToBin('test_guide', $id);
        self::assertSame((int) $this->editor->getId(), $contents->binned('test_guide')[0]->updatedBy, 'The bin is signed.');

        $this->actAs($this->writer);
        $restored = $contents->restore('test_guide', $id);
        self::assertSame((int) $this->writer->getId(), $restored->updatedBy, 'The restore is signed.');

        $page = $this->createPage('Page adoptée', published: false);
        $this->actAs($this->editor);
        $adopted = $contents->adopt((int) $page->getId(), 'test_guide');

        self::assertSame((int) $this->editor->getId(), $adopted->updatedBy, 'The adoption is signed.');
        self::assertSame((int) $this->writer->getId(), $adopted->createdBy, 'The page keeps the author of its creation.');
    }

    public function testAPageTheFileBringsInIsCreatedByWhoeverRanTheImportEvenWhenItsAddressIsRefused(): void
    {
        $locale = $this->locale();
        $this->getPropelConnection()->exec(\sprintf("INSERT INTO rewriting_url (url, redirected, view, view_id, view_locale, created_at, updated_at) VALUES ('adresse-d-un-produit-signe', NULL, 'product', 987655, '%s', NOW(), NOW())", $locale));
        $this->actAs($this->editor);

        $this->getService(SiteImporter::class)->import(SiteDocument::fromArray([
            'format' => \OpenStudio\CmsBundle\ImportExport\ExportFormat::NAME,
            'version' => \OpenStudio\CmsBundle\ImportExport\ExportFormat::VERSION,
            'module_version' => '2.3.1',
            'locales' => [$locale],
            'pages' => [['uid' => 'signed', 'parent' => null, 'translations' => [$locale => ['title' => 'Page signée par l’import', 'slug' => 'page-signee-par-l-import', 'fixed_url' => 'adresse-d-un-produit-signe']]]],
        ]), new ImportOptions());

        $id = (int) $this->getPropelConnection()->query(\sprintf("SELECT MAX(id) FROM cms_page_i18n WHERE locale = '%s' AND title = 'Page signée par l’import'", $locale))->fetchColumn();
        $row = $this->getService(\OpenStudio\CmsBundle\Page\Storage\PageRows::class)->find($id);

        self::assertSame([(int) $this->editor->getId(), (int) $this->editor->getId()], [$row?->createdBy, $row?->updatedBy]);
    }

    /**
     * The command line, the install, the scheduler: nobody acts, and the page
     * names nobody rather than the last administrator it knew.
     */
    public function testAChangeMadeByNobodyNamesNobody(): void
    {
        $page = $this->createPage('Soupe à l’oignon');
        $this->session()->clearAdminUser();

        $this->writer()->saveContent((int) $page->getId(), $this->locale(), Document::richText('<h2>Oignons</h2>'));

        self::assertNull($this->updatedBy($page));
        self::assertSame((int) $this->writer->getId(), $this->createdBy($page));
    }

    private function actAs(Admin $admin): void
    {
        $this->session()->setAdminUser($admin);
    }

    private function session(): Session
    {
        $session = $this->getService(RequestStack::class)->getMainRequest()?->getSession();
        self::assertInstanceOf(Session::class, $session);

        return $session;
    }

    private function updatedBy(CmsPage $page): ?int
    {
        return $this->column($page, 'UpdatedBy');
    }

    private function createdBy(CmsPage $page): ?int
    {
        return $this->column($page, 'CreatedBy');
    }

    /**
     * Read from the table, past the copy of the page this test holds.
     */
    private function column(CmsPage $page, string $column): ?int
    {
        $statement = $this->getPropelConnection()->prepare(\sprintf('SELECT %s FROM cms_page WHERE id = ?', 'CreatedBy' === $column ? 'created_by' : 'updated_by'));
        $statement->execute([(int) $page->getId()]);
        $value = $statement->fetchColumn();

        return null === $value || false === $value ? null : (int) $value;
    }
}

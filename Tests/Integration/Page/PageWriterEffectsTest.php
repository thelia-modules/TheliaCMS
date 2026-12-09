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

use OpenStudio\CmsBundle\Http\CachePurgerInterface;
use OpenStudio\CmsBundle\Http\CacheTags;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\Admin\PagePlacement;
use OpenStudio\CmsBundle\Page\CmsUrlService;
use OpenStudio\CmsBundle\Page\Document\PageDocumentWriter;
use OpenStudio\CmsBundle\Page\Storage\NewPage;
use OpenStudio\CmsBundle\Page\Storage\PagePlace;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Security\CmsResources;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\RequestStack;
use Thelia\Core\HttpFoundation\Request;
use Thelia\Model\AdminLogQuery;
use TheliaCMS\Address\TheliaPageAddresses;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * What the writes of a page leave besides their rows, read from the table and from the log of the back office: the
 * pages a bin takes and the ones it leaves, what a restore puts back (addresses of every language the page has a
 * content in included), the entries of the log and the pages whose cache is purged. The purge is the spy of the
 * purger the writer is built around, the log is read from `admin_log` with a request on the stack.
 */
final class PageWriterEffectsTest extends CmsIntegrationTestCase
{
    use ClockSensitiveTrait;

    private RecordingPurger $purger;

    private CmsPageWriter $writer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->purger = new RecordingPurger();
        $this->writer = $this->writerPurgingWith($this->purger);
        $this->getService(RequestStack::class)->push(Request::create('/admin/cms/pages'));
        AdminLogQuery::create()->filterByResource(CmsResources::PAGE)->delete();
    }

    public function testBinningALogsTheBranchAndPurgesEachPageOfIt(): void
    {
        $parent = $this->createPage('Parent du journal');
        $child = $this->createPage('Enfant du journal', null, (int) $parent->getId());
        $this->purger->purged = [];
        AdminLogQuery::create()->filterByResource(CmsResources::PAGE)->delete();

        $ids = $this->writer->moveToTrash((int) $parent->getId());

        self::assertSame([(int) $parent->getId(), (int) $child->getId()], $ids);
        self::assertContains(CacheTags::page((int) $parent->getId()), $this->purger->purged);
        self::assertContains(CacheTags::page((int) $child->getId()), $this->purger->purged);
        self::assertSame(
            [['DELETE', (int) $parent->getId()]],
            $this->entriesStartingWith(\sprintf('CMS pages moved to the bin: %d, %d', $parent->getId(), $child->getId())),
        );
    }

    public function testABinTakesTheBranchAndLeavesWhatWasBinnedBeforeWhereItWas(): void
    {
        $parent = $this->createPage('Parent de la corbeille');
        $earlier = $this->createPage('Enfant déjà parti', null, (int) $parent->getId());
        $later = $this->createPage('Enfant resté', null, (int) $parent->getId());
        $rows = new PropelPageRows();

        self::mockTime('2026-06-01 10:00:00');
        self::assertSame([(int) $earlier->getId()], $this->writer->moveToTrash((int) $earlier->getId()));

        self::mockTime('2026-06-02 11:00:00');
        $ids = $this->writer->moveToTrash((int) $parent->getId());

        self::assertSame([(int) $parent->getId(), (int) $later->getId()], $ids, 'The child already in the bin is not binned again.');
        self::assertEquals(new \DateTimeImmutable('2026-06-01 10:00:00'), $rows->find((int) $earlier->getId())?->deletedAt);
        self::assertEquals(new \DateTimeImmutable('2026-06-02 11:00:00'), $rows->find((int) $later->getId())?->deletedAt);
    }

    public function testARestoredBranchComesBackOnItsAddressesInEveryLanguageOfItsContents(): void
    {
        $locale = $this->locale();
        $other = 'fr_FR' === $locale ? 'en_US' : 'fr_FR';
        $parent = $this->createPage('Parent restauré');
        $child = $this->createPage('Enfant restauré', null, (int) $parent->getId());
        SavedDraft::of($this->writer, $parent, $other, new PageDraft(title: 'Parent restored'));
        $addresses = new TheliaPageAddresses();
        $before = [$addresses->current((int) $parent->getId(), $locale), $addresses->current((int) $parent->getId(), $other), $addresses->current((int) $child->getId(), $locale)];
        self::assertNotContains(null, $before);
        $this->writer->moveToTrash((int) $parent->getId());
        self::assertSame([null, null, null], [$addresses->current((int) $parent->getId(), $locale), $addresses->current((int) $parent->getId(), $other), $addresses->current((int) $child->getId(), $locale)]);
        $this->purger->purged = [];
        AdminLogQuery::create()->filterByResource(CmsResources::PAGE)->delete();

        $this->writer->restore((int) $parent->getId(), $locale);

        self::assertSame($before, [$addresses->current((int) $parent->getId(), $locale), $addresses->current((int) $parent->getId(), $other), $addresses->current((int) $child->getId(), $locale)]);
        $rows = new PropelPageRows();
        self::assertNull($rows->find((int) $parent->getId())?->deletedAt);
        self::assertNull($rows->find((int) $child->getId())?->deletedAt);
        self::assertContains(CacheTags::page((int) $parent->getId()), $this->purger->purged);
        self::assertSame([['RESTORE', (int) $parent->getId()]], $this->entriesStartingWith(\sprintf('CMS page #%d restored from the bin', $parent->getId())));
    }

    public function testARestoreAddressesThePageInTheLanguageOfTheEditorEvenWhenItHoldsNoContentThere(): void
    {
        $locale = $this->locale();
        $other = $this->otherActiveLocales($locale)[0] ?? null;
        self::assertNotNull($other, 'The test database has a second active language.');
        $page = $this->createPage('Page sans contenu ailleurs');
        $addresses = new TheliaPageAddresses();
        $this->writer->moveToTrash((int) $page->getId());

        $this->writer->restore((int) $page->getId(), $other);

        self::assertNotNull($addresses->current((int) $page->getId(), $locale), 'The language of its content.');
        self::assertNotNull($addresses->current((int) $page->getId(), $other), 'The language of the editor.');
    }

    public function testAPageCannotComeBackUnderAParentThatIsStillInTheBin(): void
    {
        $parent = $this->createPage('Parent en corbeille');
        $child = $this->createPage('Enfant seul', null, (int) $parent->getId());
        $this->writer->moveToTrash((int) $parent->getId());

        self::assertFalse($this->writer->isRestorable((int) $child->getId()));

        try {
            $this->writer->restore((int) $child->getId(), $this->locale());
            self::fail('The child would come back under a page in the bin.');
        } catch (\DomainException) {
        }

        self::assertNotNull((new PropelPageRows())->find((int) $child->getId())?->deletedAt);

        $this->writer->restore((int) $parent->getId(), $this->locale());

        self::assertTrue($this->writer->isRestorable((int) $child->getId()));
    }

    public function testAPageWhoseParentIsGoneCanComeBack(): void
    {
        $parent = $this->createPage('Parent parti pour de bon');
        $child = $this->createPage('Enfant orphelin', null, (int) $parent->getId());
        $this->writer->moveToTrash((int) $child->getId());
        (new PropelPageRows())->purge([(int) $parent->getId()]);

        self::assertTrue($this->writer->isRestorable((int) $child->getId()));

        $this->writer->restore((int) $child->getId(), $this->locale());

        self::assertNull((new PropelPageRows())->find((int) $child->getId())?->deletedAt);
    }

    public function testTheToggleTheBulkAndTheTagLogAndPurgeWhatTheyChange(): void
    {
        $tag = $this->aTag();
        $first = $this->createPage('Premier');
        $second = $this->createPage('Second');
        $this->purger->purged = [];
        AdminLogQuery::create()->filterByResource(CmsResources::PAGE)->delete();

        $this->writer->toggleVisibility((int) $first->getId());

        self::assertSame(0, (new PropelPageRows())->find((int) $first->getId())?->visible, 'The page is offline in the table.');
        self::assertSame(1, $first->getVisible(), 'The page in hand does not follow the table.');
        self::assertContains(CacheTags::page((int) $first->getId()), $this->purger->purged);
        self::assertSame([['UPDATE', (int) $first->getId()]], $this->entriesStartingWith(\sprintf('CMS page #%d is now offline', $first->getId())));

        $this->purger->purged = [];
        $ids = $this->writer->setVisibility([(int) $first->getId(), (int) $second->getId()], false);

        self::assertSame([(int) $second->getId()], $ids, 'The page already offline is not written.');
        self::assertContains(CacheTags::page((int) $second->getId()), $this->purger->purged);
        self::assertSame([['UPDATE', (int) $second->getId()]], $this->entriesStartingWith(\sprintf('CMS pages now offline: %d', $second->getId())));

        $this->purger->purged = [];
        $tagged = $this->writer->setTag([(int) $first->getId(), (int) $second->getId()], $tag);

        self::assertSame([(int) $first->getId(), (int) $second->getId()], $tagged);
        self::assertContains(CacheTags::page((int) $first->getId()), $this->purger->purged);
        self::assertContains(CacheTags::page((int) $second->getId()), $this->purger->purged);
        self::assertSame([['UPDATE', (int) $first->getId()]], $this->entriesStartingWith(\sprintf('CMS pages tagged #%d: %d, %d', $tag, $first->getId(), $second->getId())));
    }

    public function testASavedPageLogsItsCreationThenItsUpdates(): void
    {
        $page = $this->createPage('Journal de la page');
        $id = (int) $page->getId();
        self::assertSame([['CREATE', $id]], $this->entriesStartingWith('CMS page "Journal de la page" saved in '));
        $this->purger->purged = [];

        SavedDraft::of($this->writer, $page, $this->locale(), new PageDraft(title: 'Journal changé'));

        self::assertSame([['UPDATE', $id]], $this->entriesStartingWith('CMS page "Journal changé" saved in '));
        self::assertContains(CacheTags::page($id), $this->purger->purged);
    }

    public function testAModelIsNeverPutOnlineNorTaggedAndAPageAlreadyTaggedIsNotWrittenAgain(): void
    {
        $tag = $this->aTag();
        $rows = new PropelPageRows();
        $modelId = $rows->create(new NewPage(visible: 0, model: 1));
        $model = CmsPageQuery::create()->findPk($modelId);
        $page = $this->createPage('Page à étiqueter', null, 0, null, true, false);
        $page->reload();
        self::assertNotNull($model);

        self::assertSame([(int) $page->getId()], $this->writer->setVisibility([$modelId, (int) $page->getId()], true), 'The model is left out.');
        self::assertSame(0, $rows->find($modelId)?->visible);
        self::assertSame([(int) $page->getId()], $this->writer->setTag([$modelId, (int) $page->getId()], $tag), 'The model is left out.');
        self::assertNull($rows->find($modelId)->tagId);

        self::mockTime('2026-06-01 10:00:00');
        $rows->signAs([(int) $page->getId()], null);
        $page->reload();

        self::assertSame([], $this->writer->setTag([(int) $page->getId()], $tag), 'The page already holds the tag.');
        self::assertSame([], $this->writer->setVisibility([(int) $page->getId()], true), 'The page is already online.');
    }

    public function testAPageMovedPastTheEdgeOfItsSiblingsStaysWhereItIsAndInTheMiddleItSwaps(): void
    {
        [$parent, $a, $b, $c] = $this->familyOfThree();
        $rows = new PropelPageRows();

        $this->writer->move($c, 1);
        $this->writer->move($a, -1);

        self::assertSame([[$a, 1], [$b, 2], [$c, 3]], $this->placesUnder($parent));

        $this->writer->move($b, -1);

        self::assertSame([[$b, 1], [$a, 2], [$c, 3]], $this->placesUnder($parent));
        self::assertNotNull($rows->find($a));
    }

    public function testAPlacedPageWritesOnlyThePagesWhoseRowChangesAndOntoItselfNothing(): void
    {
        [$parent, $a, $b, $c] = $this->familyOfThree();
        $rows = new PropelPageRows();
        self::mockTime('2026-06-05 09:00:00');

        $this->writer->place($a, $a, PagePlacement::After);
        $this->writer->place($c, $b, PagePlacement::After);

        self::assertSame([[$a, 1], [$b, 2], [$c, 3]], $this->placesUnder($parent));
        self::assertNotEquals(new \DateTimeImmutable('2026-06-05 09:00:00'), $rows->find($a)?->updatedAt, 'Nothing moved, nothing is written.');
        self::assertNotEquals(new \DateTimeImmutable('2026-06-05 09:00:00'), $rows->find($c)?->updatedAt);

        $this->writer->place($c, $a, PagePlacement::Before);

        self::assertSame([[$c, 1], [$a, 2], [$b, 3]], $this->placesUnder($parent));
    }

    public function testReorderingAmongTheSiblingsRewritesNoAddressAndLogsNothing(): void
    {
        $locale = $this->locale();
        $addresses = new TheliaPageAddresses();
        [$parent, $a, $b] = $this->familyOfThree();
        // An address that is not the one the tree would give: a rebuild of the subtree would put the tree's back.
        $addresses->write($b, $locale, 'adresse-posee-a-la-main');
        $this->purger->purged = [];
        AdminLogQuery::create()->filterByResource(CmsResources::PAGE)->delete();

        $this->writer->place($b, $a, PagePlacement::Before);

        self::assertSame('adresse-posee-a-la-main', $addresses->current($b, $locale), 'The parent did not change: no address is rebuilt.');
        self::assertSame([], $this->entriesStartingWith('CMS page moved from under page'), 'A reorder under the same parent logs no move.');
        self::assertSame([[$b, 1], [$a, 2]], \array_slice($this->placesUnder($parent), 0, 2));
    }

    public function testPlacingAPageUnderAnotherPurgesItAndPlacingItAmongItsSiblingsPurgesTheLists(): void
    {
        [$parent, $a, $b] = $this->familyOfThree();
        $elsewhere = $this->createPage('Ailleurs');
        $this->purger->purged = [];

        $this->writer->place($a, $b, PagePlacement::After);

        self::assertContains(CacheTags::partial(\OpenStudio\CmsBundle\Partial\Definition\PageListPartial::NAME), $this->purger->purged, 'The lists follow the order of the tree.');
        self::assertNotContains(CacheTags::page($a), $this->purger->purged);

        $this->purger->purged = [];
        $this->writer->place($a, (int) $elsewhere->getId(), PagePlacement::Inside);

        self::assertContains(CacheTags::page($a), $this->purger->purged);
        self::assertSame([['UPDATE', $a]], $this->entriesStartingWith(\sprintf('CMS page moved from under page %d to under page %d', $parent, $elsewhere->getId())));
        self::assertSame((int) $elsewhere->getId(), (new PropelPageRows())->find($a)?->parent);
    }

    public function testANewPageIsPurgedNowhereBecauseItWasServedNowhere(): void
    {
        $this->purger->purged = [];
        $page = new \TheliaCMS\Model\CmsPage();
        $page->setParent(0)->setPosition(0)->setVisible(1)->setPageType('default');

        SavedDraft::of($this->writer, $page, $this->locale(), new PageDraft(title: 'Page toute neuve'));

        self::assertNotNull($page->getId());
        self::assertSame([], $this->purger->purged);
    }

    public function testTheSeoProposedIsWrittenOnlyWhereThePageHoldsNoneAndLogsAndPurges(): void
    {
        $page = $this->createPage('Page à référencer');
        $id = (int) $page->getId();
        $locale = $this->locale();
        $this->purger->purged = [];
        AdminLogQuery::create()->filterByResource(CmsResources::PAGE)->delete();

        $written = $this->writer->saveSeo((int) $page->getId(), $locale, ['meta_title' => 'Un titre', 'meta_description' => 'Une description']);

        self::assertSame(['meta_title', 'meta_description'], $written);
        $texts = (new PropelPageRows())->textsIn($id, $locale);
        self::assertSame(['Page à référencer', 'Un titre', 'Une description'], [$texts->title, $texts->metaTitle, $texts->metaDescription]);
        self::assertContains(CacheTags::page($id), $this->purger->purged);
        self::assertSame([['UPDATE', $id]], $this->entriesStartingWith(\sprintf('CMS page #%d meta_title and meta_description written in %s', $id, $locale)));

        $this->purger->purged = [];

        self::assertSame([], $this->writer->saveSeo((int) $page->getId(), $locale, ['meta_title' => 'Autre', 'meta_description' => 'Autre']), 'What an editor wrote is never replaced.');
        self::assertSame([], $this->purger->purged);
        self::assertSame('Un titre', (new PropelPageRows())->textsIn($id, $locale)->metaTitle);
    }

    public function testTheFieldsOfAPageAreWrittenLoggedAndPurged(): void
    {
        $page = $this->createPage('Page à champs');
        $id = (int) $page->getId();
        $this->purger->purged = [];
        AdminLogQuery::create()->filterByResource(CmsResources::PAGE)->delete();

        $this->writer->saveFields((int) $page->getId(), $this->locale(), []);

        self::assertContains(CacheTags::page($id), $this->purger->purged);
        self::assertSame([['UPDATE', $id]], $this->entriesStartingWith(\sprintf('CMS page #%d fields written in %s', $id, $this->locale())));
    }

    public function testACopyTakesTheSettingsAndTheTextsOfTheSourceButNotItsAddressNorItsCanonical(): void
    {
        $locale = $this->locale();
        $rows = new PropelPageRows();
        $tag = $this->aTag();
        $parent = $this->createPage('Parent de la copie');
        $source = $this->createPage('Page copiée', null, (int) $parent->getId());
        $id = (int) $source->getId();
        $rows->saveSettings($id, new \OpenStudio\CmsBundle\Page\Storage\PageSettings((int) $parent->getId(), 'article', 1, 0, '{"a":1}', 41, $tag, null, null, null));
        $rows->arrange([new PagePlace($id, (int) $parent->getId(), 4)], null);
        $rows->writeTexts($id, new StoredPageTexts($locale, 'Page copiée', 'slug-copie', 'a/fixe.html', '<p>Résumé</p>', '<p>Description</p>', 'MT', 'MD', 'OT', 'OD', 42, 'summary', 'https://example.test/canon', 1, 1, '{"t":2}'), null);
        $copyId = $this->writer->duplicate($id, $locale, '(copie)');

        $page = $rows->find($copyId);
        $texts = $rows->textsIn($copyId, $locale);
        self::assertSame([(int) $parent->getId(), 5, 0, 'article', 0, '{"a":1}', 41, $tag], [$page?->parent, $page?->position, $page?->visible, $page?->pageType, $page?->titleBand, $page?->fields, $page?->imageId, $page?->tagId]);
        self::assertSame(['Page copiée (copie)', '<p>Résumé</p>', '<p>Description</p>', 'MT', 'MD', 'OT', 'OD', 42, 'summary', 1, 1, '{"t":2}'], [
            $texts->title, $texts->chapo, $texts->description, $texts->metaTitle, $texts->metaDescription, $texts->ogTitle, $texts->ogDescription,
            $texts->ogImageId, $texts->twitterCard, $texts->noindex, $texts->nofollow, $texts->translatedFields,
        ]);
        self::assertNull($texts->fixedUrl, 'A fixed address points at this exact page.');
        self::assertNull($texts->canonical, 'A canonical points at this exact page.');
        self::assertSame([0, 4], [$rows->find($id)?->titleBand, $rows->find($id)?->position], 'The source keeps its settings.');

        foreach ($this->otherActiveLocales($locale) as $other) {
            self::assertNull($rows->textsIn($copyId, $other)->title, 'A language the source has no title in is not copied.');
        }
    }

    public function testAPageStartedFromAModelIsOnlineAndNamedAsAskedInTheLanguageAsked(): void
    {
        $locale = $this->locale();
        $rows = new PropelPageRows();
        $modelId = $rows->create(new NewPage(visible: 0, model: 1, pageType: 'modele-'.uniqid()));
        $rows->writeTexts($modelId, new StoredPageTexts($locale, 'Titre du modèle', null, null, '<p>R</p>'), null);

        $pageId = $this->writer->startFromModel($modelId, $locale, '  Mon titre  ');

        $row = $rows->find($pageId);
        self::assertSame([1, 0], [$row?->visible, $row?->model], 'Online once published, and no model itself.');
        self::assertSame(['Mon titre', '<p>R</p>'], [$rows->textsIn($pageId, $locale)->title, $rows->textsIn($pageId, $locale)->chapo]);
        self::assertSame([['CREATE', $pageId]], $this->entriesStartingWith(\sprintf('CMS page #%d started from the model of the type', $pageId)));
    }

    public function testATypeKeepsASingleModelWhateverPageSaysItIsOne(): void
    {
        $type = 'modele-unique-'.uniqid();
        $first = new \TheliaCMS\Model\CmsPage();
        $first->setParent(0)->setPosition(0)->setVisible(0)->setPageType($type)->setModel(1);
        SavedDraft::of($this->writer, $first, $this->locale(), new PageDraft(title: 'Premier modèle'));

        $second = new \TheliaCMS\Model\CmsPage();
        $second->setParent(0)->setPosition(0)->setVisible(0)->setPageType($type)->setModel(1);

        $this->expectException(\LogicException::class);

        SavedDraft::of($this->writer, $second, $this->locale(), new PageDraft(title: 'Second modèle'));
    }

    public function testAFixedAddressKeepsTheSegmentTypedForTheDayItIsCleared(): void
    {
        $locale = $this->locale();
        $page = $this->createPage('Page à adresse fixe');
        $page->setLocale($locale)->setFixedUrl('Ancien/Fixe.html');

        SavedDraft::of($this->writer, $page, $locale, new PageDraft(title: 'Page à adresse fixe', slug: 'Segment Tapé'));

        self::assertSame('segment-tape', (new PropelPageRows())->textsIn((int) $page->getId(), $locale)->slug);
        self::assertSame('ancien/fixe.html', (new TheliaPageAddresses())->current((int) $page->getId(), $locale));
        self::assertSame('segment-tape', $page->getSlug(), 'The page in hand follows the table.');
    }

    public function testABinnedChildIsNotAddressedAgainWhenItsParentMoves(): void
    {
        $locale = $this->locale();
        $addresses = new TheliaPageAddresses();
        $oldParent = $this->createPage('Ancien parent');
        $newParent = $this->createPage('Nouveau parent');
        $page = $this->createPage('Page qui bouge', null, (int) $oldParent->getId());
        $kept = $this->createPage('Enfant gardé', null, (int) $page->getId());
        $binned = $this->createPage('Enfant corbeille', null, (int) $page->getId());
        $this->writer->moveToTrash((int) $this->carrier((int) $binned->getId())->getId());

        $this->writer->place((int) $page->getId(), (int) $newParent->getId(), PagePlacement::Inside);

        self::assertStringStartsWith($addresses->current((int) $newParent->getId(), $locale).'/', (string) $addresses->current((int) $kept->getId(), $locale));
        self::assertNull($addresses->current((int) $binned->getId(), $locale), 'A page in the bin has no address to rebuild.');
    }

    public function testAPageWithNoSegmentStoredIsAddressedFromItsTitleWhenItsAddressesAreRebuilt(): void
    {
        $locale = $this->locale();
        $rows = new PropelPageRows();
        $id = $rows->create(new NewPage());
        $rows->writeTexts($id, new StoredPageTexts($locale, 'Titre sans segment'), null);

        $address = $this->getService(CmsUrlService::class)->rebuildStored($id, $locale);

        self::assertSame('titre-sans-segment', $address);
        self::assertSame('titre-sans-segment', $rows->textsIn($id, $locale)->slug);
        $rows->purge([$id]);
    }

    public function testADocumentIsRefusedOnAPageThatDoesNotExist(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->getService(PageDocumentWriter::class)->add(987654, []);
    }

    /**
     * @return list<string>
     */
    private function otherActiveLocales(string $locale): array
    {
        return array_values(array_filter(
            array_map(static fn ($language): string => $language->locale, $this->getService(\OpenStudio\CmsBundle\Locale\Languages::class)->active()),
            static fn (string $other): bool => $other !== $locale,
        ));
    }

    /**
     * @return array{int, int, int, int} a parent and its three children, in this order of the tree
     */
    private function familyOfThree(): array
    {
        $parent = (int) $this->createPage('Parent de la fratrie')->getId();
        $a = (int) $this->createPage('Fille A', null, $parent)->getId();
        $b = (int) $this->createPage('Fille B', null, $parent)->getId();
        $c = (int) $this->createPage('Fille C', null, $parent)->getId();
        (new PropelPageRows())->arrange([new PagePlace($a, $parent, 1), new PagePlace($b, $parent, 2), new PagePlace($c, $parent, 3)], null);

        return [$parent, $a, $b, $c];
    }

    /**
     * @return list<array{int, int}> the id and the position of each ordinary child, in the order of the tree
     */
    private function placesUnder(int $parent): array
    {
        return array_map(static fn ($page): array => [$page->id, $page->position], (new PropelPageRows())->ordinaryChildrenOf($parent));
    }

    private function carrier(int $id): \TheliaCMS\Model\CmsPage
    {
        return CmsPageQuery::create()->findPk($id) ?? throw new \LogicException('No page '.$id);
    }

    /**
     * @return list<array{string, int}> action and resource id of the entries whose message starts so
     */
    private function entriesStartingWith(string $start): array
    {
        $entries = [];

        foreach (AdminLogQuery::create()->filterByResource(CmsResources::PAGE)->orderById()->find() as $entry) {
            if (str_starts_with((string) $entry->getMessage(), $start)) {
                $entries[] = [(string) $entry->getAction(), (int) $entry->getResourceId()];
            }
        }

        return $entries;
    }

    private function aTag(): int
    {
        return (new \TheliaCMS\Page\PropelPageTagRows())->add('Étiquette du journal '.uniqid(), null, null)->id;
    }
}

/**
 * The purger the writer of the test is built around: it keeps the tags it was asked to purge.
 */
final class RecordingPurger implements CachePurgerInterface
{
    /** @var list<string> */
    public array $purged = [];

    public function purge(array $tags): void
    {
        array_push($this->purged, ...$tags);
    }
}

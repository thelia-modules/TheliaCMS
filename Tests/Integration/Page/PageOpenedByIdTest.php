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

use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PagePlacement;
use OpenStudio\CmsBundle\Page\Admin\PageStatus;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use TheliaCMS\Model\CmsPageContentQuery;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Model\Map\CmsPageContentTableMap;
use TheliaCMS\Model\Map\CmsPageTableMap;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Integration\CountsStatements;

/**
 * The page the screens open by its id, read from the table as a stored row: what `CmsPageAdminRepository` hands them
 * (lot J3b), and the gestures of the writer that take an id.
 */
final class PageOpenedByIdTest extends CmsIntegrationTestCase
{
    use CountsStatements;

    private function repository(): CmsPageAdminRepository
    {
        return $this->getService(CmsPageAdminRepository::class);
    }

    private function sql(string $statement): void
    {
        $this->getPropelConnection()->exec($statement);
        CmsPageTableMap::clearInstancePool();
        CmsPageContentTableMap::clearInstancePool();
    }

    public function testThePageOfTheBinIsOpenedByNoScreenButTheBinAndAModelByNone(): void
    {
        $live = $this->createPage('Live', published: false);
        $binned = $this->createPage('Binned', published: false);
        $this->writer()->moveToTrash((int) $binned->getId());
        $modelId = $this->writer()->createModel('opened-by-id-'.uniqid(), $this->locale(), 'Model');

        self::assertSame((int) $live->getId(), $this->repository()->findOutOfTheBin((int) $live->getId())?->id);
        self::assertNull($this->repository()->findOutOfTheBin((int) $binned->getId()), 'The bin is not out of the bin.');
        self::assertNull($this->repository()->findOutOfTheBin((int) $live->getId() + 100000));
        self::assertNull($this->repository()->findDeleted((int) $live->getId()));
        self::assertNotNull($this->repository()->findDeleted((int) $binned->getId())?->deletedAt);
        self::assertNotNull($this->repository()->findOutOfTheBin($modelId), 'A model is out of the bin.');
        self::assertNotNull($this->repository()->findLive($modelId));
        self::assertNull($this->repository()->findOrdinary($modelId), 'A model is no ordinary page.');
        self::assertNull($this->repository()->findDeleted($modelId), 'The bin of the screen holds ordinary pages.');
    }

    public function testASelectionIsOrderedByTheTitleAsTheColumnCollatesAndLeavesOutWhatTheListNeverShows(): void
    {
        $zebra = $this->createPage('Selzèbre', published: false);
        $ecole = $this->createPage('Sélécole', published: false);
        $alpha = $this->createPage('selalpha', published: false);
        $beta = $this->createPage('Selbeta', published: false);
        $binned = $this->createPage('Selbinned', published: false);
        $this->writer()->moveToTrash((int) $binned->getId());
        $modelId = $this->writer()->createModel('opened-by-id-'.uniqid(), $this->locale(), 'Selmodel');
        $ids = array_map(static fn ($page): int => (int) $page->getId(), [$zebra, $ecole, $alpha, $beta, $binned]);

        $selected = $this->repository()->selected([...$ids, $modelId, 0, -3, (int) $zebra->getId()], $this->locale());

        self::assertSame(
            [(int) $alpha->getId(), (int) $beta->getId(), (int) $ecole->getId(), (int) $zebra->getId()],
            array_map(static fn (StoredPage $page): int => $page->id, $selected),
            'By title with no case and no accent (a byte order puts "Sélécole" last), the bin and the model left out.',
        );
        self::assertSame([], $this->repository()->selected([], $this->locale()));
    }

    public function testTheTitlesOfAPageWithoutOneAreItsNumberAndTheyAreSortedByName(): void
    {
        $b = $this->createPage('Titlesb', published: false);
        $a = $this->createPage('titlesA', published: false);
        $none = $this->createPage('', published: false);
        $this->sql(\sprintf("UPDATE cms_page_i18n SET title = '' WHERE id = %d", $none->getId()));

        $titles = $this->repository()->titles([(int) $b->getId(), (int) $none->getId(), (int) $a->getId(), 999999], $this->locale());

        self::assertSame([(int) $none->getId(), (int) $a->getId(), (int) $b->getId()], array_keys($titles));
        self::assertSame('#'.$none->getId(), $titles[(int) $none->getId()]);
        self::assertSame('titlesA', $titles[(int) $a->getId()]);
        self::assertSame([], $this->repository()->titles([], $this->locale()));
    }

    public function testTheOnlinePagesOfASelectionAreReadInOneStatementInTheLanguageAsked(): void
    {
        $online = $this->createPage('Online one');
        $draft = $this->createPage('Draft one', published: false);
        $ids = [(int) $online->getId(), (int) $draft->getId()];

        self::assertSame([(int) $online->getId() => true], $this->repository()->onlineIn($ids, $this->locale()));
        self::assertSame([], $this->repository()->onlineIn($ids, 'zz_ZZ'));
        self::assertSame(1, $this->statementsFor(fn () => $this->repository()->onlineIn($ids, $this->locale())));
        self::assertSame([], $this->repository()->onlineIn([], $this->locale()));
    }

    public function testTheAncestorsAreTheClosestFirstTheBinIncludedAndACycleEndsTheWalk(): void
    {
        $root = $this->createPage('Anc root', published: false);
        $middle = $this->createPage('Anc middle', parent: (int) $root->getId(), published: false);
        $leaf = $this->createPage('Anc leaf', parent: (int) $middle->getId(), published: false);
        $this->sql(\sprintf('UPDATE cms_page SET deleted_at = NOW() WHERE id = %d', $middle->getId()));

        $stored = $this->repository()->findOutOfTheBin((int) $leaf->getId());
        self::assertNotNull($stored);
        self::assertSame([(int) $middle->getId(), (int) $root->getId()], array_map(static fn (StoredPage $page): int => $page->id, $this->repository()->ancestorsOf($stored)));

        $this->sql(\sprintf('UPDATE cms_page SET parent = %d WHERE id = %d', $leaf->getId(), $root->getId()));
        $this->sql(\sprintf('UPDATE cms_page SET deleted_at = NULL WHERE id = %d', $middle->getId()));

        self::assertSame([(int) $middle->getId(), (int) $root->getId()], array_map(static fn (StoredPage $page): int => $page->id, $this->repository()->ancestorsOf($stored)), 'Each page once.');
    }

    public function testTheAiMarkIsReadOnTheDraftOrOnWhatIsOnlineInTheLanguageAsked(): void
    {
        $plain = $this->createPage('Mark plain');
        $draftMark = $this->createPage('Mark draft');
        $onlineMark = $this->createPage('Mark online');
        $this->sql(\sprintf("UPDATE cms_page_content SET draft_provenance = '{\"model\":\"t\"}' WHERE page_id = %d", $draftMark->getId()));
        $this->sql(\sprintf("UPDATE cms_page_content SET published_provenance = '{\"model\":\"t\"}' WHERE page_id = %d", $onlineMark->getId()));
        $stored = fn ($page): StoredPage => $this->repository()->findOutOfTheBin((int) $page->getId()) ?? self::fail('stored');

        self::assertFalse($this->repository()->isAiMarked($stored($plain), $this->locale()));
        self::assertTrue($this->repository()->isAiMarked($stored($draftMark), $this->locale()));
        self::assertTrue($this->repository()->isAiMarked($stored($onlineMark), $this->locale()));
        self::assertFalse($this->repository()->isAiMarked($stored($draftMark), 'zz_ZZ'), 'No content in that language.');
    }

    public function testTheLastChangeIsTheLatestOfThePageAndOfItsContentWithTheVersionOfTheDraft(): void
    {
        $page = $this->createPage('Last change', published: false);
        $id = (int) $page->getId();
        $this->sql(\sprintf("UPDATE cms_page SET updated_by = 7, updated_at = '2026-03-04 10:00:00' WHERE id = %d", $id));
        $this->sql(\sprintf("UPDATE cms_page_content SET updated_at = '2026-03-05 11:00:00', draft_version = 4 WHERE page_id = %d", $id));

        $change = $this->repository()->lastChange($this->repository()->findOutOfTheBin($id) ?? self::fail('stored'), $this->locale());

        self::assertSame(7, $change['author']);
        self::assertSame('2026-03-05 11:00:00', $change['at']?->format('Y-m-d H:i:s'));
        self::assertSame(4, $change['version']);

        $this->sql(\sprintf("UPDATE cms_page SET updated_at = '2026-03-06 09:00:00' WHERE id = %d", $id));
        $again = $this->repository()->lastChange($this->repository()->findOutOfTheBin($id) ?? self::fail('stored'), $this->locale());
        self::assertSame('2026-03-06 09:00:00', $again['at']?->format('Y-m-d H:i:s'));
        $other = $this->repository()->lastChange($this->repository()->findOutOfTheBin($id) ?? self::fail('stored'), 'zz_ZZ');
        self::assertSame([7, '2026-03-06 09:00:00', 0], [$other['author'], $other['at']?->format('Y-m-d H:i:s'), $other['version']], 'No content in that language: no version, the date of the page.');
    }

    public function testTheDraftAndItsRenderingAndTheStatusAreReadFromTheContentRow(): void
    {
        $page = $this->createPage('Draft read', html: '<h2>Draft read</h2>', published: false);
        $stored = $this->repository()->findOutOfTheBin((int) $page->getId()) ?? self::fail('stored');

        self::assertNotNull($this->repository()->draftDocument($stored, $this->locale()));
        self::assertStringContainsString('Draft read', (string) $this->repository()->draftHtml($stored, $this->locale()));
        self::assertNull($this->repository()->draftDocument($stored, 'zz_ZZ'));
        self::assertNull($this->repository()->draftHtml($stored, 'zz_ZZ'));
        self::assertSame(PageStatus::Draft, $this->repository()->statusOf($stored, $this->locale()));

        $this->writer()->publish((int) $page->getId(), $this->locale());

        self::assertSame(PageStatus::Published, $this->repository()->statusOf($stored, $this->locale()));
        self::assertSame(PageStatus::Draft, $this->repository()->statusOf($stored, 'zz_ZZ'));
    }

    public function testTheSectionOfTheListHoldsTheTrailAboveItAndNoneForAModelOrAPageOfTheBin(): void
    {
        $root = $this->createPage('Sect root', published: false);
        $child = $this->createPage('Sect child', parent: (int) $root->getId(), published: false);
        $binned = $this->createPage('Sect binned', published: false);
        $this->writer()->moveToTrash((int) $binned->getId());
        $modelId = $this->writer()->createModel('opened-by-id-'.uniqid(), $this->locale(), 'Sect model');

        $section = $this->repository()->section((int) $child->getId(), $this->locale());

        self::assertNotNull($section);
        self::assertSame('Sect child', $section->title);
        self::assertSame([['id' => (int) $root->getId(), 'title' => 'Sect root']], $section->trail);
        self::assertNull($this->repository()->section((int) $binned->getId(), $this->locale()));
        self::assertNull($this->repository()->section($modelId, $this->locale()));
        self::assertNull($this->repository()->section(999999, $this->locale()));
    }

    public function testTheModelOfATypeIsTheLowestOneOutOfTheBin(): void
    {
        $type = 'opened-by-id-'.uniqid();
        $types = $this->getService(PageTypeRepository::class);
        $modelId = static fn (): ?int => $types->modelOf($type)?->id;

        self::assertNull($modelId());

        $first = $this->writer()->createModel($type, $this->locale(), 'First');
        self::assertSame($first, $modelId());

        $this->sql(\sprintf('UPDATE cms_page SET deleted_at = NOW() WHERE id = %d', $first));
        self::assertNull($modelId(), 'A model in the bin is none.');

        $second = $this->writer()->createModel($type, $this->locale(), 'Second');
        self::assertSame($second, $modelId());
    }

    public function testTheWriterRefusesAPageThatIsNotThere(): void
    {
        $writer = $this->getService(CmsPageWriter::class);
        $there = (int) $this->createPage('There', published: false)->getId();
        $gone = $there + 100000;

        foreach ([
            'toggle' => static fn () => $writer->toggleVisibility($gone),
            'move' => static fn () => $writer->move($gone, 1),
            'place, no page' => static fn () => $writer->place($gone, $there, PagePlacement::After),
            'place, no target' => static fn () => $writer->place($there, $gone, PagePlacement::After),
            'duplicate' => static fn () => $writer->duplicate($gone, 'fr_FR', '(copy)'),
        ] as $gesture => $call) {
            try {
                $call();
                self::fail(\sprintf('%s: a page that is not there was written.', $gesture));
            } catch (\InvalidArgumentException $refusal) {
                self::assertStringContainsString('No CMS page', $refusal->getMessage(), $gesture);
            }
        }

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('is not the model of a type');
        $writer->startFromModel($gone, 'fr_FR', 'Title');
    }

    public function testAPageThatIsNoModelIsNotStartedFromAsAModel(): void
    {
        $writer = $this->getService(CmsPageWriter::class);
        $page = $this->createPage('Ordinary', published: false);

        try {
            $writer->startFromModel((int) $page->getId(), 'fr_FR', 'Title');
            self::fail('An ordinary page is no model.');
        } catch (\LogicException $refusal) {
            self::assertSame(\LogicException::class, $refusal::class, 'Neither a missing page nor a read error.');
            self::assertStringContainsString('is not the model of a type', $refusal->getMessage());
        }

        try {
            $writer->startFromModel((int) $page->getId() + 100000, 'fr_FR', 'Title');
            self::fail('A page that is not there is no model.');
        } catch (\LogicException $refusal) {
            self::assertSame(\LogicException::class, $refusal::class);
        }
    }

    public function testTheVisibilityIsTakenOffAndPutBackByTwoToggles(): void
    {
        $page = $this->createPage('Toggled', published: false);
        $id = (int) $page->getId();
        $rows = new \TheliaCMS\Page\PropelPageRows();

        $this->writer()->toggleVisibility($id);
        self::assertSame(0, $rows->find($id)?->visible);

        $this->writer()->toggleVisibility($id);
        self::assertSame(1, $rows->find($id)->visible, 'Hidden, it comes back.');
    }

    public function testAPageGivenTwiceToASetIsWrittenAndCountedOnce(): void
    {
        $page = $this->createPage('Set twice', published: false);
        $id = (int) $page->getId();

        self::assertSame([$id], $this->writer()->setVisibility([$id, $id], false));
        self::assertSame([$id], $this->writer()->setTag([$id, $id], $this->aTagId()));
    }

    public function testAPlacedPageTakesTheParentOfItsTargetOnTheSideItWasDroppedOn(): void
    {
        $oldParent = $this->createPage('Old parent', published: false);
        $newParent = $this->createPage('New parent', published: false);
        $page = $this->createPage('To place', parent: (int) $oldParent->getId(), published: false);
        $target = $this->createPage('Target', parent: (int) $newParent->getId(), published: false);
        $rows = new \TheliaCMS\Page\PropelPageRows();

        $this->writer()->place((int) $page->getId(), (int) $target->getId(), PagePlacement::After);

        self::assertSame((int) $newParent->getId(), $rows->find((int) $page->getId())?->parent, 'After the target: under its parent.');

        $this->writer()->place((int) $page->getId(), (int) $oldParent->getId(), PagePlacement::Before);

        self::assertSame(0, $rows->find((int) $page->getId())->parent, 'Before a page at the root: at the root.');

        $this->writer()->place((int) $page->getId(), (int) $newParent->getId(), PagePlacement::Inside);

        self::assertSame((int) $newParent->getId(), $rows->find((int) $page->getId())->parent, 'Inside: under the target.');
    }

    public function testThePageNeverDuplicatedKeepsItsLogAndTheCopyIsLoggedAsCreatedFromIt(): void
    {
        $page = $this->createPage('Logged source', published: false);
        \Thelia\Model\AdminLogQuery::create()->filterByResource(\OpenStudio\CmsBundle\Security\CmsResources::PAGE)->delete();

        $copyId = $this->writer()->duplicate((int) $page->getId(), 'fr_FR', '(copy)');

        $entry = \Thelia\Model\AdminLogQuery::create()->filterByResource(\OpenStudio\CmsBundle\Security\CmsResources::PAGE)->filterByAction('CREATE')->findOne();
        self::assertNotNull($entry);
        self::assertSame($copyId, (int) $entry->getResourceId());
        self::assertStringContainsString(\sprintf('CMS page #%d duplicated from #%d', $copyId, $page->getId()), (string) $entry->getMessage());
    }

    public function testAPageStartedFromAModelIsLoggedWithTheTypeOfTheModel(): void
    {
        $type = 'opened-by-id-'.uniqid();
        $modelId = $this->writer()->createModel($type, $this->locale(), 'Model');
        \Thelia\Model\AdminLogQuery::create()->filterByResource(\OpenStudio\CmsBundle\Security\CmsResources::PAGE)->delete();

        $pageId = $this->writer()->startFromModel($modelId, $this->locale(), 'Started');

        $entry = \Thelia\Model\AdminLogQuery::create()->filterByResource(\OpenStudio\CmsBundle\Security\CmsResources::PAGE)->filterByAction('CREATE')->findOne();
        self::assertNotNull($entry);
        self::assertStringContainsString(\sprintf('CMS page #%d started from the model of the type "%s"', $pageId, $type), (string) $entry->getMessage());
    }

    public function testAWhitespaceTitleIsNamedByTheNumberOfThePage(): void
    {
        $page = $this->createPage('Blank title', published: false);
        $this->sql(\sprintf("UPDATE cms_page_i18n SET title = '   ' WHERE id = %d", $page->getId()));

        self::assertSame([(int) $page->getId() => '#'.$page->getId()], $this->repository()->titles([(int) $page->getId()], $this->locale()));
        self::assertSame('#'.$page->getId(), $this->repository()->section((int) $page->getId(), $this->locale())?->title);
    }

    public function testTheAddressOfAPageIsTheOneTheCoreGivesInTheLanguageAsked(): void
    {
        $page = $this->createPage('Addressed page', published: false);
        $stored = $this->repository()->findOutOfTheBin((int) $page->getId()) ?? self::fail('stored');
        $address = (new \TheliaCMS\Address\TheliaPageAddresses())->current((int) $page->getId(), $this->locale());

        self::assertNotNull($address);
        self::assertStringContainsString((string) $address, $this->repository()->addressOf($stored, $this->locale()));
        self::assertStringNotContainsString((string) $address, $this->repository()->addressOf($stored, 'zz_ZZ'), 'No address in a language the page has none in.');
    }

    public function testTheListIsDrawnWhereTheMovedPageIsNowFilteredOrNot(): void
    {
        $parent = $this->createPage('Shown parent', published: false);
        $other = $this->createPage('Shown other', published: false);
        $page = $this->createPage('Shown page', parent: (int) $parent->getId(), published: false);
        $stored = $this->repository()->findOutOfTheBin((int) $page->getId()) ?? self::fail('stored');
        $presenter = $this->getService(\OpenStudio\CmsBundle\Page\Admin\PageListPresenter::class);
        $lang = \Thelia\Model\Lang::getDefaultLanguage()->getLocale();

        $inside = $presenter->listShowing($stored, new \OpenStudio\CmsBundle\Page\Admin\PageFilters(search: 'Shown', inside: (int) $parent->getId()), $lang);
        $elsewhere = $presenter->listShowing($stored, new \OpenStudio\CmsBundle\Page\Admin\PageFilters(search: 'Shown', inside: (int) $other->getId()), $lang);

        self::assertStringContainsString('edit_locale='.$lang, $inside, 'The list is drawn in the language of the editor.');
        self::assertStringContainsString('edit_locale='.$lang, $elsewhere);
        self::assertStringEndsWith('#'.\OpenStudio\CmsBundle\Page\Admin\PageListPresenter::rowAnchor((int) $page->getId()), $inside, 'Still among the pages of the page it is in: on its own row.');
        self::assertStringEndsWith('#'.\OpenStudio\CmsBundle\Page\Admin\PageListPresenter::rowAnchor((int) $parent->getId()), $elsewhere, 'No longer among them: on the page it went into.');
    }

    public function testTheTrailOfASectionRunsFromTheRootDown(): void
    {
        $root = $this->createPage('Trail root', published: false);
        $middle = $this->createPage('Trail middle', parent: (int) $root->getId(), published: false);
        $leaf = $this->createPage('Trail leaf', parent: (int) $middle->getId(), published: false);

        $section = $this->repository()->section((int) $leaf->getId(), $this->locale());

        self::assertNotNull($section);
        self::assertSame([(int) $root->getId(), (int) $middle->getId()], array_column($section->trail, 'id'));
        self::assertSame(['Trail root', 'Trail middle'], array_column($section->trail, 'title'));
    }

    public function testTheTargetOfTheContentScreenReadsTheDraftOfThePageInItsLanguage(): void
    {
        $page = $this->createPage('Target draft', html: '<h2>Target draft</h2>', published: false);
        $request = $this->getService(\Symfony\Component\HttpFoundation\RequestStack::class)->getMainRequest();
        self::assertNotNull($request);

        $target = $this->getService(\TheliaCMS\Generation\Admin\TheliaContentTargetResolver::class)->resolve($request, (int) $page->getId());

        self::assertStringContainsString('Target draft', (string) $target->draftHtml());
        self::assertNotNull($target->draftDocument());
    }

    private function aTagId(): int
    {
        return $this->getService(\OpenStudio\CmsBundle\Page\PageTagWriter::class)->add('Opened by id '.uniqid())->id;
    }

    public function testASetIsWrittenByIdAndAPageAlreadyAsAskedIsLeftOutOfWhatChanged(): void
    {
        $shown = $this->createPage('Set shown', published: false);
        $hidden = $this->createPage('Set hidden', published: false, visible: false);
        $ids = [(int) $shown->getId(), (int) $hidden->getId(), 999999];

        self::assertSame([(int) $shown->getId()], $this->writer()->setVisibility($ids, false));
        self::assertSame([(int) $hidden->getId(), (int) $shown->getId()], $this->writer()->setVisibility([(int) $hidden->getId(), (int) $shown->getId()], true), 'In the order given.');
        self::assertSame([], $this->writer()->setTag($ids, null), 'No tag to take off.');
        self::assertSame(1, CmsPageQuery::create()->filterById((int) $shown->getId())->filterByVisible(1)->count());
        self::assertSame(0, CmsPageContentQuery::create()->filterByPageId(999999)->count());
    }
}

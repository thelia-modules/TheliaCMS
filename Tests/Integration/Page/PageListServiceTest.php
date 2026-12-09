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
use OpenStudio\CmsBundle\Page\Admin\LinkedPageKind;
use OpenStudio\CmsBundle\Page\Admin\LinkedPagesFinder;
use OpenStudio\CmsBundle\Page\Admin\PageFilters;
use OpenStudio\CmsBundle\Page\Admin\PageListPresenter;
use OpenStudio\CmsBundle\Page\Admin\PageListRow;
use OpenStudio\CmsBundle\Page\Admin\PageStatus;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use TheliaCMS\Locale\TheliaLanguages;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsTag;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * What the services of the list make of the rows the port gives (lot J3c): the page of results and its total, the
 * filters of the screen, the branch that is cut, the title in another language, the pages above, the open branches,
 * the addresses, what the presenter hands to the template and the state of the pages in the drawer of an element.
 *
 * The titles of each case share a word no other page of the site holds, so the cases read their pages alone.
 */
final class PageListServiceTest extends CmsIntegrationTestCase
{
    public function testAPageOfResultsKeepsTheTotalOfAllThePages(): void
    {
        $locale = $this->locale();

        foreach (range(1, PageFilters::PER_PAGE + 1) as $number) {
            $this->createPage(\sprintf('Pagerows %02d', $number), $locale, published: false);
        }

        $first = $this->repository()->results($locale, new PageFilters(search: 'Pagerows'));
        $second = $this->repository()->results($locale, new PageFilters(search: 'Pagerows', page: 2));

        self::assertSame(PageFilters::PER_PAGE + 1, $first->total);
        self::assertCount(PageFilters::PER_PAGE, $first->rows);
        self::assertSame('Pagerows 01', $first->rows[0]->texts->title);
        self::assertSame(PageFilters::PER_PAGE + 1, $second->total, 'The total is the one of all the pages, not of the page shown.');
        self::assertCount(1, $second->rows);
        self::assertSame('Pagerows 51', $second->rows[0]->texts->title, 'The second page starts where the first stopped.');
        self::assertSame([2, 50], [$second->page, $second->perPage]);
    }

    public function testTheFiltersOfTheScreenAreTheOnesTheListKeeps(): void
    {
        $locale = $this->locale();
        $online = $this->createPage('Svcfilter online', $locale);
        $hidden = $this->createPage('Svcfilter hidden', $locale, visible: false);
        $draft = $this->createPage('Svcfilter draft', $locale, published: false);
        $scheduled = $this->createPage('Svcfilter scheduled', $locale);
        $scheduled->setPublishAt(new \DateTimeImmutable('+10 days'))->save();
        $dated = $this->createPage('Svcfilter dated', $locale);
        $dated->setPublishAt(new \DateTimeImmutable('-1 day'))->save();
        $tag = (new CmsTag())->setName('Svcfilter tag');
        $tag->save();
        $tagged = $this->createPage('Svcfilter tagged', $locale);
        $tagged->setTagId($tag->getId())->save();
        $ids = static fn (CmsPage ...$pages): array => array_map(static fn (CmsPage $page): int => (int) $page->getId(), $pages);
        $kept = function (PageFilters $filters, ?\DateTimeInterface $now = null) use ($locale): array {
            $found = array_map(static fn (PageListRow $row): int => $row->id(), $this->repository()->results($locale, $filters, $now)->rows);
            sort($found);

            return $found;
        };
        $sorted = static function (array $ids): array {
            sort($ids);

            return $ids;
        };

        self::assertSame($sorted($ids($draft)), $kept(new PageFilters(search: 'Svcfilter', statuses: [PageStatus::Draft])));
        self::assertSame($sorted($ids($online, $dated, $tagged)), $kept(new PageFilters(search: 'Svcfilter', statuses: [PageStatus::Published])));
        self::assertSame($sorted($ids($scheduled)), $kept(new PageFilters(search: 'Svcfilter', statuses: [PageStatus::Scheduled])));
        self::assertSame($sorted($ids($hidden)), $kept(new PageFilters(search: 'Svcfilter', visible: false)));
        self::assertSame($sorted($ids($online, $draft, $scheduled, $dated, $tagged)), $kept(new PageFilters(search: 'Svcfilter', visible: true)));
        self::assertSame($sorted($ids($tagged)), $kept(new PageFilters(search: 'Svcfilter', tag: (int) $tag->getId())));
        self::assertSame($sorted($ids($online, $hidden, $draft, $scheduled, $dated)), $kept(new PageFilters(search: 'Svcfilter', tag: PageFilters::NO_TAG)), 'No tag: the pages with none.');
        self::assertSame($sorted($ids($scheduled, $dated)), $kept(new PageFilters(search: 'Svcfilter', statuses: [PageStatus::Scheduled]), new \DateTimeImmutable('-2 days')), 'Asked at an instant before its date, the page is scheduled.');
        self::assertSame($sorted($ids($online, $tagged)), $kept(new PageFilters(search: 'Svcfilter', statuses: [PageStatus::Published]), new \DateTimeImmutable('-2 days')));
    }

    public function testABranchLongerThanTheLimitSaysHowManyPagesFollow(): void
    {
        $locale = $this->locale();
        $parent = $this->createPage('Morebranch root', $locale, published: false);

        foreach (range(1, PageFilters::BRANCH_ROWS + 2) as $number) {
            $this->createPage(\sprintf('Morebranch %02d', $number), $locale, parent: (int) $parent->getId(), published: false);
        }

        $rows = array_values(array_filter(
            $this->repository()->branch($locale, new PageFilters(open: [(int) $parent->getId()])),
            static fn (PageListRow $row): bool => $row->page->parent === (int) $parent->getId(),
        ));

        self::assertCount(PageFilters::BRANCH_ROWS, $rows, 'An unfolded branch shows its first pages only.');
        self::assertSame(2, $rows[PageFilters::BRANCH_ROWS - 1]->moreSiblings, 'The last one says how many follow.');
        self::assertSame(0, $rows[0]->moreSiblings);
    }

    public function testARowCarriesItsOtherLanguageItsAncestorsItsOpenStateAndItsAddress(): void
    {
        $locale = $this->locale();
        $other = 'en_US' === $locale ? 'fr_FR' : 'en_US';
        $grand = $this->createPage('Rowfacts grand', $locale);
        $middle = $this->createPage('Rowfacts middle', $other, parent: (int) $grand->getId());
        $leaf = $this->createPage('Rowfacts leaf', $locale, parent: (int) $middle->getId());
        $alone = $this->createPage('Rowfacts other', $locale);
        $second = $this->createPage('Rowfacts leaf two', $locale, parent: (int) $alone->getId());

        $results = $this->repository()->results($locale, new PageFilters(search: 'Rowfacts leaf'))->rows;

        self::assertSame([(int) $leaf->getId(), (int) $second->getId()], array_map(static fn (PageListRow $row): int => $row->id(), $results));
        self::assertSame(['Rowfacts grand', '#'.$middle->getId()], $results[0]->ancestorTitles, 'The pages above, closest last; one with no title in the language is named by its number.');
        self::assertSame([(int) $grand->getId(), (int) $middle->getId()], $results[0]->ancestorIds);
        self::assertSame(['Rowfacts other'], $results[1]->ancestorTitles, 'The pages above of every row, not of the first.');
        self::assertSame('Rowfacts leaf', $results[0]->texts->title);
        self::assertSame('/', substr($results[0]->address, 0, 1));

        $tree = $this->repository()->branch($locale, new PageFilters(open: [(int) $grand->getId()]));
        $byId = [];

        foreach ($tree as $row) {
            $byId[$row->id()] = $row;
        }

        self::assertNull($byId[(int) $middle->getId()]->texts->title, 'No title in the language of the list.');
        self::assertSame('Rowfacts middle', $byId[(int) $middle->getId()]->titleInAnotherLanguage, 'The title the page has in another language.');
        self::assertNull($byId[(int) $grand->getId()]->titleInAnotherLanguage, 'A page with a title in the language needs none.');
        self::assertTrue($byId[(int) $grand->getId()]->isOpen);
        self::assertFalse($byId[(int) $alone->getId()]->isOpen);
        self::assertSame(1, $byId[(int) $middle->getId()]->childCount);
        self::assertSame(1, $byId[(int) $middle->getId()]->depth);
        self::assertStringStartsWith('/', $byId[(int) $grand->getId()]->address, 'The address visitors use, leading slash included.');

        $inOther = array_column(array_map(static fn (PageListRow $row): array => ['id' => $row->id(), 'address' => $row->address], $this->repository()->branch($other, new PageFilters())), 'address', 'id');

        self::assertSame('', $inOther[(int) $alone->getId()], 'A page with no address in a language shows none, not the root of the site.');
    }

    public function testThePresenterHandsTheVisibilityTheTagTheParentAndTheUntranslatedMarkToTheTemplate(): void
    {
        $locale = $this->locale();
        $other = 'en_US' === $locale ? 'fr_FR' : 'en_US';
        $tag = (new CmsTag())->setName('Presenterrows tag');
        $tag->save();
        $parent = $this->createPage('Presenterrows parent', $locale);
        $hidden = $this->createPage('Presenterrows hidden', $locale, parent: (int) $parent->getId(), visible: false);
        $hidden->setTagId($tag->getId())->save();
        $abroad = $this->createPage('Presenterrows abroad', $other);

        $context = $this->getService(PageListPresenter::class)->present(new PageFilters(open: [(int) $parent->getId()]), TheliaLanguages::from($this->language($locale)));
        $rows = array_column($context['rows'], null, 'id');

        self::assertFalse($rows[(int) $hidden->getId()]['visible']);
        self::assertTrue($rows[(int) $parent->getId()]['visible']);
        self::assertSame('Presenterrows tag', $rows[(int) $hidden->getId()]['tag']);
        self::assertNull($rows[(int) $parent->getId()]['tag']);
        self::assertSame((int) $parent->getId(), $rows[(int) $hidden->getId()]['parent_id']);
        self::assertSame(0, $rows[(int) $parent->getId()]['parent_id']);
        self::assertSame('default', $rows[(int) $parent->getId()]['type']);
        self::assertTrue($rows[(int) $abroad->getId()]['is_untranslated'], 'A page written in another language only.');
        self::assertSame('Presenterrows abroad', $rows[(int) $abroad->getId()]['title'], 'Named by its title in the other language.');
        self::assertFalse($rows[(int) $parent->getId()]['is_untranslated']);
        self::assertSame('Presenterrows parent', $rows[(int) $parent->getId()]['title']);
    }

    public function testThePagesOfAnElementCarryTheirStateInTheLanguageAndTheBin(): void
    {
        $locale = $this->locale();
        $other = 'en_US' === $locale ? 'fr_FR' : 'en_US';
        $tag = (new CmsTag())->setName('Linkedrows tag');
        $tag->save();
        $published = $this->createPage('Linkedrows published', $locale);
        $draft = $this->createPage('Linkedrows draft', $locale, published: false);
        $abroad = $this->createPage('Linkedrows abroad', $other);
        $binned = $this->createPage('Linkedrows binned', $locale);

        foreach ([$published, $draft, $abroad, $binned] as $page) {
            $page->setTagId($tag->getId())->save();
        }

        $this->getService(CmsPageWriter::class)->moveToTrash((int) $binned->getId());

        $linked = $this->getService(LinkedPagesFinder::class)->find(LinkedPageKind::Tag, (string) $tag->getId(), $locale);
        self::assertNotNull($linked);
        $byId = [];

        foreach ($linked->shown as $row) {
            $byId[$row->id] = $row;
        }

        self::assertSame(4, $linked->total);
        self::assertSame(PageStatus::Published, $byId[(int) $published->getId()]->status);
        self::assertSame(PageStatus::Draft, $byId[(int) $draft->getId()]->status);
        self::assertSame(PageStatus::Draft, $byId[(int) $abroad->getId()]->status, 'Published in another language: a draft in this one.');
        self::assertSame(PageStatus::Published, $byId[(int) $binned->getId()]->status);
        self::assertTrue($byId[(int) $binned->getId()]->binned);
        self::assertFalse($byId[(int) $published->getId()]->binned);
    }

    private function repository(): CmsPageAdminRepository
    {
        return $this->getService(CmsPageAdminRepository::class);
    }

    private function language(string $locale): Lang
    {
        $lang = LangQuery::create()->findOneByLocale($locale);

        self::assertNotNull($lang, \sprintf('the shop has no language for "%s"', $locale));

        return $lang;
    }
}

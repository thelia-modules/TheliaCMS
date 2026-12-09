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
use OpenStudio\CmsBundle\Page\Admin\PageStatus;
use OpenStudio\CmsBundle\Page\Storage\PageListCriteria;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\Storage\StoredPageContent;
use Propel\Runtime\ActiveQuery\Criteria;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageContentQuery;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Page\PropelPageContentRows;
use TheliaCMS\Page\PropelPageListRows;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The two descriptions of the publication state have to agree.
 *
 * PageStatus::resolve() is the one the rest of the module trusts; the SQL in
 * PageStatusSql exists so the listing can keep only the drafts before it
 * counts them and cuts a page of fifty rows. Two descriptions of one rule agree
 * until somebody changes one of them, so this builds a page in each of the five
 * states and asserts that both answers name the same one.
 */
final class PageStatusSqlTest extends CmsIntegrationTestCase
{
    use ClockSensitiveTrait;

    public function testTheDatabaseAndThePhpNameTheSameStateForEveryPage(): void
    {
        $locale = $this->locale();
        $pages = $this->onePageInEachState($locale);

        self::assertCount(5, $pages, 'the fixture does not cover the five states');

        foreach ($pages as $expected => $page) {
            $state = PageStatus::from($expected);

            $selected = $this->idsSelectedBy($state, $locale);

            self::assertContains(
                (int) $page->getId(),
                $selected,
                \sprintf('the database does not see page #%d as "%s"', $page->getId(), $expected),
            );

            // And the state resolved in PHP is the same one, on the same row.
            self::assertSame(
                $state,
                PageStatus::resolve($this->stored($page), $this->contentOf($page, $locale)),
                \sprintf('PHP does not see page #%d as "%s"', $page->getId(), $expected),
            );
        }
    }

    /** The state is read from the stored rows, as every screen reads it. */
    public function testTheStoredRowsGiveTheStateOfEveryPage(): void
    {
        $locale = $this->locale();
        $pages = $this->onePageInEachState($locale);
        $ended = $this->createPage('Criteria ended', $locale);
        $ended->setUnpublishAt(new \DateTimeImmutable('-1 day'))->save();
        $pages[PageStatus::Unpublished->value.'-ended'] = $ended;
        $contents = new PropelPageContentRows();

        foreach ($pages as $expected => $page) {
            $state = PageStatus::from(explode('-', $expected)[0]);

            self::assertSame($state, PageStatus::resolve($this->stored($page), $contents->find((int) $page->getId(), $locale)), \sprintf('the stored rows do not see page #%d as "%s"', $page->getId(), $expected));
        }

        self::assertSame(PageStatus::Draft, PageStatus::resolve($this->stored($pages[PageStatus::Draft->value]), null), 'No content row: a draft.');
        self::assertSame(PageStatus::Draft, PageStatus::resolveContent(null));
        self::assertSame(PageStatus::Published, PageStatus::resolveContent($contents->find((int) $pages[PageStatus::Published->value]->getId(), $locale)), 'A content alone: online.');
        self::assertSame(PageStatus::ModifiedSincePublish, PageStatus::resolveContent($contents->find((int) $pages[PageStatus::ModifiedSincePublish->value]->getId(), $locale)));
        self::assertSame(PageStatus::Draft, PageStatus::resolveContent($contents->find((int) $pages[PageStatus::Draft->value]->getId(), $locale)), 'A content with no publication: a draft.');
    }

    public function testTheCountersOfTheListAreThePhpStatesOfEveryLivePage(): void
    {
        $locale = $this->locale();
        $repository = $this->getService(CmsPageAdminRepository::class);
        $before = $repository->statusCounts($locale);

        $this->onePageInEachState($locale);
        // Two more drafts, so no state counts the same as another by chance.
        $this->createPage('Criteria second draft', $locale, published: false);
        $this->createPage('Criteria third draft', $locale, published: false);

        // What PHP says of every live page of the site, models and bin out, as
        // the listing shows them.
        $expected = array_fill_keys(array_map(static fn (PageStatus $status): string => $status->value, PageStatus::cases()), 0);

        foreach (CmsPageQuery::create()->filterByDeletedAt(null, Criteria::ISNULL)->filterByModel(0)->find() as $page) {
            ++$expected[PageStatus::resolve($this->stored($page), $this->contentOf($page, $locale))->value];
        }

        $counts = $repository->statusCounts($locale);

        self::assertSame($expected, $counts, 'the counters of the list do not say what PHP says of the pages');
        self::assertSame($before[PageStatus::Draft->value] + 3, $counts[PageStatus::Draft->value], 'the three drafts added are not counted');
    }

    public function testAPageIsSelectedByExactlyOneState(): void
    {
        $locale = $this->locale();
        $pages = $this->onePageInEachState($locale);
        $ids = array_map(static fn (CmsPage $page): int => (int) $page->getId(), $pages);

        foreach (PageStatus::cases() as $state) {
            $selected = array_intersect($this->idsSelectedBy($state, $locale), $ids);

            self::assertCount(
                1,
                $selected,
                \sprintf('"%s" selects %d of the five pages instead of one', $state->value, \count($selected)),
            );
        }
    }

    public function testAPageJustPublishedIsNotModifiedSincePublication(): void
    {
        // The clock is frozen far from the real time: the date of the last
        // edit has to come from the same instant as the publication date, not
        // from a second reading of the clock when the row is saved (a second
        // turning in between made a page read "modified" at once).
        self::mockTime('2020-01-15 10:00:00');
        $locale = $this->locale();
        $page = $this->createPage('Criteria instant', $locale);
        $content = $this->contentOf($page, $locale);

        self::assertEquals($content?->publishedAt, $content?->updatedAt);
        self::assertSame(PageStatus::Published, PageStatus::resolve($this->stored($page), $content));
        self::assertContains((int) $page->getId(), $this->idsSelectedBy(PageStatus::Published, $locale));
        self::assertNotContains((int) $page->getId(), $this->idsSelectedBy(PageStatus::ModifiedSincePublish, $locale));
    }

    public function testAskingForSeveralStatesSelectsTheirUnion(): void
    {
        $locale = $this->locale();
        $pages = $this->onePageInEachState($locale);

        $selected = $this->idsSelectedByAny([PageStatus::Draft, PageStatus::Scheduled], $locale);

        self::assertContains((int) $pages[PageStatus::Draft->value]->getId(), $selected);
        self::assertContains((int) $pages[PageStatus::Scheduled->value]->getId(), $selected);
        self::assertNotContains((int) $pages[PageStatus::Published->value]->getId(), $selected);
    }

    public function testAskingForNoStateSelectsEverything(): void
    {
        $locale = $this->locale();
        $page = $this->createPage('Criteria no filter', $locale);

        self::assertContains((int) $page->getId(), $this->idsSelectedByAny([], $locale));
    }

    /**
     * One page in each of the five states, keyed by the state it is meant to be in.
     *
     * @return array<string, CmsPage>
     */
    private function onePageInEachState(string $locale): array
    {
        $now = new \DateTimeImmutable();

        $draft = $this->createPage('Criteria draft', $locale, published: false);

        $published = $this->createPage('Criteria published', $locale);

        $scheduled = $this->createPage('Criteria scheduled', $locale);
        $scheduled->setPublishAt($now->modify('+10 days'))->save();

        $unpublished = $this->createPage('Criteria unpublished', $locale, visible: false);

        $modified = $this->createPage('Criteria modified', $locale);
        // Touched after the snapshot went live: what visitors see is no longer
        // what the editor last saved.
        CmsPageContentQuery::create()->filterByPageId($modified->getId())->filterByLocale($locale)->findOne()
            ?->setDraftHtml('<p>rewritten</p>')
            ->setUpdatedAt($now->modify('+1 hour'))
            ->save();

        return [
            PageStatus::Draft->value => $draft,
            PageStatus::Published->value => $published,
            PageStatus::Scheduled->value => $scheduled,
            PageStatus::Unpublished->value => $unpublished,
            PageStatus::ModifiedSincePublish->value => $modified,
        ];
    }

    /**
     * @return list<int>
     */
    private function idsSelectedBy(PageStatus $state, string $locale): array
    {
        return $this->idsSelectedByAny([$state], $locale);
    }

    /**
     * @param list<PageStatus> $states
     *
     * @return list<int>
     */
    private function idsSelectedByAny(array $states, string $locale): array
    {
        $listing = new PropelPageListRows();
        $criteria = new PageListCriteria(now: new \DateTimeImmutable(), statuses: $states);

        return array_map(static fn ($listed): int => $listed->page->id, $listing->matching($locale, $criteria, 0, 100000));
    }

    private function stored(CmsPage $page): StoredPage
    {
        return (new PropelPageRows())->find((int) $page->getId()) ?? self::fail('The page is not stored.');
    }

    private function contentOf(CmsPage $page, string $locale): ?StoredPageContent
    {
        return (new PropelPageContentRows())->find((int) $page->getId(), $locale);
    }
}

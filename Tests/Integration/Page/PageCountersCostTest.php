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
use OpenStudio\CmsBundle\Page\Admin\PageFilters;
use OpenStudio\CmsBundle\Page\PageTagRepository;
use OpenStudio\CmsBundle\Page\PageTagWriter;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use TheliaCMS\Dashboard\ShowcaseStats;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Integration\CountsStatements;

/**
 * What the counters, the bin and the pages of a tag or of a type cost, counted rather than assumed: each read is
 * measured on a small site and on one three times the size, and the two must cost the same statements.
 */
final class PageCountersCostTest extends CmsIntegrationTestCase
{
    use CountsStatements;

    public function testTheCountersAndTheBinCostOneStatementWhateverTheNumberOfPages(): void
    {
        $repository = $this->getService(CmsPageAdminRepository::class);
        $locale = $this->locale();

        $this->site(2, $locale);
        $small = $this->measures($repository, $locale);
        $this->site(6, $locale);
        $big = $this->measures($repository, $locale);

        self::assertSame(['live' => 1, 'bin' => 1, 'children' => 1, 'bin list' => 1, 'bin search' => 1], $small);
        self::assertSame($small, $big, 'a counter or the bin costs more on a bigger site: something is asked per page');
    }

    public function testTheDescendantsCostOneStatementPerLevel(): void
    {
        $repository = $this->getService(CmsPageAdminRepository::class);
        $locale = $this->locale();
        $top = $this->createPage('Level 0', $locale);
        $one = $this->createPage('Level 1', $locale, (int) $top->getId());
        $binned = $this->createPage('Level 1 bis', $locale, (int) $top->getId());
        $this->writer()->moveToTrash((int) $binned->getId());
        $two = $this->createPage('Level 2', $locale, (int) $one->getId());
        $this->createPage('Level 3', $locale, (int) $two->getId());

        $ids = [];
        $cost = $this->statementsFor(static function () use ($repository, $top, &$ids): void {
            $ids = $repository->descendantIds((int) $top->getId());
        });

        self::assertCount(4, $ids, 'The bin is part of the pages under a page.');
        self::assertContains((int) $binned->getId(), $ids);
        self::assertSame(4, $cost, 'one statement for each of the three levels, and the last one, which finds nobody');
    }

    public function testThePagesOfATagAndOfATypeCostOneStatementEach(): void
    {
        $tags = $this->getService(PageTagRepository::class);
        $types = $this->getService(PageTypeRepository::class);
        $tag = $this->getService(PageTagWriter::class)->add('Costly tag');

        $older = $this->getService(PageTagWriter::class)->add('Costly older tag');
        CmsPageQuery::create()->filterById((int) $this->createPage('Older tagged')->getId())->update(['TagId' => $older->id]);

        $total = 0;

        foreach ([2, 6] as $pages) {
            foreach (range(1, $pages) as $number) {
                CmsPageQuery::create()->filterById((int) $this->createPage('Tagged '.$pages.'-'.$number)->getId())->update(['TagId' => $tag->id]);
            }

            $total += $pages;
            self::assertSame($total, $tags->countPagesOf($tag));
            self::assertSame(1, $tags->countPagesOf($older), 'Each tag has its own count.');
            self::assertSame(
                ['pages of the tag' => 1, 'count of the tag' => 1, 'counts by tag' => 1, 'pages of the type' => 1, 'count of the type' => 1, 'counts by type' => 1],
                [
                    'pages of the tag' => $this->statementsFor(static fn () => $tags->pageIdsOf($tag)),
                    'count of the tag' => $this->statementsFor(static fn () => $tags->countPagesOf($tag)),
                    'counts by tag' => $this->statementsFor(static fn () => $tags->pageCountsByTag()),
                    'pages of the type' => $this->statementsFor(static fn () => $types->pageIdsOfType('default')),
                    'count of the type' => $this->statementsFor(static fn () => $types->countPagesOfType('default')),
                    'counts by type' => $this->statementsFor(static fn () => $types->pageCountsByType()),
                ],
            );
        }
    }

    public function testTheBinAndTheLivePagesAreCountedApart(): void
    {
        $repository = $this->getService(CmsPageAdminRepository::class);
        $live = $repository->countLive();
        $bin = $repository->countInTrash();

        $pages = [$this->createPage('Counted apart 1'), $this->createPage('Counted apart 2'), $this->createPage('Counted apart 3')];
        $this->writer()->moveToTrash((int) $pages[0]->getId());
        $this->writer()->moveToTrash((int) $pages[1]->getId());

        self::assertSame(1, $repository->countLive() - $live);
        self::assertSame(2, $repository->countInTrash() - $bin);
    }

    public function testTheStatesAreCountedAtTheInstantGiven(): void
    {
        $repository = $this->getService(CmsPageAdminRepository::class);
        $locale = $this->locale();
        $later = new \DateTimeImmutable('+2 days');
        $now = new \DateTimeImmutable();
        $nowBefore = $repository->statusCounts($locale, $now);
        $laterBefore = $repository->statusCounts($locale, $later);

        $page = $this->createPage('Online for a day', $locale);
        CmsPageQuery::create()->filterById((int) $page->getId())->update(['UnpublishAt' => new \DateTimeImmutable('+1 day')]);

        $nowAfter = $repository->statusCounts($locale, $now);
        $laterAfter = $repository->statusCounts($locale, $later);

        self::assertSame(1, $nowAfter['published'] - $nowBefore['published'], 'Online now.');
        self::assertSame(1, $laterAfter['unpublished'] - $laterBefore['unpublished'], 'Gone two days from now: the instant is the one given.');
        self::assertSame(0, $laterAfter['published'] - $laterBefore['published']);
    }

    public function testTheDashboardCostsTheSameOnASmallSiteAndOnABigOne(): void
    {
        $stats = $this->getService(ShowcaseStats::class);
        $locale = $this->locale();

        $this->site(2, $locale);
        $stats->collect($locale);
        $small = $this->statementsFor(static fn () => $stats->collect($locale));
        $this->site(6, $locale);
        $big = $this->statementsFor(static fn () => $stats->collect($locale));

        // 13 on main and at lot J3d; 9 since the published counts are read for every language at once (lot J3e).
        self::assertSame(9, $small);
        self::assertSame($small, $big, 'the counters of the dashboard cost more on a bigger site');
    }

    /**
     * @return array<string, int>
     */
    private function measures(CmsPageAdminRepository $repository, string $locale): array
    {
        // The first read of the bin loads the settings it keeps the retention in: not the cost of the bin.
        $repository->trash($locale);

        return [
            'live' => $this->statementsFor(static fn () => $repository->countLive()),
            'bin' => $this->statementsFor(static fn () => $repository->countInTrash()),
            'children' => $this->statementsFor(static fn () => $repository->branchingPageIds()),
            'bin list' => $this->statementsFor(static fn () => $repository->trash($locale)),
            'bin search' => $this->statementsFor(static fn () => $repository->trash($locale, new PageFilters(search: 'Counted'))),
        ];
    }

    private function site(int $pages, string $locale): void
    {
        static $run = 0;
        ++$run;

        foreach (range(1, $pages) as $number) {
            $page = $this->createPage(\sprintf('Counted %d-%d', $run, $number), $locale);
            $this->createPage(\sprintf('Counted child %d-%d', $run, $number), $locale, (int) $page->getId());
            $this->writer()->moveToTrash((int) $this->createPage(\sprintf('Counted bin %d-%d', $run, $number), $locale)->getId());
        }
    }
}

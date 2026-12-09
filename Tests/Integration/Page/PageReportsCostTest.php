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

use OpenStudio\CmsBundle\Content\Admin\SectionUsageFinder;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Content\Site\SiteComponentUsage;
use OpenStudio\CmsBundle\Content\Site\SiteComponentValidator;
use OpenStudio\CmsBundle\Content\Site\SitePropReader;
use OpenStudio\CmsBundle\Install\LegalPageTemplates;
use OpenStudio\CmsBundle\Page\Admin\PageFilters;
use OpenStudio\CmsBundle\Page\Admin\PageListPresenter;
use OpenStudio\CmsBundle\Page\FoundPageNamer;
use OpenStudio\CmsBundle\Page\PublishedAccessibilityFinder;
use OpenStudio\CmsBundle\Page\SampleTextPageFinder;
use OpenStudio\CmsBundle\Page\StalePages;
use OpenStudio\CmsBundle\Partial\Catalogue\PickablePages;
use OpenStudio\CmsBundle\Tests\Support\Component\PriceTable;
use Thelia\Model\Lang;
use TheliaCMS\Dashboard\ShowcaseStats;
use TheliaCMS\Locale\TheliaLanguages;
use TheliaCMS\Model\CmsPageContentQuery;
use TheliaCMS\Model\Map\CmsPageContentTableMap;
use TheliaCMS\Model\Map\CmsPageI18nTableMap;
use TheliaCMS\Model\Map\CmsPageTableMap;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Integration\CountsStatements;

/**
 * What each report over the content of the pages costs, in statements, on a fixed set of pages: the figures are
 * those of the reports before they went behind the port, a report must cost the same or less (a read that turns into one
 * statement per page, or per language, shows here).
 */
final class PageReportsCostTest extends CmsIntegrationTestCase
{
    use CountsStatements;

    /**
     * Statements of each report on the set of `pages()`: on `main` at 1110e970 (var/measure/costs-4j3e-before.json), then
     * on the code of lot J3e (var/measure/costs-4j3e-after1.json, kept equal by this test on the final code). A report costs no more than the second figure,
     * which is no more than the first: lower it when a read gets cheaper, never raise it.
     *
     * @var array<string, array{int, int}> before, after
     */
    private const array COSTS = [
        'component breakages' => [5, 3],
        'component drafts' => [1, 1],
        'section counts' => [2, 2],
        'sample text' => [4, 3],
        'namer' => [4, 2],
        'picker search' => [1, 1],
        'picker total' => [1, 1],
        'picker find' => [1, 1],
        'stale ids' => [1, 1],
        'stale counts' => [1, 1],
        'accessibility' => [5, 3],
        'list' => [26, 23],
        'dashboard' => [13, 9],
    ];

    public function testEachReportCostsNoMoreThanItDidBeforeTheStoragePort(): void
    {
        $this->pages();
        $locale = $this->locale();
        $renamed = PriceTable::renamingThePlanName();
        $schema = (new SitePropReader())->read($renamed->props);
        $reports = [
            'component breakages' => fn () => $this->getService(SiteComponentUsage::class)->breakages($renamed, $schema),
            'component drafts' => fn () => $this->getService(SiteComponentUsage::class)->drafts('cms:richtext'),
            'section counts' => fn () => $this->getService(SectionUsageFinder::class)->pageCounts(),
            'sample text' => fn () => $this->getService(SampleTextPageFinder::class)->publishedPagesStillHoldingSampleText($locale),
            'namer' => fn () => $this->getService(FoundPageNamer::class)->named([['id' => $this->ids[0], 'locale' => $locale], ['id' => $this->ids[1], 'locale' => 'en_US']], $locale),
            'picker search' => fn () => $this->getService(PickablePages::class)->search('Report', $locale),
            'picker total' => fn () => $this->getService(PickablePages::class)->total('Report', $locale),
            'picker find' => fn () => $this->getService(PickablePages::class)->find($this->ids[0], $locale),
            'stale ids' => fn () => $this->getService(StalePages::class)->ids($locale, $this->ids),
            'stale counts' => fn () => $this->getService(StalePages::class)->counts(),
            'accessibility' => fn () => $this->getService(PublishedAccessibilityFinder::class)->publishedPagesWithProblems($locale),
            'list' => fn () => $this->getService(PageListPresenter::class)->present(new PageFilters(foldChosen: true), TheliaLanguages::from(Lang::getDefaultLanguage())),
            'dashboard' => fn () => $this->getService(ShowcaseStats::class)->collect($locale),
        ];
        $measured = [];

        foreach ($reports as $name => $report) {
            $report();
            $this->forgetWhatWasRead([CmsPageTableMap::class, CmsPageContentTableMap::class, CmsPageI18nTableMap::class]);
            $measured[$name] = $this->statementsFor($report);
        }

        foreach (self::COSTS as $name => [$before, $after]) {
            self::assertLessThanOrEqual($before, $after, $name.': the figure of the code is above the one of main');
            self::assertGreaterThan(0, $measured[$name], $name.': nothing was measured');
            self::assertLessThanOrEqual($after, $measured[$name], \sprintf('"%s" costs %d statements, it cost %d on main and %d at lot J3e', $name, $measured[$name], $before, $after));
        }
    }

    /** @var list<int> */
    private array $ids = [];

    private function pages(): void
    {
        $site = $this->getService(SiteComponentRepository::class);
        $site->save((new SiteComponentValidator())->validate(PriceTable::component()), SiteComponentRepository::STATUS_READY);

        foreach (['Report one', 'Report two', 'Report three'] as $title) {
            $page = $this->createPage($title, html: '<h2>'.$title.'</h2><img src="/x.jpg" alt=""><a href="/a"></a>');
            $this->writer()->saveContent((int) $page->getId(), $this->locale(), new Document([
                new Section('plans', 'Site:PriceTable', ['plans' => [['name' => 'Studio', 'price' => '40 €']]]),
            ]));
            $this->ids[] = (int) $page->getId();
        }

        foreach (CmsPageContentQuery::create()->filterByPageId($this->ids[0])->filterByLocale($this->locale())->find() as $content) {
            $content->setPublishedHtml(LegalPageTemplates::html(LegalPageTemplates::PAGES['legal-notice']['fr_FR']).'<img src="/x.jpg" alt="">')->save();
        }
    }
}

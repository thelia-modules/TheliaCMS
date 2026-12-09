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

namespace TheliaCMS\Dashboard;

use OpenStudio\CmsBundle\Form\Storage\SubmissionRows;
use OpenStudio\CmsBundle\Page\StalePages;
use OpenStudio\CmsBundle\Page\Storage\ChangedPage;
use OpenStudio\CmsBundle\Page\Storage\PageListRows;
use OpenStudio\CmsBundle\Page\Storage\PageReportRows;
use Thelia\Model\LangQuery;

/**
 * What somebody running a showcase site opens the back office to find out.
 *
 * The dashboard of the core counts orders and turnover, which on a site with no
 * shop is a screen of zeros. These are the numbers that mean something instead:
 * how many people wrote in, what was changed last, and whether the site is
 * finished in every language it claims to speak.
 */
final readonly class ShowcaseStats
{
    private const int RECENT_DAYS = 30;
    private const int RECENT_PAGES = 5;

    public function __construct(
        private StalePages $stalePages,
        private SubmissionRows $submissions,
        private PageListRows $listing,
        private PageReportRows $reports,
    ) {
    }

    /**
     * @return array{
     *     submissions_recent: int,
     *     submissions_total: int,
     *     recent_days: int,
     *     pages_published: int,
     *     pages_draft: int,
     *     recent_pages: list<array{id: int, title: string, updated_at: ?\DateTimeInterface}>,
     *     completeness: list<array{locale: string, language_id: int, title: string, published: int, total: int, stale: int}>,
     * }
     */
    public function collect(string $locale): array
    {
        $since = (new \DateTimeImmutable())->modify('-'.self::RECENT_DAYS.' days');
        $published = $this->reports->publishedPageCount();

        return [
            'submissions_recent' => $this->submissions->countSince($since),
            'submissions_total' => $this->submissions->countAll(),
            'recent_days' => self::RECENT_DAYS,
            'pages_published' => $published,
            'pages_draft' => $this->listing->countLive() - $published,
            'recent_pages' => $this->recentPages($locale),
            'completeness' => $this->completeness(),
        ];
    }

    /**
     * @return list<array{id: int, title: string, updated_at: ?\DateTimeInterface}>
     */
    private function recentPages(string $locale): array
    {
        return array_map(
            static fn (ChangedPage $page): array => [
                'id' => $page->id,
                'title' => (string) ($page->title ?: '#'.$page->id),
                'updated_at' => $page->updatedAt,
            ],
            $this->reports->lastChanged($locale, self::RECENT_PAGES),
        );
    }

    /**
     * How much of the site exists in each language.
     *
     * A page written in French and never translated is invisible to half the
     * visitors of a bilingual site, and nothing else in the back office says so.
     *
     * @return list<array{locale: string, language_id: int, title: string, published: int, total: int, stale: int}>
     */
    private function completeness(): array
    {
        $total = $this->listing->countLive();
        $stale = $this->stalePages->counts();
        $published = $this->reports->publishedCountsByLocale();
        $rows = [];

        foreach (LangQuery::create()->filterByActive(1)->orderByPosition()->find() as $lang) {
            $locale = (string) $lang->getLocale();

            $rows[] = [
                'locale' => $locale,
                'language_id' => (int) $lang->getId(),
                'title' => (string) $lang->getTitle(),
                'published' => $published[$locale] ?? 0,
                'total' => $total,
                // Written from another language whose draft changed since.
                'stale' => $stale[$locale] ?? 0,
            ];
        }

        return $rows;
    }
}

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

namespace TheliaCMS\Page;

use OpenStudio\CmsBundle\Page\Storage\PageSearchHit;
use OpenStudio\CmsBundle\Page\Storage\PageSearchHits;
use OpenStudio\CmsBundle\Page\Storage\PageSearchRows;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Storage\SupplementaryCharacters;
use Propel\Runtime\Propel;
use TheliaCMS\Model\CmsPageSearch;
use TheliaCMS\Model\CmsPageSearchQuery;
use TheliaCMS\Model\Map\CmsPageSearchTableMap;

/**
 * The search of the site on Thelia: `MATCH ... AGAINST` over `cms_page_search`, joined to the page, its content and
 * its texts, in raw SQL (no model holds a score).
 *
 * The text of the index is written by a guarded model, so a four-byte character sits in it as `&#N;`: the expression
 * is written the same way, and the title and the text come back decoded.
 */
final readonly class PropelPageSearchRows implements PageSearchRows
{
    public function search(string $expression, string $locale, \DateTimeInterface $now, int $limit, int $offset): PageSearchHits
    {
        $connection = Propel::getConnection('TheliaMain');
        $bound = StoredTime::of($now);
        $terms = (string) SupplementaryCharacters::toNumericReferences($expression);

        // The rules of what is online are repeated here rather than filtered in PHP afterwards: paging over rows that
        // are then dropped gives pages with three results and pages with none.
        $where = <<<'SQL'
            FROM cms_page_search s
            INNER JOIN cms_page p ON p.id = s.page_id
            INNER JOIN cms_page_content c ON c.page_id = s.page_id AND c.locale = s.locale
            LEFT JOIN cms_page_i18n i ON i.id = s.page_id AND i.locale = s.locale
            WHERE s.locale = :locale
              AND MATCH (s.content) AGAINST (:terms IN BOOLEAN MODE)
              AND p.deleted_at IS NULL
              AND p.visible = 1
              AND p.model = 0
              AND (p.publish_at IS NULL OR p.publish_at <= :now)
              AND (p.unpublish_at IS NULL OR p.unpublish_at > :now2)
              AND c.published_at IS NOT NULL
              AND c.published_html IS NOT NULL
              AND COALESCE(i.noindex, 0) = 0
            SQL;

        $bindings = ['locale' => $locale, 'terms' => $terms, 'now' => $bound, 'now2' => $bound];

        $count = $connection->prepare('SELECT COUNT(*) '.$where);
        $count->execute($bindings);
        $total = (int) $count->fetchColumn();

        if (0 === $total) {
            return new PageSearchHits(0, []);
        }

        $statement = $connection->prepare(
            'SELECT s.page_id, i.title, s.content, MATCH (s.content) AGAINST (:terms2 IN BOOLEAN MODE) AS score '
            .$where
            .' ORDER BY score DESC, i.title ASC, s.page_id ASC LIMIT '.max(0, $limit).' OFFSET '.max(0, $offset)
        );
        $statement->execute($bindings + ['terms2' => $terms]);

        $hits = [];

        foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $hits[] = new PageSearchHit(
                (int) $row['page_id'],
                (string) SupplementaryCharacters::fromNumericReferences((string) ($row['title'] ?? '')),
                (string) SupplementaryCharacters::fromNumericReferences((string) $row['content']),
            );
        }

        return new PageSearchHits($total, $hits);
    }

    public function remove(int $pageId): void
    {
        CmsPageSearchQuery::create()->filterByPageId($pageId)->delete();
        CmsPageSearchTableMap::clearInstancePool();
    }

    public function index(int $pageId, string $locale, string $text): void
    {
        $row = CmsPageSearchQuery::create()->filterByPageId($pageId)->filterByLocale($locale)->findOne()
            ?? (new CmsPageSearch())->setPageId($pageId)->setLocale($locale);

        try {
            $row->setContent($text)->save();
        } catch (\Throwable $throwable) {
            // The pooled instance holds what was refused: a later read of the request must see the table.
            CmsPageSearchTableMap::removeInstanceFromPool($row);

            throw $throwable;
        }
    }

    public function textOf(int $pageId, string $locale): ?string
    {
        $texts = CmsPageSearchQuery::create()->filterByPageId($pageId)->filterByLocale($locale)->select(['Content'])->find()->toArray();

        return isset($texts[0]) ? SupplementaryCharacters::fromNumericReferences((string) $texts[0]) : null;
    }
}

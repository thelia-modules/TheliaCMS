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

use OpenStudio\CmsBundle\Page\Admin\PageStatus;
use OpenStudio\CmsBundle\Page\Storage\AdminListedPage;
use OpenStudio\CmsBundle\Page\Storage\PageListCriteria;
use OpenStudio\CmsBundle\Page\Storage\PageListRows;
use OpenStudio\CmsBundle\Page\Storage\PageListSql;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;
use OpenStudio\CmsBundle\Page\Storage\StoredPageContent;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Storage\SupplementaryCharacters;
use Propel\Runtime\Propel;

/**
 * The back-office list of the pages on Thelia: the statements of PageListSql, run on the connection of the models
 * (the instance pool is never read nor filled: no object is built). The columns of `cms_page` and `cms_page_i18n` are
 * read as the table holds them, so each text is decoded here by SupplementaryCharacters::fromNumericReferences(), and
 * the search text is spelled out the way the models store it, so a title with a four-byte character is found.
 */
final readonly class PropelPageListRows implements PageListRows
{
    /** The name of an administrator of Thelia, null when the account is gone: the login stands for an empty name. */
    private const string AUTHOR_NAME = "CASE WHEN `author`.`login` IS NULL THEN NULL WHEN TRIM(CONCAT_WS(' ', `author`.`firstname`, `author`.`lastname`)) = '' THEN `author`.`login` ELSE TRIM(CONCAT_WS(' ', `author`.`firstname`, `author`.`lastname`)) END";

    public function tree(string $locale, array $parents): array
    {
        if ([] === $parents) {
            return [];
        }

        $byParent = [];

        foreach ($this->rows(...PageListSql::tree($locale, array_values(array_unique($parents)))) as $row) {
            $page = self::listed($row, $locale);
            $byParent[$page->page->parent][] = $page;
        }

        return $byParent;
    }

    public function matching(string $locale, PageListCriteria $criteria, int $offset, int $limit): array
    {
        return array_map(static fn (array $row): AdminListedPage => self::listed($row, $locale), $this->rows(...PageListSql::matching($locale, $this->encoded($criteria), $offset, $limit)));
    }

    public function countMatching(string $locale, PageListCriteria $criteria): int
    {
        return $this->scalar(...PageListSql::count($locale, $this->encoded($criteria)));
    }

    public function contentsOf(array $ids, string $locale): array
    {
        $ids = array_values(array_unique($ids));

        if ([] === $ids) {
            return [];
        }

        $contents = [];

        foreach ($this->rows(...PageListSql::contents($ids, $locale)) as $row) {
            $contents[(int) $row['page_id']] = new StoredPageContent(
                (int) $row['id'],
                (int) $row['page_id'],
                (string) self::text($row['locale']),
                self::text($row['draft_document']),
                self::text($row['draft_html']),
                self::text($row['published_document']),
                self::text($row['published_html']),
                self::date($row['published_at']),
                self::number($row['draft_updated_by']),
                (int) $row['draft_version'],
                self::text($row['draft_provenance']),
                self::text($row['published_provenance']),
                self::text($row['translated_from']),
                self::text($row['source_fingerprint']),
                self::date($row['created_at']),
                self::date($row['updated_at']),
            );
        }

        return $contents;
    }

    public function titlesInOtherLanguages(array $ids, string $locale): array
    {
        $ids = array_values(array_unique($ids));

        if ([] === $ids) {
            return [];
        }

        $titles = [];

        foreach ($this->rows(...PageListSql::otherTitles($ids, $locale)) as $row) {
            $title = trim((string) self::text($row['title']));
            $id = (int) $row['id'];

            if ('' !== $title && !isset($titles[$id])) {
                $titles[$id] = $title;
            }
        }

        return $titles;
    }

    public function ancestorTitles(array $ids, string $locale): array
    {
        $pending = array_fill_keys($ids, true);
        unset($pending[0]);
        $known = [];

        while ([] !== $pending) {
            $found = $this->rows(...PageListSql::ancestors(array_keys($pending), $locale));
            $pending = [];

            foreach ($found as $row) {
                $id = (int) $row['id'];

                if (isset($known[$id])) {
                    continue;
                }

                $known[$id] = ['parent' => (int) $row['parent'], 'title' => self::text($row['title'])];

                if ($known[$id]['parent'] > 0 && !isset($known[$known[$id]['parent']])) {
                    $pending[$known[$id]['parent']] = true;
                }
            }
        }

        return $known;
    }

    public function binned(string $locale, string $search = ''): array
    {
        return array_map(
            static fn (array $row): AdminListedPage => self::listed($row, $locale),
            $this->rows(...PageListSql::binned($locale, (string) SupplementaryCharacters::toNumericReferences($search))),
        );
    }

    public function countInTrash(): int
    {
        return $this->scalar(...PageListSql::countOrdinary(true));
    }

    public function countLive(): int
    {
        return $this->scalar(...PageListSql::countOrdinary(false));
    }

    public function statusCounts(string $locale, \DateTimeInterface $now): array
    {
        $row = $this->rows(...PageListSql::statusCounts($locale, $now))[0] ?? [];
        $counts = [];

        foreach (PageStatus::cases() as $status) {
            $counts[$status->value] = (int) ($row[PageListSql::statusColumn($status)] ?? 0);
        }

        return $counts;
    }

    public function childCounts(): array
    {
        $counts = [];

        foreach ($this->rows(...PageListSql::childCounts()) as $row) {
            $counts[(int) $row['parent']] = (int) $row['children'];
        }

        return $counts;
    }

    public function authors(): array
    {
        $authors = [];

        foreach ($this->rows(...PageListSql::authors('admin', self::AUTHOR_NAME)) as $row) {
            $authors[(int) $row['id']] = self::text($row['name']);
        }

        return $authors;
    }

    public function idsOfTag(int $tagId): array
    {
        return array_map(static fn (array $row): int => (int) $row['id'], $this->rows(...PageListSql::idsOfTag($tagId)));
    }

    public function idsOfType(string $code): array
    {
        return array_map(static fn (array $row): int => (int) $row['id'], $this->rows(...PageListSql::idsOfType($code)));
    }

    public function countsByTag(): array
    {
        $counts = [];

        foreach ($this->rows(...PageListSql::countsByTag()) as $row) {
            $counts[(int) $row['tag_id']] = (int) $row['pages'];
        }

        return $counts;
    }

    public function countsByType(): array
    {
        $counts = [];

        foreach ($this->rows(...PageListSql::countsByType()) as $row) {
            $counts[(string) $row['page_type']] = (int) $row['pages'];
        }

        return $counts;
    }

    public function modelIdsByType(): array
    {
        $ids = [];

        foreach ($this->rows(...PageListSql::modelIdsByType()) as $row) {
            $ids[(string) $row['page_type']] = (int) $row['id'];
        }

        return $ids;
    }

    private function encoded(PageListCriteria $criteria): PageListCriteria
    {
        return $criteria->withSearch((string) SupplementaryCharacters::toNumericReferences($criteria->search));
    }

    /**
     * @param list<string> $bindings
     */
    private function scalar(string $sql, array $bindings): int
    {
        $statement = Propel::getConnection('TheliaMain')->prepare($sql);
        $statement->execute($bindings);

        return (int) $statement->fetchColumn();
    }

    /**
     * @param list<string> $bindings
     *
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql, array $bindings): array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare($sql);
        $statement->execute($bindings);

        return $statement->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function listed(array $row, string $locale): AdminListedPage
    {
        return new AdminListedPage(
            new StoredPage(
                (int) $row['id'],
                (int) $row['parent'],
                (int) $row['position'],
                (int) $row['visible'],
                (string) self::text($row['page_type']),
                (int) $row['model'],
                self::text($row['content_kind']),
                (int) $row['title_band'],
                self::text($row['fields']),
                self::number($row['image_id']),
                self::number($row['tag_id']),
                self::date($row['publish_at']),
                self::date($row['unpublish_at']),
                self::date($row['deleted_at']),
                self::number($row['created_by']),
                self::number($row['updated_by']),
                self::date($row['created_at']),
                self::date($row['updated_at']),
            ),
            new StoredPageTexts($locale, self::text($row['text_title'])),
        );
    }

    private static function text(mixed $value): ?string
    {
        return null === $value ? null : SupplementaryCharacters::fromNumericReferences((string) $value);
    }

    private static function number(mixed $value): ?int
    {
        return null === $value ? null : (int) $value;
    }

    private static function date(mixed $value): ?\DateTimeImmutable
    {
        return null === $value ? null : StoredTime::read((string) $value);
    }
}

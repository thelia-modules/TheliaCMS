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

use OpenStudio\CmsBundle\Page\Storage\ChangedPage;
use OpenStudio\CmsBundle\Page\Storage\PageContentDocuments;
use OpenStudio\CmsBundle\Page\Storage\PageReportRows;
use OpenStudio\CmsBundle\Page\Storage\PageReportSql;
use OpenStudio\CmsBundle\Page\Storage\PublishedPageHtml;
use OpenStudio\CmsBundle\Page\Storage\StoredPageContent;
use OpenStudio\CmsBundle\Page\Storage\TranslatedPageContent;
use OpenStudio\CmsBundle\Partial\Catalogue\PickableItem;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Storage\SupplementaryCharacters;
use Propel\Runtime\Propel;

/**
 * The reports over the pages on Thelia: the statements of PageReportSql, run on the connection of the models (the
 * instance pool is never read nor filled: no object is built). The columns are read as the tables hold them, so each
 * text is decoded here by SupplementaryCharacters::fromNumericReferences(), and a text searched is spelled out the way
 * the models store it, so a four-byte character is found.
 */
final readonly class PropelPageReportRows implements PageReportRows
{
    public function documentsHolding(string $text): array
    {
        return $this->documentsOf(PageReportSql::documentsHolding((string) SupplementaryCharacters::toNumericReferences($text)));
    }

    public function documents(): array
    {
        return $this->documentsOf(PageReportSql::documents());
    }

    public function contentsOutOfTheBin(): array
    {
        return array_map(
            static fn (array $row): StoredPageContent => new StoredPageContent(
                (int) $row['id'],
                (int) $row['page_id'],
                (string) $row['locale'],
                self::text($row['draft_document']),
                self::text($row['draft_html']),
                self::text($row['published_document']),
                self::text($row['published_html']),
                null === $row['published_at'] ? null : StoredTime::read((string) $row['published_at']),
                null === $row['draft_updated_by'] ? null : (int) $row['draft_updated_by'],
                (int) $row['draft_version'],
                self::text($row['draft_provenance']),
                self::text($row['published_provenance']),
                self::text($row['translated_from']),
                self::text($row['source_fingerprint']),
                null === $row['created_at'] ? null : StoredTime::read((string) $row['created_at']),
                null === $row['updated_at'] ? null : StoredTime::read((string) $row['updated_at']),
            ),
            $this->rows(...PageReportSql::contentsOutOfTheBin()),
        );
    }

    public function publishedHtmlHolding(array $words): array
    {
        if ([] === $words) {
            return [];
        }

        return $this->htmlOf(PageReportSql::publishedHtmlHolding(array_map(static fn (string $word): string => (string) SupplementaryCharacters::toNumericReferences($word), $words)));
    }

    public function publishedHtmlWithImagesOrLinks(\DateTimeInterface $now, int $offset, int $limit): array
    {
        return $this->htmlOf(PageReportSql::publishedHtmlWithImagesOrLinks($now, $offset, $limit));
    }

    public function translatedWithSource(?string $locale, ?array $pageIds): array
    {
        if ([] === $pageIds) {
            return [];
        }

        $translated = [];

        foreach ($this->rows(...PageReportSql::translatedWithSource($locale, $pageIds)) as $row) {
            $header = [];

            foreach (TranslatedPageContent::HEADER as $column) {
                $header[$column] = self::text($row['source_'.$column]);
            }

            $translated[] = new TranslatedPageContent(
                (int) $row['page_id'],
                (string) $row['locale'],
                (string) $row['translated_from'],
                (string) self::text($row['source_fingerprint']),
                (string) self::text($row['source_draft']),
                $header,
            );
        }

        return $translated;
    }

    public function publishedPageCount(): int
    {
        return $this->scalar(...PageReportSql::publishedPageCount());
    }

    public function publishedCountsByLocale(): array
    {
        $counts = [];

        foreach ($this->rows(...PageReportSql::publishedCountsByLocale()) as $row) {
            $counts[(string) $row['locale']] = (int) $row['pages'];
        }

        return $counts;
    }

    public function lastChanged(string $locale, int $limit): array
    {
        return array_map(
            static fn (array $row): ChangedPage => new ChangedPage((int) $row['id'], self::text($row['title']), null === $row['updated_at'] ? null : StoredTime::read((string) $row['updated_at'])),
            $this->rows(...PageReportSql::lastChanged($locale, $limit)),
        );
    }

    public function pickable(string $text, string $locale, array $leftOut, int $limit): array
    {
        return $this->pickables(PageReportSql::pickable((string) SupplementaryCharacters::toNumericReferences($text), $locale, $leftOut, $limit));
    }

    public function countPickable(string $text, string $locale, array $leftOut): int
    {
        return $this->scalar(...PageReportSql::countPickable((string) SupplementaryCharacters::toNumericReferences($text), $locale, $leftOut));
    }

    public function pickablePage(int $id, string $locale): ?PickableItem
    {
        return $this->pickables(PageReportSql::pickablePage($id, $locale))[0] ?? null;
    }

    /**
     * @param array{string, array<string, string|int>} $statement
     *
     * @return list<PickableItem>
     */
    private function pickables(array $statement): array
    {
        return array_map(
            static fn (array $row): PickableItem => PageReportSql::pickableItem(['title' => self::text($row['title']), 'trail' => self::text($row['trail'])] + $row),
            $this->rows(...$statement),
        );
    }

    /**
     * @param array{string, list<string>} $statement
     *
     * @return list<PageContentDocuments>
     */
    private function documentsOf(array $statement): array
    {
        return array_map(
            static fn (array $row): PageContentDocuments => new PageContentDocuments((int) $row['page_id'], (string) $row['locale'], self::text($row['draft_document']), self::text($row['published_document'])),
            $this->rows(...$statement),
        );
    }

    /**
     * @param array{string, list<string>} $statement
     *
     * @return list<PublishedPageHtml>
     */
    private function htmlOf(array $statement): array
    {
        return array_map(
            static fn (array $row): PublishedPageHtml => new PublishedPageHtml((int) $row['page_id'], (string) $row['locale'], (string) self::text($row['published_html'])),
            $this->rows(...$statement),
        );
    }

    /**
     * @param array<string, string|int>|list<string> $bindings
     */
    private function scalar(string $sql, array $bindings): int
    {
        $statement = Propel::getConnection('TheliaMain')->prepare($sql);
        $statement->execute($bindings);

        return (int) $statement->fetchColumn();
    }

    /**
     * @param array<string, string|int>|list<string> $bindings
     *
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql, array $bindings): array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare($sql);
        $statement->execute($bindings);

        return $statement->fetchAll(\PDO::FETCH_ASSOC);
    }

    private static function text(mixed $value): ?string
    {
        return null === $value ? null : SupplementaryCharacters::fromNumericReferences((string) $value);
    }
}

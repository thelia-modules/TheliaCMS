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

use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Page\Storage\ImportedPageContent;
use OpenStudio\CmsBundle\Page\Storage\NewPageContent;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPageContent;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Storage\SupplementaryCharacters;
use Propel\Runtime\ActiveQuery\Criteria;
use Propel\Runtime\Propel;
use TheliaCMS\Content\Editing\DraftLock;
use TheliaCMS\Model\CmsPageContent;
use TheliaCMS\Model\CmsPageContentQuery;
use TheliaCMS\Model\Map\CmsPageContentTableMap;

/**
 * The content of the pages through the Propel model of `cms_page_content`, which spells out four-byte characters on
 * the way in (EncodesSupplementaryCharacters).
 *
 * Every read selects the columns, as an array: it never gives back an object of the instance pool, and it passes the
 * guard of the model by, so each text column is decoded here by SupplementaryCharacters::fromNumericReferences().
 */
final readonly class PropelPageContentRows implements PageContentRows
{
    public function find(int $pageId, string $locale): ?StoredPageContent
    {
        /** @var array<string, mixed>|null $row */
        $row = CmsPageContentQuery::create()
            ->filterByPageId($pageId)
            ->filterByLocale($locale)
            ->select(['Id', 'PageId', 'Locale', 'DraftDocument', 'DraftHtml', 'PublishedDocument', 'PublishedHtml', 'PublishedAt', 'DraftUpdatedBy', 'DraftVersion', 'DraftProvenance', 'PublishedProvenance', 'TranslatedFrom', 'SourceFingerprint', 'CreatedAt', 'UpdatedAt'])
            ->findOne();

        if (!\is_array($row)) {
            return null;
        }

        return new StoredPageContent(
            (int) $row['Id'],
            (int) $row['PageId'],
            (string) self::text($row['Locale']),
            self::text($row['DraftDocument']),
            self::text($row['DraftHtml']),
            self::text($row['PublishedDocument']),
            self::text($row['PublishedHtml']),
            self::date($row['PublishedAt']),
            null === $row['DraftUpdatedBy'] ? null : (int) $row['DraftUpdatedBy'],
            (int) $row['DraftVersion'],
            self::text($row['DraftProvenance']),
            self::text($row['PublishedProvenance']),
            self::text($row['TranslatedFrom']),
            self::text($row['SourceFingerprint']),
            self::date($row['CreatedAt']),
            self::date($row['UpdatedAt']),
        );
    }

    public function isPublished(int $pageId, string $locale): bool
    {
        return CmsPageContentQuery::create()
            ->filterByPageId($pageId)
            ->filterByLocale($locale)
            ->filterByPublishedAt(null, Criteria::ISNOTNULL)
            ->filterByPublishedHtml(null, Criteria::ISNOTNULL)
            ->exists();
    }

    public function publishedAmong(array $pageIds, string $locale): array
    {
        if ([] === $pageIds) {
            return [];
        }

        $ids = CmsPageContentQuery::create()
            ->filterByPageId($pageIds, Criteria::IN)
            ->filterByLocale($locale)
            ->filterByPublishedAt(null, Criteria::ISNOTNULL)
            ->orderByPageId()
            ->select(['PageId'])
            ->find()
            ->toArray();

        return array_map(intval(...), $ids);
    }

    public function publishedLocales(int $pageId): array
    {
        $locales = CmsPageContentQuery::create()
            ->filterByPageId($pageId)
            ->filterByPublishedAt(null, Criteria::ISNOTNULL)
            ->orderByLocale()
            ->select(['Locale'])
            ->find()
            ->toArray();

        return array_values(array_map(static fn (mixed $locale): string => (string) self::text($locale), $locales));
    }

    public function publishedHtmlOfKind(string $locale, int $model, string $kind): ?string
    {
        $rows = CmsPageContentQuery::create()
            ->filterByLocale($locale)
            ->filterByPublishedAt(null, Criteria::ISNOTNULL)
            ->useCmsPageQuery()
                ->filterByModel($model)
                ->filterByContentKind($kind)
                ->filterByDeletedAt(null, Criteria::ISNULL)
            ->endUse()
            ->orderByPageId()
            ->select(['PublishedHtml'])
            ->limit(1)
            ->find()
            ->toArray();

        return isset($rows[0]) ? self::text($rows[0]) : null;
    }

    public function locales(int $pageId): array
    {
        return $this->localesOf(CmsPageContentQuery::create()->filterByPageId($pageId));
    }

    public function localesWithDraft(int $pageId, array $wanted): array
    {
        return $this->localesOf($this->ofLocales(CmsPageContentQuery::create()->filterByPageId($pageId)->filterByDraftDocument(null, Criteria::ISNOTNULL), $wanted));
    }

    public function localesWithPublishedDocument(int $pageId, array $wanted): array
    {
        return $this->localesOf($this->ofLocales(CmsPageContentQuery::create()->filterByPageId($pageId)->filterByPublishedDocument(null, Criteria::ISNOTNULL), $wanted));
    }

    public function ensure(int $pageId, string $locale): void
    {
        $this->save($this->rowOrNew($pageId, $locale));
    }

    public function create(NewPageContent $content): void
    {
        $this->save(
            $this->newRow($content->pageId, $content->locale, StoredTime::now())
                ->setDraftDocument($content->draftDocument)
                ->setDraftHtml($content->draftHtml)
                ->setDraftProvenance($content->draftProvenance)
                ->setDraftUpdatedBy($content->draftUpdatedBy)
                ->setTranslatedFrom($content->translatedFrom)
                ->setSourceFingerprint($content->sourceFingerprint),
        );
    }

    public function claimDraft(int $pageId, string $locale, ?int $readVersion): int
    {
        $ids = $this->query($pageId, $locale)->select(['Id'])->find()->toArray();

        return DraftLock::claim(Propel::getConnection('TheliaMain'), CmsPageContentTableMap::TABLE_NAME, isset($ids[0]) ? (int) $ids[0] : null, $readVersion);
    }

    public function saveDraft(int $pageId, string $locale, string $document, string $html, ?int $updatedBy, ?string $provenance, int $version): void
    {
        $row = $this->rowOrNew($pageId, $locale)
            ->setDraftDocument($document)
            ->setDraftHtml($html)
            ->setDraftUpdatedBy($updatedBy)
            ->setDraftVersion($version);

        if (null !== $provenance) {
            $row->setDraftProvenance($provenance);
        }

        $this->save($row->setUpdatedAt(StoredTime::now()));
    }

    public function rewriteDraftHtml(int $pageId, string $locale, string $html): void
    {
        $row = $this->query($pageId, $locale)->findOne();

        if (null !== $row) {
            $this->save($row->setDraftHtml($html)->setUpdatedAt(StoredTime::now()));
        }
    }

    public function replaceDraftProvenance(int $pageId, string $locale, ?string $provenance): void
    {
        $row = $this->query($pageId, $locale)->findOne();

        if (null !== $row) {
            $this->save($row->setDraftProvenance($provenance)->isModified() ? $row->setUpdatedAt(StoredTime::now()) : $row);
        }
    }

    public function removeProvenance(int $pageId, string $locale): void
    {
        $row = $this->query($pageId, $locale)->findOne();

        if (null !== $row) {
            $this->save($row->setDraftProvenance(null)->setPublishedProvenance(null)->isModified() ? $row->setUpdatedAt(StoredTime::now()) : $row);
        }
    }

    public function publish(int $pageId, string $locale, ContentSnapshot $snapshot): void
    {
        // One instant for both columns: a second turning between two reads of the clock would date the edit after the publication.
        $now = StoredTime::now();

        $this->save(
            $this->rowOrNew($pageId, $locale, $now)
                ->setPublishedDocument($snapshot->document)
                ->setPublishedHtml($snapshot->html)
                ->setPublishedProvenance($snapshot->provenance)
                ->setPublishedAt($now)
                ->setUpdatedAt($now),
        );
    }

    public function rewritePublishedHtml(int $pageId, string $locale, string $html): void
    {
        $row = $this->query($pageId, $locale)->findOne();

        if (null !== $row) {
            $this->save($row->setPublishedHtml($html));
        }
    }

    public function followSource(int $pageId, string $locale, string $sourceLocale, string $fingerprint): void
    {
        $row = $this->query($pageId, $locale)->findOne();

        if (null !== $row) {
            $this->save($row->setTranslatedFrom($sourceLocale)->setSourceFingerprint($fingerprint));
        }
    }

    public function overwrite(int $pageId, string $locale, ImportedPageContent $content): void
    {
        $row = $this->query($pageId, $locale)->findOne();
        $version = null === $row ? 0 : (int) $row->getDraftVersion() + 1;

        $this->save(
            ($row ?? $this->newRow($pageId, $locale, StoredTime::now()))
                ->setDraftDocument($content->draftDocument)
                ->setDraftHtml($content->draftHtml)
                ->setDraftProvenance($content->draftProvenance)
                ->setDraftVersion($version)
                ->setPublishedDocument($content->publishedDocument)
                ->setPublishedHtml($content->publishedHtml)
                ->setPublishedProvenance($content->publishedProvenance)
                ->setPublishedAt(null === $content->publishedAt ? null : StoredTime::of($content->publishedAt))
                ->setUpdatedAt(StoredTime::of($content->updatedAt)),
        );
    }

    public function takeOffline(int $pageId, string $locale): void
    {
        $row = $this->query($pageId, $locale)->findOne();

        if (null === $row) {
            return;
        }

        $row->setPublishedAt(null)->setPublishedDocument(null)->setPublishedHtml(null)->setPublishedProvenance(null);
        $this->save($row->isModified() ? $row->setUpdatedAt(StoredTime::now()) : $row);
    }

    private function query(int $pageId, string $locale): CmsPageContentQuery
    {
        return CmsPageContentQuery::create()->filterByPageId($pageId)->filterByLocale($locale);
    }

    private function rowOrNew(int $pageId, string $locale, ?string $now = null): CmsPageContent
    {
        return $this->query($pageId, $locale)->findOne() ?? $this->newRow($pageId, $locale, $now ?? StoredTime::now());
    }

    private function newRow(int $pageId, string $locale, string $now): CmsPageContent
    {
        return (new CmsPageContent())->setPageId($pageId)->setLocale($locale)->setCreatedAt($now)->setUpdatedAt($now);
    }

    private function save(CmsPageContent $row): void
    {
        try {
            // The dates are the ones the adapter set from the clock of the core, never the timestampable behaviour of the model.
            $row->keepUpdateDateUnchanged()->save();
        } catch (\Throwable $throwable) {
            // The pooled instance holds what was refused: a later read of the request must see the table.
            CmsPageContentTableMap::removeInstanceFromPool($row);

            throw $throwable;
        }
    }

    /**
     * @param list<string> $wanted
     */
    private function ofLocales(CmsPageContentQuery $query, array $wanted): CmsPageContentQuery
    {
        return [] === $wanted ? $query : $query->filterByLocale($wanted, Criteria::IN);
    }

    /**
     * @return list<string>
     */
    private function localesOf(CmsPageContentQuery $query): array
    {
        return array_values(array_map(static fn (mixed $locale): string => (string) self::text($locale), $query->orderById()->select(['Locale'])->find()->toArray()));
    }

    private static function text(mixed $value): ?string
    {
        return null === $value ? null : SupplementaryCharacters::fromNumericReferences((string) $value);
    }

    private static function date(mixed $value): ?\DateTimeImmutable
    {
        return null === $value ? null : StoredTime::read((string) $value);
    }
}

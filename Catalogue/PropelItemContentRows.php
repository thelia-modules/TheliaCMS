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

namespace TheliaCMS\Catalogue;

use OpenStudio\CmsBundle\Catalogue\Storage\ImportedItemContent;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemDocuments;
use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemContent;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Storage\StoredTime;
use Propel\Runtime\ActiveQuery\Criteria;
use Propel\Runtime\Propel;
use TheliaCMS\Content\Editing\DraftLock;
use TheliaCMS\Model\CmsItemContent;
use TheliaCMS\Model\CmsItemContentQuery;
use TheliaCMS\Model\Map\CmsItemContentTableMap;

/**
 * The documents of the catalogue items through the Propel model of `cms_item_content`, which has no guard for
 * four-byte characters. The dates are set here from the clock of the core, never left to the timestampable
 * behaviour: `keepUpdateDateUnchanged()` is called on every write so that behaviour never stamps a date of its own.
 */
final readonly class PropelItemContentRows implements ItemContentRows
{
    public function find(ContentKey $key): ?StoredItemContent
    {
        $row = $this->query($key)->findOne();

        return null === $row ? null : $this->stored($row);
    }

    public function draftsByLocale(string $itemType, int $itemId): array
    {
        $drafts = [];

        foreach (CmsItemContentQuery::create()->filterByItemType($itemType)->filterByItemId($itemId)->find() as $row) {
            $drafts[(string) $row->getLocale()] = $row->getDraftDocument();
        }

        return $drafts;
    }

    public function held(string $itemType, int $itemId): bool
    {
        return CmsItemContentQuery::create()->filterByItemType($itemType)->filterByItemId($itemId)->count() > 0;
    }

    public function all(): array
    {
        $rows = [];

        foreach (CmsItemContentQuery::create()->orderByItemType()->orderByItemId()->orderByLocale()->find() as $row) {
            $rows[] = $this->stored($row);
        }

        return $rows;
    }

    public function documents(): array
    {
        return $this->documentsOf(CmsItemContentQuery::create());
    }

    public function documentsHolding(string $text): array
    {
        $like = '%'.addcslashes($text, '%_\\').'%';

        return $this->documentsOf(
            CmsItemContentQuery::create()
                ->condition('draft', 'cms_item_content.draft_document LIKE ?', $like)
                ->condition('published', 'cms_item_content.published_document LIKE ?', $like)
                ->where(['draft', 'published'], Criteria::LOGICAL_OR),
        );
    }

    public function withPublishedDocument(array $locales): array
    {
        $query = CmsItemContentQuery::create()->filterByPublishedDocument(null, Criteria::ISNOTNULL)->orderByItemType()->orderByItemId()->orderByLocale();

        if ([] !== $locales) {
            $query->filterByLocale($locales, Criteria::IN);
        }

        $keys = [];

        foreach ($query->find() as $row) {
            $keys[] = new ContentKey((string) $row->getItemType(), (int) $row->getItemId(), (string) $row->getLocale());
        }

        return $keys;
    }

    public function claimDraft(?int $rowId, ?int $readVersion): int
    {
        return DraftLock::claim(Propel::getConnection('TheliaMain'), CmsItemContentTableMap::TABLE_NAME, $rowId, $readVersion);
    }

    public function saveDraft(ContentKey $key, string $document, string $html, ?int $updatedBy, ?string $provenance, int $version): void
    {
        $row = $this->rowOrNew($key)
            ->setDraftDocument($document)
            ->setDraftHtml($html)
            ->setDraftUpdatedBy($updatedBy)
            ->setDraftVersion($version);

        if (null !== $provenance) {
            $row->setDraftProvenance($provenance);
        }

        $this->save($row->setUpdatedAt(StoredTime::now()));
    }

    public function replaceDraftProvenance(ContentKey $key, ?string $provenance): void
    {
        $row = $this->query($key)->findOne();

        if (null === $row) {
            return;
        }

        $row->setDraftProvenance($provenance);
        $this->save($row->isModified() ? $row->setUpdatedAt(StoredTime::now()) : $row);
    }

    public function publish(ContentKey $key, ContentSnapshot $snapshot): void
    {
        // One instant for both columns: a second turning between two reads of the clock would date the edit after the publication.
        $now = StoredTime::now();

        $this->save(
            $this->rowOrNew($key, $now)
                ->setPublishedDocument($snapshot->document)
                ->setPublishedHtml($snapshot->html)
                ->setPublishedProvenance($snapshot->provenance)
                ->setPublishedAt($now)
                ->setUpdatedAt($now),
        );
    }

    public function rewritePublishedHtml(ContentKey $key, string $html): void
    {
        $row = $this->query($key)->findOne();

        if (null !== $row) {
            $this->save($row->setPublishedHtml($html));
        }
    }

    public function followSource(ContentKey $key, string $locale, string $fingerprint): void
    {
        $row = $this->query($key)->findOne();

        if (null !== $row) {
            $this->save($row->setTranslatedFrom($locale)->setSourceFingerprint($fingerprint));
        }
    }

    public function takeOffline(ContentKey $key): void
    {
        $row = $this->query($key)->findOne();

        if (null === $row) {
            return;
        }

        $row->setPublishedAt(null)->setPublishedDocument(null)->setPublishedHtml(null)->setPublishedProvenance(null);
        $this->save($row->isModified() ? $row->setUpdatedAt(StoredTime::now()) : $row);
    }

    public function overwrite(ContentKey $key, ImportedItemContent $content): void
    {
        $row = $this->query($key)->findOne();
        $version = null === $row ? 0 : (int) $row->getDraftVersion() + 1;

        $this->save(
            ($row ?? $this->newRow($key, StoredTime::now()))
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

    public function removeOfItem(string $itemType, int $itemId): void
    {
        CmsItemContentQuery::create()->filterByItemType($itemType)->filterByItemId($itemId)->delete();
        CmsItemContentTableMap::clearInstancePool();
    }

    private function query(ContentKey $key): CmsItemContentQuery
    {
        return CmsItemContentQuery::create()->filterByItemType($key->kind)->filterByItemId($key->id)->filterByLocale($key->locale);
    }

    private function rowOrNew(ContentKey $key, ?string $now = null): CmsItemContent
    {
        return $this->query($key)->findOne() ?? $this->newRow($key, $now ?? StoredTime::now());
    }

    private function newRow(ContentKey $key, string $now): CmsItemContent
    {
        return (new CmsItemContent())->setItemType($key->kind)->setItemId($key->id)->setLocale($key->locale)->setCreatedAt($now);
    }

    private function save(CmsItemContent $row): void
    {
        try {
            $row->keepUpdateDateUnchanged()->save();
        } catch (\Throwable $throwable) {
            // The pooled instance holds what was refused: a later read of the request must see the table.
            CmsItemContentTableMap::removeInstanceFromPool($row);

            throw $throwable;
        }
    }

    /**
     * @return list<ItemDocuments>
     */
    private function documentsOf(CmsItemContentQuery $query): array
    {
        $rows = $query
            ->select(['ItemType', 'ItemId', 'Locale', 'DraftDocument', 'PublishedDocument'])
            ->orderByItemType()
            ->orderByItemId()
            ->orderByLocale()
            ->find()
            ->toArray();

        return array_map(
            static fn (array $row): ItemDocuments => new ItemDocuments(
                (string) $row['ItemType'],
                (int) $row['ItemId'],
                (string) $row['Locale'],
                null === $row['DraftDocument'] ? null : (string) $row['DraftDocument'],
                null === $row['PublishedDocument'] ? null : (string) $row['PublishedDocument'],
            ),
            $rows,
        );
    }

    private function stored(CmsItemContent $row): StoredItemContent
    {
        $date = static fn (?string $value): ?\DateTimeImmutable => null === $value ? null : StoredTime::read($value);
        $createdAt = $row->getCreatedAt(StoredTime::FORMAT);
        $updatedAt = $row->getUpdatedAt(StoredTime::FORMAT);
        $publishedAt = $row->getPublishedAt(StoredTime::FORMAT);

        return new StoredItemContent(
            (int) $row->getId(),
            (string) $row->getItemType(),
            (int) $row->getItemId(),
            (string) $row->getLocale(),
            $row->getDraftDocument(),
            $row->getDraftHtml(),
            $row->getDraftProvenance(),
            $row->getDraftUpdatedBy(),
            (int) $row->getDraftVersion(),
            $row->getPublishedDocument(),
            $row->getPublishedHtml(),
            $row->getPublishedProvenance(),
            $date(\is_string($publishedAt) ? $publishedAt : null),
            $row->getTranslatedFrom(),
            $row->getSourceFingerprint(),
            $date(\is_string($createdAt) ? $createdAt : null),
            $date(\is_string($updatedAt) ? $updatedAt : null),
        );
    }
}

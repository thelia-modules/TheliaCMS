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

namespace TheliaCMS\Catalogue\Admin;

use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemContent;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\ContentRow;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;

/**
 * The row of a catalogue item in one language, seen by the shared writer: what the storage held when it was read
 * (null for a row never saved), and the gestures of `ItemContentRows` that change it. The row read is not
 * updated by a write: the writer asks the target for a new one.
 */
final readonly class ItemContentRow implements ContentRow
{
    public function __construct(
        private ContentKey $key,
        private ?StoredItemContent $content,
        private ItemContentRows $rows,
    ) {
    }

    public function isNew(): bool
    {
        return null === $this->content;
    }

    public function draftDocument(): ?string
    {
        return $this->content?->draftDocument;
    }

    public function draftProvenance(): ?string
    {
        return $this->content?->draftProvenance;
    }

    public function publishedDocument(): ?string
    {
        return $this->content?->publishedDocument;
    }

    public function publishedHtml(): ?string
    {
        return $this->content?->publishedHtml;
    }

    public function isOnline(): bool
    {
        return null !== $this->content?->publishedAt;
    }

    public function updatedAt(): ?\DateTimeInterface
    {
        return $this->content?->updatedAt;
    }

    public function draftVersion(): int
    {
        return $this->content->draftVersion ?? 0;
    }

    public function draftAuthor(): ?int
    {
        return $this->content?->draftUpdatedBy;
    }

    public function claimDraft(?int $readVersion): int
    {
        return $this->rows->claimDraft($this->content?->id, $readVersion);
    }

    public function saveDraft(string $document, string $html, ?int $updatedBy, ?string $provenance, int $version): void
    {
        $this->rows->saveDraft($this->key, $document, $html, $updatedBy, $provenance, $version);
    }

    public function replaceDraftProvenance(?string $provenance): void
    {
        $this->rows->replaceDraftProvenance($this->key, $provenance);
    }

    public function publish(string $html): ContentSnapshot
    {
        $snapshot = new ContentSnapshot($this->draftDocument(), $html, $this->draftProvenance());
        $this->rows->publish($this->key, $snapshot);

        return $snapshot;
    }

    public function rewritePublishedHtml(string $html): void
    {
        $this->rows->rewritePublishedHtml($this->key, $html);
    }

    public function followedSource(): ?array
    {
        $locale = (string) $this->content?->translatedFrom;
        $fingerprint = (string) $this->content?->sourceFingerprint;

        return '' === $locale || '' === $fingerprint ? null : ['locale' => $locale, 'fingerprint' => $fingerprint];
    }

    public function headerWords(): ?array
    {
        return null;
    }

    public function followSource(string $locale, string $fingerprint): void
    {
        $this->rows->followSource($this->key, $locale, $fingerprint);
    }

    public function takeOffline(): void
    {
        $this->rows->takeOffline($this->key);
    }
}

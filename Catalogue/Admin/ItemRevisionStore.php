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
use OpenStudio\CmsBundle\Catalogue\Storage\ItemRevisionRows;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Content\Editing\Revision;
use OpenStudio\CmsBundle\Content\Editing\RevisionStore;

/**
 * The versions of the documents of catalogue items: the draft an item holds now, and the revisions kept in
 * `cms_item_revision` through `ItemRevisionRows`.
 */
final readonly class ItemRevisionStore implements RevisionStore
{
    public function __construct(
        private ItemRevisionRows $rows,
        private ItemContentRows $contents,
    ) {
    }

    public function draftOf(ContentKey $key): ?ContentSnapshot
    {
        $content = $this->contents->find($key);

        return null === $content ? null : new ContentSnapshot($content->draftDocument, $content->draftHtml, $content->draftProvenance);
    }

    public function add(ContentKey $key, ContentSnapshot $snapshot, ?string $label, ?int $createdBy): void
    {
        $this->rows->add($key, $snapshot, $label, $createdBy);
    }

    public function revisions(ContentKey $key, ?string $label, int $offset = 0, ?int $limit = null): array
    {
        return $this->rows->revisions($key, $label, $offset, $limit);
    }

    public function find(ContentKey $key, ?string $label, int $revisionId): ?Revision
    {
        return $this->rows->find($key, $label, $revisionId);
    }

    public function delete(ContentKey $key, int $revisionId): void
    {
        $this->rows->remove($key, $revisionId);
    }
}

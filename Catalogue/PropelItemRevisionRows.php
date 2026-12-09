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

use OpenStudio\CmsBundle\Catalogue\Storage\ItemRevisionRows;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Content\Editing\Revision;
use OpenStudio\CmsBundle\Storage\StoredTime;
use Propel\Runtime\ActiveQuery\Criteria;
use TheliaCMS\Model\CmsItemRevision;
use TheliaCMS\Model\CmsItemRevisionQuery;
use TheliaCMS\Model\Map\CmsItemRevisionTableMap;

/**
 * The versions of the catalogue items through the Propel model of `cms_item_revision`, which has no guard for
 * four-byte characters.
 */
final readonly class PropelItemRevisionRows implements ItemRevisionRows
{
    public function add(ContentKey $key, ContentSnapshot $snapshot, ?string $label, ?int $createdBy): void
    {
        $now = StoredTime::now();

        (new CmsItemRevision())
            ->setItemType($key->kind)
            ->setItemId($key->id)
            ->setLocale($key->locale)
            ->setDocument($snapshot->document)
            ->setHtml($snapshot->html)
            ->setProvenance($snapshot->provenance)
            ->setLabel($label)
            ->setCreatedBy($createdBy)
            ->setCreatedAt($now)
            ->setUpdatedAt($now)
            ->save();
    }

    public function revisions(ContentKey $key, ?string $label, int $offset = 0, ?int $limit = null): array
    {
        $query = $this->query($key, $label)->orderByCreatedAt(Criteria::DESC)->orderById(Criteria::DESC)->offset($offset);

        if (null !== $limit) {
            $query->limit($limit);
        }

        $revisions = [];

        foreach ($query->find() as $row) {
            $revisions[] = $this->revision($row);
        }

        return $revisions;
    }

    public function find(ContentKey $key, ?string $label, int $revisionId): ?Revision
    {
        $row = $this->query($key, $label)->filterById($revisionId)->findOne();

        return null === $row ? null : $this->revision($row);
    }

    public function remove(ContentKey $key, int $revisionId): void
    {
        CmsItemRevisionQuery::create()->filterByItemType($key->kind)->filterByItemId($key->id)->filterByLocale($key->locale)->filterById($revisionId)->delete();
        CmsItemRevisionTableMap::clearInstancePool();
    }

    public function removeOfItem(string $itemType, int $itemId): void
    {
        CmsItemRevisionQuery::create()->filterByItemType($itemType)->filterByItemId($itemId)->delete();
        CmsItemRevisionTableMap::clearInstancePool();
    }

    private function query(ContentKey $key, ?string $label): CmsItemRevisionQuery
    {
        return CmsItemRevisionQuery::create()
            ->filterByItemType($key->kind)
            ->filterByItemId($key->id)
            ->filterByLocale($key->locale)
            ->filterByLabel($label, null === $label ? Criteria::ISNULL : Criteria::EQUAL);
    }

    private function revision(CmsItemRevision $row): Revision
    {
        $createdAt = $row->getCreatedAt(StoredTime::FORMAT);

        return new Revision(
            (int) $row->getId(),
            \is_string($createdAt) ? StoredTime::read($createdAt) : null,
            new ContentSnapshot($row->getDocument(), $row->getHtml(), $row->getProvenance()),
        );
    }
}

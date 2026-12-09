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
use OpenStudio\CmsBundle\Content\Editing\Revision;
use OpenStudio\CmsBundle\Page\Storage\PageRevisionRows;
use OpenStudio\CmsBundle\Storage\StoredTime;
use Propel\Runtime\ActiveQuery\Criteria;
use TheliaCMS\Model\CmsPageRevision;
use TheliaCMS\Model\CmsPageRevisionQuery;

/**
 * The versions of the pages through the Propel model of `cms_page_revision`, the one that spells four-byte
 * characters out on the way in and reads them back on the way out (the guard of the model). Every read goes
 * through the model, so none passes the guard by.
 */
final readonly class PropelPageRevisionRows implements PageRevisionRows
{
    public function add(int $pageId, string $locale, ContentSnapshot $snapshot, ?string $label, ?int $createdBy): void
    {
        $now = StoredTime::now();

        (new CmsPageRevision())
            ->setPageId($pageId)
            ->setLocale($locale)
            ->setDocument($snapshot->document)
            ->setHtml($snapshot->html)
            ->setProvenance($snapshot->provenance)
            ->setLabel($label)
            ->setCreatedBy($createdBy)
            ->setCreatedAt($now)
            ->setUpdatedAt($now)
            ->save();
    }

    public function revisions(int $pageId, string $locale, ?string $label, int $offset = 0, ?int $limit = null): array
    {
        $query = $this->query($pageId, $locale, $label)->orderByCreatedAt(Criteria::DESC)->orderById(Criteria::DESC)->offset($offset);

        if (null !== $limit) {
            $query->limit($limit);
        }

        $revisions = [];

        foreach ($query->find() as $row) {
            $revisions[] = $this->revision($row);
        }

        return $revisions;
    }

    public function find(int $pageId, string $locale, ?string $label, int $revisionId): ?Revision
    {
        $row = $this->query($pageId, $locale, $label)->filterById($revisionId)->findOne();

        return null === $row ? null : $this->revision($row);
    }

    public function remove(int $pageId, string $locale, int $revisionId): void
    {
        CmsPageRevisionQuery::create()->filterByPageId($pageId)->filterByLocale($locale)->filterById($revisionId)->delete();
    }

    private function query(int $pageId, string $locale, ?string $label): CmsPageRevisionQuery
    {
        return CmsPageRevisionQuery::create()
            ->filterByPageId($pageId)
            ->filterByLocale($locale)
            ->filterByLabel($label, null === $label ? Criteria::ISNULL : Criteria::EQUAL);
    }

    private function revision(CmsPageRevision $row): Revision
    {
        $createdAt = $row->getCreatedAt('Y-m-d H:i:s');

        return new Revision(
            (int) $row->getId(),
            \is_string($createdAt) ? StoredTime::read($createdAt) : null,
            new ContentSnapshot($row->getDocument(), $row->getHtml(), $row->getProvenance()),
        );
    }
}

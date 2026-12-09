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

use OpenStudio\CmsBundle\Menu\Admin\UniqueViolation;
use OpenStudio\CmsBundle\Page\PageTagExistsException;
use OpenStudio\CmsBundle\Page\Storage\PageTagRows;
use OpenStudio\CmsBundle\Page\Storage\StoredTag;
use OpenStudio\CmsBundle\Storage\StoredTime;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsTag;
use TheliaCMS\Model\CmsTagQuery;
use TheliaCMS\Model\Map\CmsPageTableMap;
use TheliaCMS\Model\Map\CmsTagTableMap;

/**
 * The tags through the Propel model of `cms_tag`. The index of the name is what refuses a second tag of the same name: the write
 * is tried, and a refusal is read again before it is called a name already taken.
 */
final readonly class PropelPageTagRows implements PageTagRows
{
    public function all(): array
    {
        return array_values(array_map($this->stored(...), [...CmsTagQuery::create()->orderByName()->find()]));
    }

    public function find(int $id): ?StoredTag
    {
        $row = CmsTagQuery::create()->findPk($id);

        return null === $row ? null : $this->stored($row);
    }

    public function findByName(string $name): ?StoredTag
    {
        $row = CmsTagQuery::create()->filterByName($name)->findOne();

        return null === $row ? null : $this->stored($row);
    }

    public function add(string $name, ?string $color, ?string $textColor): StoredTag
    {
        $now = StoredTime::now();
        $tag = (new CmsTag())->setName($name)->setColor($color)->setTextColor($textColor)->setCreatedAt($now)->setUpdatedAt($now);

        $this->save($tag, $name);

        return $this->stored($tag);
    }

    public function rename(int $id, string $name): void
    {
        $tag = CmsTagQuery::create()->findPk($id);

        if (null === $tag) {
            return;
        }

        $this->save($tag->setName($name)->setUpdatedAt(StoredTime::now()), $name);
    }

    public function recolor(int $id, ?string $color, ?string $textColor): void
    {
        CmsTagQuery::create()->findPk($id)?->setColor($color)->setTextColor($textColor)->setUpdatedAt(StoredTime::now())->save();
    }

    public function delete(int $id): void
    {
        // The key of the column detaches the pages that carried the tag, and the deletion empties the pool of the
        // pages: the instances this process holds are read before, and follow the table, as saved.
        $held = array_filter(CmsPageTableMap::$instances, static fn (mixed $page): bool => $page instanceof CmsPage && $id === $page->getTagId());

        CmsTagQuery::create()->findPk($id)?->delete();

        foreach ($held as $page) {
            $page->setTagId(null)->resetModified(CmsPageTableMap::COL_TAG_ID);
        }
    }

    /**
     * @throws PageTagExistsException
     */
    private function save(CmsTag $tag, string $name): void
    {
        try {
            $tag->save();
        } catch (\Throwable $throwable) {
            // The pooled instance holds what was refused: a later read of the request must see the table.
            CmsTagTableMap::removeInstanceFromPool($tag);
            $holder = UniqueViolation::caused($throwable) ? $this->findByName($name) : null;

            if (null !== $holder) {
                throw new PageTagExistsException($name);
            }

            throw $throwable;
        }
    }

    private function stored(CmsTag $row): StoredTag
    {
        $createdAt = $row->getCreatedAt(StoredTime::FORMAT);
        $updatedAt = $row->getUpdatedAt(StoredTime::FORMAT);

        return new StoredTag(
            (int) $row->getId(),
            (string) $row->getName(),
            $row->getColor(),
            $row->getTextColor(),
            \is_string($createdAt) ? StoredTime::read($createdAt) : null,
            \is_string($updatedAt) ? StoredTime::read($updatedAt) : null,
        );
    }
}

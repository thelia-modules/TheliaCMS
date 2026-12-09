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

namespace TheliaCMS\Media\Icon;

use OpenStudio\CmsBundle\Media\Icon\IconNameRows;
use OpenStudio\CmsBundle\Media\Icon\IconNameTakenException;
use OpenStudio\CmsBundle\Storage\StoredTime;
use TheliaCMS\Model\CmsIcon;
use TheliaCMS\Model\CmsIconQuery;

/**
 * The icon names in `cms_icon`, through the Propel models of the module.
 */
final readonly class PropelIconNameRows implements IconNameRows
{
    /** SQLSTATE of a duplicate key, among others. */
    private const string INTEGRITY_CONSTRAINT_VIOLATION = '23000';

    public function all(): array
    {
        $names = [];

        foreach (CmsIconQuery::create()->orderByName()->find() as $row) {
            $names[(string) $row->getName()] = (int) $row->getImageId();
        }

        return $names;
    }

    public function nameOf(int $imageId): ?string
    {
        $name = CmsIconQuery::create()->findOneByImageId($imageId)?->getName();

        return null === $name ? null : (string) $name;
    }

    public function holderOf(string $name): ?int
    {
        $imageId = CmsIconQuery::create()->findOneByName($name)?->getImageId();

        return null === $imageId ? null : (int) $imageId;
    }

    public function name(int $imageId, string $name): void
    {
        $now = StoredTime::now();
        $row = CmsIconQuery::create()->findOneByImageId($imageId)
            ?? (new CmsIcon())->setImageId($imageId)->setCreatedAt($now);

        if ($name === $row->getName()) {
            return;
        }

        try {
            $row->setName($name)->setUpdatedAt($now)->save();
        } catch (\Exception $exception) {
            // PropelException on an insert, QueryExecutionException on an update: the cause tells.
            if ($this->isDuplicate($exception)) {
                throw new IconNameTakenException(\sprintf('The icon name "%s" belongs to another image.', $name), 0, $exception);
            }

            throw $exception;
        }
    }

    public function removeName(string $name): void
    {
        CmsIconQuery::create()->filterByName($name)->delete();
    }

    public function removeImage(int $imageId): void
    {
        CmsIconQuery::create()->filterByImageId($imageId)->delete();
    }

    private function isDuplicate(\Throwable $exception): bool
    {
        for ($cause = $exception; null !== $cause; $cause = $cause->getPrevious()) {
            if ($cause instanceof \PDOException && self::INTEGRITY_CONSTRAINT_VIOLATION === (string) $cause->getCode()) {
                return true;
            }
        }

        return false;
    }
}

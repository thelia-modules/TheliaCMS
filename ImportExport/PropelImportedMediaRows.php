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

namespace TheliaCMS\ImportExport;

use OpenStudio\CmsBundle\ImportExport\Storage\ImportedMediaRows;
use OpenStudio\CmsBundle\Storage\StoredTime;
use TheliaCMS\Model\CmsImportedMedia;
use TheliaCMS\Model\CmsImportedMediaQuery;

/**
 * The images received by an import in `cms_imported_media`, through the Propel models of the module.
 */
final readonly class PropelImportedMediaRows implements ImportedMediaRows
{
    public function imageOf(string $sha256): ?int
    {
        $imageId = CmsImportedMediaQuery::create()->findOneBySha256($sha256)?->getImageId();

        return null === $imageId ? null : (int) $imageId;
    }

    public function remember(string $sha256, int $imageId): void
    {
        $now = StoredTime::now();

        (CmsImportedMediaQuery::create()->findOneBySha256($sha256) ?? (new CmsImportedMedia())->setSha256($sha256)->setCreatedAt($now))
            ->setImageId($imageId)
            ->setUpdatedAt($now)
            ->save();
    }
}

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

namespace TheliaCMS\Media\Video;

use OpenStudio\CmsBundle\Media\Video\VideoConversion;
use OpenStudio\CmsBundle\Media\Video\VideoConversionRows;
use OpenStudio\CmsBundle\Media\Video\VideoConversionStatus;
use OpenStudio\CmsBundle\Media\Video\VideoFailure;
use OpenStudio\CmsBundle\Storage\StoredTime;
use TheliaCMS\Model\CmsVideoConversion;
use TheliaCMS\Model\CmsVideoConversionQuery;

/**
 * The conversions of the videos in `cms_video_conversion`, through the Propel
 * models of the module.
 */
final readonly class PropelVideoConversionRows implements VideoConversionRows
{
    public function queue(int $videoId): int
    {
        $now = StoredTime::now();
        $row = CmsVideoConversionQuery::create()->findOneByLibraryImageId($videoId)
            ?? (new CmsVideoConversion())->setLibraryImageId($videoId)->setCreatedAt($now);

        $row->setStatus(VideoConversionStatus::Processing->value)
            ->setFailure(null)
            ->setDetail(null)
            ->setUpdatedAt($now)
            ->save();

        return (int) $row->getId();
    }

    public function find(int $conversionId): ?VideoConversion
    {
        $row = CmsVideoConversionQuery::create()->findPk($conversionId);

        return null === $row ? null : $this->conversion($row);
    }

    public function ofVideos(array $videoIds): array
    {
        if ([] === $videoIds) {
            return [];
        }

        $conversions = [];

        foreach (CmsVideoConversionQuery::create()->filterByLibraryImageId($videoIds)->find() as $row) {
            $conversions[(int) $row->getLibraryImageId()] = $this->conversion($row);
        }

        return $conversions;
    }

    public function finish(int $conversionId, ?int $posterId): void
    {
        CmsVideoConversionQuery::create()->findPk($conversionId)
            ?->setPosterImageId($posterId)
            ->setStatus(VideoConversionStatus::Ready->value)
            ->setFailure(null)
            ->setDetail(null)
            ->setUpdatedAt(StoredTime::now())
            ->save();
    }

    public function fail(int $conversionId, VideoFailure $failure, ?string $detail): void
    {
        CmsVideoConversionQuery::create()->findPk($conversionId)
            ?->setStatus(VideoConversionStatus::Failed->value)
            ->setFailure($failure->value)
            ->setDetail($detail)
            ->setUpdatedAt(StoredTime::now())
            ->save();
    }

    public function forgetVideo(int $videoId): void
    {
        CmsVideoConversionQuery::create()->filterByLibraryImageId($videoId)->delete();
    }

    private function conversion(CmsVideoConversion $row): VideoConversion
    {
        $poster = $row->getPosterImageId();

        return VideoConversion::stored(
            (int) $row->getId(),
            (int) $row->getLibraryImageId(),
            (string) $row->getStatus(),
            null === $poster ? null : (int) $poster,
            $row->getFailure(),
            $row->getDetail(),
        );
    }
}

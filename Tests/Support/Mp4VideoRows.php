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

namespace TheliaCMS\Tests\Support;

use OpenStudio\CmsBundle\Media\CmsMediaLibrary;
use TheliaLibrary\Model\LibraryImage;

/**
 * The rows of TheliaLibrary that stand for MP4 videos (the files themselves are `Mp4Videos` of the bundle).
 */
final class Mp4VideoRows
{
    /**
     * A video of the library of the CMS as a row alone: the type is what tells
     * a video apart, so a test that only reads rows needs no file on disk.
     */
    public static function row(CmsMediaLibrary $library, string $locale, string $title = 'Clip'): LibraryImage
    {
        $video = (new LibraryImage())->setFileName(bin2hex(random_bytes(6)).'.mp4')->setMimeType('video/mp4')->setDecorative(0);
        $video->setLocale($locale)->setTitle($title);
        $video->save();
        $library->tag((int) $video->getId());

        return $video;
    }
}

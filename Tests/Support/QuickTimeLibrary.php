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

use TheliaLibrary\Service\LibraryImageFileNamer;

/**
 * What the TheliaLibrary installed does with the QuickTime files of `QuickTimeVideos` (the bundle).
 */
final class QuickTimeLibrary
{
    /** Whether the TheliaLibrary installed stores QuickTime files (the tests of the conversion need it). */
    public static function storesThem(): bool
    {
        return \in_array('video/quicktime', self::videoTypesOfTheLibrary(), true);
    }

    /**
     * Read through a declared type: the constant differs from one release of
     * TheliaLibrary to the next, and its value of the day is not the answer.
     *
     * @return list<string>
     */
    private static function videoTypesOfTheLibrary(): array
    {
        return LibraryImageFileNamer::VIDEO_MIME_TYPES;
    }
}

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

use OpenStudio\CmsBundle\Page\Document\PageDocumentStorage;

/**
 * The storage of the page documents as the Thelia host wires it, for a test
 * that cannot fetch it from the container (a service with no consumer is not
 * left in the test container). `PageDocumentDirectoryTest` holds the path
 * given here equal to the one the container writes under.
 */
final class TheliaLocalFiles
{
    public const string DOCUMENTS = THELIA_LOCAL_DIR.'media'.\DIRECTORY_SEPARATOR.'documents'.\DIRECTORY_SEPARATOR.'cms-page'.\DIRECTORY_SEPARATOR;

    public static function documents(): PageDocumentStorage
    {
        return new PageDocumentStorage(self::DOCUMENTS);
    }
}

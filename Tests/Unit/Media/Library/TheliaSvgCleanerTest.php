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

namespace TheliaCMS\Tests\Unit\Media\Library;

use OpenStudio\CmsBundle\Media\Library\SvgCleaner;
use OpenStudio\CmsBundle\Media\Library\UnreadableSvgException;
use OpenStudio\CmsBundle\Tests\Contract\Media\SvgCleanerContract;
use PHPUnit\Framework\TestCase;
use TheliaCMS\Media\Library\TheliaSvgCleaner;
use TheliaLibrary\Exception\UnreadableSvgException as LibraryUnreadableSvgException;
use TheliaLibrary\Service\Svg\SvgChangeDetector;
use TheliaLibrary\Service\Svg\SvgSanitizer;

/**
 * The cleaning of a drawing by the sanitizer of TheliaLibrary keeps the
 * contract of the port.
 */
final class TheliaSvgCleanerTest extends TestCase
{
    use SvgCleanerContract;

    protected function cleaner(): SvgCleaner
    {
        return new TheliaSvgCleaner(new SvgSanitizer(new SvgChangeDetector()));
    }

    public function testTheRefusalOfTheLibraryIsKeptAsThePreviousException(): void
    {
        try {
            $this->cleaner()->clean('not a drawing');
        } catch (UnreadableSvgException $exception) {
            self::assertInstanceOf(LibraryUnreadableSvgException::class, $exception->getPrevious());

            return;
        }

        self::fail('The document was accepted.');
    }
}

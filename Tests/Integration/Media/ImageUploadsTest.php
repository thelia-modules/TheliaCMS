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

namespace TheliaCMS\Tests\Integration\Media;

use OpenStudio\CmsBundle\Media\Admin\CmsMediaWriter;
use OpenStudio\CmsBundle\Media\Admin\ImageUploads;
use OpenStudio\CmsBundle\Tests\Contract\Media\ImageUploadsContract;
use Thelia\Test\IntegrationTestCase;

/**
 * The intake of the images of the page form on Thelia: the media writer of the module answers the port.
 */
final class ImageUploadsTest extends IntegrationTestCase
{
    use ImageUploadsContract;

    protected function uploads(): ImageUploads
    {
        // The adapter itself: the alias of the port is inlined into the services that ask for it.
        return $this->getService(CmsMediaWriter::class);
    }

    protected function locale(): string
    {
        return 'fr_FR';
    }
}

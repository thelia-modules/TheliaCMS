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

namespace TheliaCMS\Tests\Integration\Content\Theme;

use OpenStudio\CmsBundle\Content\Theme\ThemeComponentSections;
use OpenStudio\CmsBundle\Media\Video\VideoPoster;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The catalogue of the theme the container builds is given the service that
 * draws the poster of a video: without it no poster would ever be drawn on the
 * Thelia host, and no other test goes through the container for it.
 */
final class ThemeComponentSectionsWiringTest extends CmsIntegrationTestCase
{
    public function testTheContainerGivesTheCatalogueThePosterService(): void
    {
        $posters = (new \ReflectionProperty(ThemeComponentSections::class, 'posters'))->getValue($this->getService(ThemeComponentSections::class));

        self::assertInstanceOf(VideoPoster::class, $posters);
    }
}

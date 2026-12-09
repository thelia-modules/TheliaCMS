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

namespace TheliaCMS\Tests\Integration\Theme;

use OpenStudio\CmsBundle\Theme\Place\PlaceWriters;
use Thelia\Core\Hook\Theme\ThemeHookInterface;
use TheliaCMS\Sitemap\SitemapThemeHook;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Theme\PlacesThemeHook;

/**
 * The one theme hook of the module on Thelia: it answers a place when a writer of the core writes it, and hands the
 * writing over to the core. The sitemap keeps its own hook.
 */
final class PlacesThemeHookTest extends CmsIntegrationTestCase
{
    public function testItAnswersEveryPlaceTheCoreWritesAndNoOther(): void
    {
        $hook = $this->getService(PlacesThemeHook::class);
        self::assertInstanceOf(ThemeHookInterface::class, $hook);

        foreach (['layout.head.top', 'layout.head.bottom', 'layout.body.top', 'layout.body.bottom', 'layout.header.bottom', 'layout.footer.top', 'product.content', 'category.bottom'] as $place) {
            self::assertTrue($hook->supports($place), $place);
        }

        foreach (['sitemap.urls', 'layout.nowhere', 'product.bottom', 'brand.bottom'] as $place) {
            self::assertFalse($hook->supports($place), $place);
        }
    }

    public function testItWritesWhatTheCoreWrites(): void
    {
        $hook = $this->getService(PlacesThemeHook::class);
        $core = $this->getService(PlaceWriters::class);

        foreach (['layout.head.bottom', 'layout.body.bottom', 'layout.head.top'] as $place) {
            self::assertSame($core->write($place, []), $hook->render($place, []), $place);
        }

        self::assertStringContainsString('/cms/blocks.css', $hook->render('layout.head.bottom', []));
    }

    public function testTheSitemapKeepsItsOwnHook(): void
    {
        self::assertTrue($this->getService(SitemapThemeHook::class)->supports('sitemap.urls'));
    }
}

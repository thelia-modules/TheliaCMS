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

namespace TheliaCMS\Tests\Integration\Admin;

use TheliaCMS\Http\Admin\TheliaAdminFormThemes;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;
use Twig\Environment;

/**
 * The neutral layout of the screens, `@CmsAdmin`, on Thelia: two forwarders to the templates of the back office, the
 * form themes of its forms, and the token of the writes. The bytes of three screens are held in
 * `Tests/Integration/Page/TagScreenBytesTest`.
 */
final class ScreenLayoutTest extends AdminScreenTestCase
{
    public function testTheScreensAreDrawnByTheLayoutOfTheBackOffice(): void
    {
        $screen = $this->screen('/admin/cms/tags');

        self::assertSame(1, $screen->filterXPath('//div[contains(@class, "bo-layout")]')->count(), 'The side navigation and the top bar of the theme are there.');
        self::assertSame('cms-tags', $screen->filterXPath('//body')->attr('data-testid'));
        self::assertStringContainsString('Tags', $screen->filterXPath('//title')->text());
        self::assertSame(1, $screen->filterXPath('//*[contains(@class, "bo-page-header")]//h1')->count(), 'The header is the one of the theme.');
        self::assertSame(1, $screen->filterXPath('//*[contains(@class, "bo-page-header__actions")]//a')->count(), 'The action of the screen lands in the header.');
    }

    public function testTheFormThemesAreTheOnesOfTheBackOffice(): void
    {
        $twig = $this->getService(Environment::class);
        $globals = $twig->getGlobals();

        self::assertSame($globals['bo_form_themes'], $globals['cms_admin_form_themes'], 'A change of the form themes of the back office must be followed here.');
        self::assertSame(TheliaAdminFormThemes::THEMES, $globals['cms_admin_form_themes']);
    }

    public function testTheTokenOfTheWritesIsTheOneOfTheScriptsAndOfTheForms(): void
    {
        $screen = $this->screen('/admin/cms/tags');

        self::assertSame($this->tokenOfTheScripts($screen), (string) $screen->filterXPath('//form[@action="/admin/cms/tags"]//input[@name="_token"]')->attr('value'));
    }

    public function testTheForwardersExtendTheTemplatesOfTheBackOffice(): void
    {
        $twig = $this->getService(Environment::class);

        self::assertStringContainsString("extends '@BackOfficeDefaultTwig/base.html.twig'", $twig->getLoader()->getSourceContext('@CmsAdmin/base.html.twig')->getCode());
        self::assertStringContainsString("extends '@BackOfficeDefaultTwig/_page_header.html.twig'", $twig->getLoader()->getSourceContext('@CmsAdmin/_page_header.html.twig')->getCode());
    }

    public function testTheSectionIsOpenOnTheFolderScreensOfTheShopToo(): void
    {
        $screen = $this->screen('/admin/folders');

        self::assertSame(1, $screen->filterXPath('//*[@data-testid="bo-nav-cms"]/button[contains(concat(" ", normalize-space(@class), " "), " active ")]')->count(), 'The folders are reached from the CMS section: it shows where the editor is.');
    }

    public function testTheSectionIsNotOpenOnAnotherScreenOfTheShop(): void
    {
        $screen = $this->screen('/admin');

        self::assertSame(0, $screen->filterXPath('//*[@data-testid="bo-nav-cms"]/button[contains(concat(" ", normalize-space(@class), " "), " active ")]')->count());
    }
}

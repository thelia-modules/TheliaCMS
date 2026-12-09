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

namespace TheliaCMS\Tests\Integration\Compat;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Tests\Support\BundleFiles;
use Propel\Runtime\Propel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Thelia\Core\SharedCache\SharedCacheMode;
use Thelia\Model\ConfigQuery;
use TheliaCMS\Address\TheliaPageAddresses;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Integration\Theme\WritesFrontThemes;

/**
 * A theme written for 2.x, drawn on the real kernel of the host: its `cmspage.html.twig` extends
 * `@TheliaCMSModule/front/cmspage.html.twig`, which now lives in the bundle, and prints a text of the core under the domain
 * `theliacms`, which now lives under `openstudio_cms`. The theme is written under `templates/frontOffice/` for the length of a case.
 */
final class ThemeWrittenFor2xTest extends CmsIntegrationTestCase
{
    use WritesFrontThemes;

    private const string THEME_PREFIX = 'cmslegacy';

    private const string LAYOUT = <<<'TWIG'
        <!DOCTYPE html>
        <html lang="{{ lang_code }}">
        <head>
            <meta charset="UTF-8">
            <title>{% block title %}{% endblock %}</title>
            <meta name="description" content="{% block meta_description %}{% endblock %}">
            {% block robots %}{% endblock %}
            {{ theme_hook('layout.head.top') }}
            {{ theme_hook('layout.head.bottom') }}
        </head>
        <body class="{% block body_class %}{% endblock %}">
            {% block body %}{% endblock %}
        </body>
        </html>
        TWIG;

    /** What a theme of 2.x writes: it extends the template of the module and words a text of the core with the domain of the module. */
    private const string PAGE = <<<'TWIG'
        {% extends '@TheliaCMSModule/front/cmspage.html.twig' %}
        {% block body %}
            <p id="legacy-words" data-fr="{{ 'Add a tag'|trans({}, 'theliacms', 'fr_FR') }}" data-en="{{ 'Add a tag'|trans({}, 'theliacms', 'en_US') }}">words of 2.x</p>
            {{ parent() }}
        {% endblock %}
        TWIG;

    protected function setUp(): void
    {
        parent::setUp();

        Propel::disableInstancePooling();

        if (class_exists(SharedCacheMode::class)) {
            ConfigQuery::write(SharedCacheMode::CONFIG_KEY, SharedCacheMode::DISABLED->value);
        }

        $theme = self::THEME_PREFIX.bin2hex(random_bytes(3));
        $this->writeTheme($theme, null, [
            'index.html.twig' => '{% extends "base.html.twig" %}',
            'base.html.twig' => self::LAYOUT,
            'cmspage.html.twig' => self::PAGE,
        ]);
        $this->activateTheme($theme);
    }

    protected function tearDown(): void
    {
        $this->forgetWrittenThemes();
        ConfigQuery::resetCache();
        Propel::enableInstancePooling();

        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        self::assertSame([], glob(THELIA_TEMPLATE_DIR.'frontOffice/'.self::THEME_PREFIX.'*') ?: [], 'No theme written by this class is left in the templates of the host.');

        parent::tearDownAfterClass();
    }

    public function testAPageIsDrawnByTheTemplateTheThemeExtendsAndTheTextOfTheCoreIsWordedUnderTheOldDomain(): void
    {
        $core = require BundleFiles::path('translations/openstudio_cms.fr_FR.php');
        self::assertNotSame('Add a tag', $core['Add a tag']);

        $response = $this->servePage('Words of 2.x '.bin2hex(random_bytes(3)));
        $content = (string) $response->getContent();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('id="legacy-words"', $content, 'The template of the theme is the one drawn.');
        self::assertStringContainsString('data-fr="'.htmlspecialchars($core['Add a tag'], \ENT_QUOTES).'"', $content, 'French, from the catalogue of the core under theliacms.');
        self::assertStringContainsString('data-en="Add a tag"', $content);
        self::assertStringContainsString('cms-page-content', $content, 'The template extended, served from the bundle, drew the article of the page.');
    }

    private function servePage(string $title): Response
    {
        $locale = $this->locale();
        $page = $this->createPage($title, published: false);
        $catalog = $this->getService(SectionCatalog::class);
        $this->writer()->saveContent((int) $page->getId(), $locale, new Document([
            new Section('intro', 'cms:richtext', ($catalog->find('cms:richtext') ?? throw new \LogicException('cms:richtext'))->normalizeProps(['html' => '<p>Some text.</p>'])),
        ]));
        $this->writer()->publish((int) $page->getId(), $locale);

        $address = (new TheliaPageAddresses())->current((int) $page->getId(), $locale);
        self::assertNotNull($address);

        return self::$kernel->handle(Request::create('http://localhost/'.$address), HttpKernelInterface::MAIN_REQUEST, true);
    }
}

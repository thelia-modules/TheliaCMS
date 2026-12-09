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

namespace TheliaCMS\Tests\Integration\Front;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\Site\SiteComponent;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Content\Site\SiteComponentValidator;
use OpenStudio\CmsBundle\Form\FieldType;
use OpenStudio\CmsBundle\Form\Storage\FieldTexts;
use OpenStudio\CmsBundle\Form\Storage\FieldValues;
use OpenStudio\CmsBundle\Form\Storage\FormTexts;
use OpenStudio\CmsBundle\Form\Storage\FormValues;
use OpenStudio\CmsBundle\Settings\FontStacks;
use OpenStudio\CmsBundle\Settings\SiteStyles;
use OpenStudio\CmsBundle\Settings\SiteTypography;
use OpenStudio\CmsBundle\Tests\Support\MediaFiles;
use OpenStudio\CmsBundle\Theme\FrontTheme;
use Propel\Runtime\Propel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Thelia\Core\SharedCache\SharedCacheMode;
use Thelia\Core\Template\TemplateHelperInterface;
use Thelia\Model\ConfigQuery;
use TheliaCMS\Address\TheliaPageAddresses;
use TheliaCMS\Form\PropelFormRows;
use TheliaCMS\Media\Library\TheliaMediaLibrary;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Integration\Theme\WritesFrontThemes;
use TheliaLibrary\Service\LibraryImageService;
use TheliaLibrary\TheliaLibrary;

/**
 * Assumption 2 of the plan, on Thelia: a page of the module drawn on a front theme that is not Flexy, through the whole
 * cycle of the kernel. The theme is a bare Twig theme written under `templates/frontOffice/` for the length of the test
 * (it names no parent, so no file of Flexy is on its path), made the active one by the variable the host reads; it fires
 * the places and fills nothing else, so every byte of the page body and of the head comes from the module.
 */
final class PageOutsideFlexyTest extends CmsIntegrationTestCase
{
    use WritesFrontThemes;

    private const string THEME_PREFIX = 'cmsbare';

    private const string FORM_CODE = 'outside-flexy';

    /** What the Flexy base layout writes and a theme that is not Flexy has no reason to. */
    private const array FLEXY_MARKERS = ['SkipLink', 'container-l', 'no-js', 'fonts.googleapis.com', 'main-content'];

    private const string BASE_LAYOUT = <<<'TWIG'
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
            {{ theme_hook('layout.body.top') }}
            <header class="bare-header">{{ theme_hook('layout.header.bottom') }}</header>
            {% block body %}{% endblock %}
            <footer class="bare-footer">{{ theme_hook('layout.footer.top') }}</footer>
            {{ theme_hook('layout.body.bottom') }}
        </body>
        </html>
        TWIG;

    private string $theme = '';

    private string $themeFolder = '';

    /** @var array{0: bool, 1: mixed} the variable of the host before the test: whether it was set, and its value */
    private array $variableBefore = [false, null];

    /** @var list<string> the files of the image directory before the test */
    private array $imagesBefore = [];

    protected function setUp(): void
    {
        parent::setUp();

        Propel::disableInstancePooling();
        $this->imagesBefore = $this->storedImages();

        if (class_exists(SharedCacheMode::class)) {
            ConfigQuery::write(SharedCacheMode::CONFIG_KEY, SharedCacheMode::DISABLED->value);
        }

        $this->variableBefore = [\array_key_exists('ACTIVE_FRONT_TEMPLATE', $_ENV), $_ENV['ACTIVE_FRONT_TEMPLATE'] ?? null];
        $this->theme = self::THEME_PREFIX.bin2hex(random_bytes(3));
        $this->themeFolder = $this->writeTheme($this->theme, null, [
            'index.html.twig' => '{% extends "base.html.twig" %}',
            'base.html.twig' => self::BASE_LAYOUT,
        ]);
        $this->activateTheme($this->theme);
    }

    protected function tearDown(): void
    {
        $this->forgetWrittenThemes();

        foreach (array_diff($this->storedImages(), $this->imagesBefore) as $file) {
            unlink(TheliaLibrary::getImageDirectory().$file);
        }

        ConfigQuery::resetCache();
        Propel::enableInstancePooling();

        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        self::assertSame([], glob(THELIA_TEMPLATE_DIR.'frontOffice/'.self::THEME_PREFIX.'*') ?: [], 'No theme written by this class is left in the templates of the host.');

        parent::tearDownAfterClass();
    }

    public function testEverySectionTheModuleDrawsOnItsOwnIsDrawnWithTheFallbackTemplateAndTheTitleIsTheOnlyLevelOneHeading(): void
    {
        $title = 'Outside Flexy '.bin2hex(random_bytes(3));
        $response = $this->serve($this->aPageHoldingEverySection($title));
        $content = (string) $response->getContent();
        $document = $this->dom($content);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('text/html', (string) $response->headers->get('Content-Type'));

        // The template is the fallback of the module: its body class, its header, its article.
        self::assertSame(1, $this->nodes($document, '//body[contains(@class, "cms-page--default")]'));
        self::assertSame(1, $this->nodes($document, '//article[contains(@class, "cms-page-content")]'));

        $titles = $document->getElementsByTagName('h1');
        self::assertSame(1, $titles->length, 'The title of the page is the only level one heading.');
        self::assertSame($title, trim((string) $titles->item(0)?->textContent));

        // Each section the module draws on its own.
        self::assertSame(1, $this->nodes($document, '//*[@data-cms-section="intro"][contains(@class, "cms-richtext")]/p/strong[.="bold"]'), 'rich text');
        self::assertSame(1, $this->nodes($document, '//*[@data-cms-section="title"]//h2[.="A section heading"]'), 'heading');
        self::assertSame(1, $this->nodes($document, '//figure[@data-cms-section="photo"]//img[contains(@src, "/image-library/")]'), 'image');
        self::assertSame(2, $this->nodes($document, '//section[@data-cms-section="pair"]//div[contains(@class, "cms-columns__item")]'), 'two columns');
        self::assertSame(1, $this->nodes($document, '//*[@data-cms-section="offers"]//li[contains(@class, "cms-highlights__item")]//a[contains(@class, "cms-highlights__button")]'), 'highlights');
        self::assertGreaterThanOrEqual(1, $this->nodes($document, '//*[@data-cms-section="list"]//*[contains(@class, "cms-page-list__title")]'), 'page list');
        self::assertSame(1, $this->nodes($document, '//*[@data-cms-section="form"]//form[contains(@class, "cms-form__form")][@action="/cms-form/'.self::FORM_CODE.'"]'), 'form');
        self::assertSame(0, $this->nodes($document, '//*[@data-cms-partial]'), 'No live block is left as a placeholder.');

        // The places the layout fires are written by the module.
        self::assertSame(1, $this->nodes($document, '//head/title[.="'.$title.'"]'));
        self::assertSame($this->languageCode(), $document->documentElement?->getAttribute('lang'));
    }

    public function testAPageThatOpensOnItsSectionsKeepsItsTitleAsTheOnlyLevelOneHeadingHiddenOnScreen(): void
    {
        $title = 'No band '.bin2hex(random_bytes(3));
        $page = $this->aPageHoldingEverySection($title);
        $this->getPropelConnection()->exec('UPDATE cms_page SET title_band = 0 WHERE id = '.$page[0]);

        $document = $this->dom((string) $this->serve($page)->getContent());
        $titles = $document->getElementsByTagName('h1');

        self::assertSame(1, $titles->length);
        self::assertSame($title, trim((string) $titles->item(0)?->textContent));
        self::assertStringContainsString('cms-page__title--hidden', (string) $titles->item(0)?->getAttribute('class'));
        self::assertSame(0, $this->nodes($document, '//header[contains(@class, "cms-page__header")]'), 'No title band is drawn.');
    }

    public function testTheThreeStylesheetsAreLinkedInOrderAndEachAnswers200AsCss(): void
    {
        $this->aSiteComponentWithStyles();
        $this->setTypography(['h1' => ['size' => '2.5rem']]);
        $response = $this->serve($this->aPageHoldingEverySection('Sheets '.bin2hex(random_bytes(3))));

        $hrefs = [];

        foreach ($this->dom((string) $response->getContent())->getElementsByTagName('link') as $link) {
            if ('stylesheet' === $link->getAttribute('rel')) {
                $hrefs[] = $link->getAttribute('href');
            }
        }

        self::assertCount(3, $hrefs);
        self::assertMatchesRegularExpression('#^/cms/blocks\.css\?v=[0-9a-f]+$#', $hrefs[0]);
        self::assertMatchesRegularExpression('#^/cms/site-components\.css\?v=[0-9a-f]+$#', $hrefs[1]);
        self::assertMatchesRegularExpression('#^/cms/site-styles\.css\?v=[0-9a-f]+$#', $hrefs[2]);

        foreach ($hrefs as $href) {
            $sheet = $this->get($href);

            self::assertSame(200, $sheet->getStatusCode(), $href);
            self::assertStringStartsWith('text/css', (string) $sheet->headers->get('Content-Type'), $href);
            self::assertNotSame('', $this->contentOf($sheet), $href);
        }

        self::assertStringContainsString('.cms-columns', $this->contentOf($this->get($hrefs[0])), 'The sheet of the blocks styles the columns.');
        self::assertStringContainsString('.price-table', $this->contentOf($this->get($hrefs[1])));
        self::assertStringContainsString('2.5rem', $this->contentOf($this->get($hrefs[2])));
    }

    public function testNoFlexyThemeIsOnThePathNorInThePageAndTheModuleSuppliesTheTemplateOfThePage(): void
    {
        $theme = $this->getService(FrontTheme::class);
        $active = $this->getService(TemplateHelperInterface::class)->getActiveFrontTemplate();

        self::assertSame($this->theme, $active->getName(), 'The shop is on the bare theme.');
        self::assertSame([$this->themeFolder], array_map(static fn (string $directory): string => rtrim($directory, '/'), $theme->directories()), 'The theme and nothing else: no parent, so no file of Flexy is on its path.');
        self::assertNull($theme->templateFile('cmspage'), 'The theme ships no page template: the fallback of the module draws the page.');
        self::assertFalse($theme->shipsHeadingLooks());

        $content = (string) $this->serve($this->aPageHoldingEverySection('Markers '.bin2hex(random_bytes(3))))->getContent();

        foreach (self::FLEXY_MARKERS as $marker) {
            self::assertStringNotContainsString($marker, $content, 'Flexy writes "'.$marker.'" in every page.');
        }

        self::assertStringNotContainsString('<twig:', $content);
        self::assertStringContainsString('bare-header', $content, 'The layout drawn is the bare theme\'s own.');
        self::assertStringContainsString('bare-footer', $content);
    }

    public function testTheThemeFolderAndTheSwitchAreGoneOnceTheTestForgetsThem(): void
    {
        self::assertDirectoryExists($this->themeFolder);
        self::assertSame($this->theme, $this->getService(TemplateHelperInterface::class)->getActiveFrontTemplate()->getName());

        $this->forgetWrittenThemes();

        self::assertDirectoryDoesNotExist($this->themeFolder, 'The folder written for the test is removed.');
        self::assertSame([], glob(THELIA_TEMPLATE_DIR.'frontOffice/'.self::THEME_PREFIX.'*') ?: []);
        self::assertNotSame($this->theme, $this->getService(TemplateHelperInterface::class)->getActiveFrontTemplate()->getName(), 'The shop is back on the theme it had.');
        self::assertSame($this->variableBefore, [\array_key_exists('ACTIVE_FRONT_TEMPLATE', $_ENV), $_ENV['ACTIVE_FRONT_TEMPLATE'] ?? null], 'The variable of the host is as it was, set or not.');
    }

    /**
     * @return array{0: int, 1: string} the page and its address
     */
    private function aPageHoldingEverySection(string $title): array
    {
        $locale = $this->locale();
        $library = new TheliaMediaLibrary($this->getService(LibraryImageService::class));
        $hero = $library->store(MediaFiles::raster('png', 640, 320, 'hero.png'), 'Hero', $locale)->id;
        $first = $library->store(MediaFiles::raster('jpeg', 400, 300, 'first.jpg'), 'First', $locale)->id;
        $second = $library->store(MediaFiles::raster('png', 400, 300, 'second.png'), 'Second', $locale)->id;

        $this->aForm($locale);
        $other = $this->createPage('Another page '.bin2hex(random_bytes(3)));
        $page = $this->createPage($title, published: false);
        $catalog = $this->getService(SectionCatalog::class);
        $section = static fn (string $id, string $component, array $props): Section => new Section($id, $component, ($catalog->find($component) ?? throw new \LogicException($component))->normalizeProps($props));

        $this->writer()->saveContent((int) $page->getId(), $locale, new Document([
            $section('intro', 'cms:richtext', ['html' => '<p>A rich text with some <strong>bold</strong>.</p>']),
            $section('title', 'cms:heading', ['text' => 'A section heading']),
            $section('photo', 'cms:image', ['image' => $hero, 'alt' => 'Hero', 'caption' => 'An image']),
            $section('pair', 'cms:columns', ['title' => 'Two columns', 'columns' => [
                ['image' => $first, 'title' => 'Left', 'text' => 'The left column'],
                ['image' => $second, 'title' => 'Right', 'text' => 'The right column'],
            ]]),
            $section('offers', 'cms:highlights', ['blocks' => [['title' => 'An offer', 'text' => 'A catchphrase', 'button_label' => 'Discover', 'button_url' => '/', 'image' => $hero]]]),
            $section('list', 'Partial:cms-page-list', ['title' => 'Our pages', 'limit' => 6]),
            $section('form', 'Partial:cms-form', ['form' => $this->formId()]),
        ]));
        $this->writer()->publish((int) $page->getId(), $locale);

        $address = (new TheliaPageAddresses())->current((int) $page->getId(), $locale);
        self::assertNotNull($address, 'The page has an address.');
        self::assertNotNull((new TheliaPageAddresses())->current((int) $other->getId(), $locale));

        return [(int) $page->getId(), $address];
    }

    private function aForm(string $locale): void
    {
        $rows = $this->getService(PropelFormRows::class);
        $id = $rows->addForm(new FormValues(self::FORM_CODE, true, '', true, 365, false, null, false), [$locale => new FormTexts(title: 'Contact')]);

        foreach ([[FieldType::Text->value, 'name'], [FieldType::Email->value, 'email']] as $position => [$type, $name]) {
            $rows->addField($id, $position, new FieldValues($type, $name, true), [$locale => new FieldTexts(label: ucfirst($name))]);
        }
    }

    private function formId(): int
    {
        return (int) $this->getPropelConnection()->query("SELECT id FROM cms_form WHERE code = '".self::FORM_CODE."'")->fetchColumn();
    }

    private function aSiteComponentWithStyles(): void
    {
        $this->getService(SiteComponentRepository::class)->save((new SiteComponentValidator())->validate(new SiteComponent('PriceTable', 'Price table', 'Two plans side by side.', [['name' => 'title', 'type' => 'text', 'label' => 'Heading', 'max' => 120]], ['title' => 'Our plans'], '<section>{{ props.title }}</section>', '.price-table { color: red; }')), SiteComponentRepository::STATUS_READY);
    }

    /**
     * @param array<string, array<string, string>> $values
     */
    private function setTypography(array $values): void
    {
        $this->getService(SiteStyles::class)->saveTypography(SiteTypography::fromArray($values, new FontStacks()));
    }

    /**
     * @param array{0: int, 1: string} $page
     */
    private function serve(array $page): Response
    {
        return $this->get('/'.$page[1]);
    }

    private function get(string $uri): Response
    {
        return self::$kernel->handle(Request::create('http://localhost'.$uri), HttpKernelInterface::MAIN_REQUEST, true);
    }

    private function contentOf(Response $response): string
    {
        // A file response is streamed: read it back the way a client does.
        if ($response instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse) {
            return (string) file_get_contents($response->getFile()->getPathname());
        }

        return (string) $response->getContent();
    }

    private function dom(string $html): \DOMDocument
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $document;
    }

    private function nodes(\DOMDocument $document, string $xpath): int
    {
        $nodes = (new \DOMXPath($document))->query($xpath);

        return false === $nodes ? 0 : $nodes->length;
    }

    private function languageCode(): string
    {
        return (string) strstr($this->locale(), '_', true);
    }

    /**
     * @return list<string>
     */
    private function storedImages(): array
    {
        $directory = TheliaLibrary::getImageDirectory();

        return is_dir($directory) ? array_values(array_diff(scandir($directory) ?: [], ['.', '..'])) : [];
    }
}

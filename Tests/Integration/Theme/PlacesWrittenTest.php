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

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Consent\ConsentSettings;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\ContentWriter;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Content\Site\SiteComponentValidator;
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Script\Storage\ScriptValues;
use OpenStudio\CmsBundle\Settings\SiteStyles;
use OpenStudio\CmsBundle\Settings\SiteTypography;
use OpenStudio\CmsBundle\Sitemap\SitemapCache;
use OpenStudio\CmsBundle\Tests\Support\Component\PriceTable;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Thelia\Core\HttpFoundation\Session\Session;
use Thelia\Model\ModuleConfigQuery;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Model\CmsMenu;
use TheliaCMS\Model\CmsMenuItem;
use TheliaCMS\Model\CmsMenuQuery;
use TheliaCMS\Script\PropelScriptRows;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\TheliaCMS;
use TwigEngine\Service\ThemeHookRenderer;

/**
 * What each of the nine places of the theme prints on Thelia, every writer
 * of the module writing, through the writers the renderer of Thelia holds:
 * byte for byte what it printed before the places were written by the core.
 * The writers of other modules on the same place (SEOne, HeaderHighlights) are
 * left out: the renderer calls the writers in the order their modules were
 * registered, which changes from one release of Thelia to the next.
 *
 * The expected text is `Tests/Fixtures/places/nine-places.txt`, recorded on
 * `main` before the lot (`PLACES_RECORD=<file>` records instead of comparing).
 * Identifiers that change from one run to the next are replaced by a mark.
 */
final class PlacesWrittenTest extends CmsIntegrationTestCase
{
    private const int ITEM_ID = 876544;

    private const array PLACES = [
        'layout.head.top' => [],
        'layout.head.bottom' => [],
        'layout.body.top' => [],
        'layout.body.bottom' => [],
        'layout.header.bottom' => [],
        'layout.footer.top' => [],
        'sitemap.urls' => ['context' => 'content', 'lang' => 'LOCALE'],
        'product.content' => ['product' => ['id' => self::ITEM_ID]],
        'category.bottom' => ['category' => ['id' => self::ITEM_ID]],
    ];

    private const array SETTINGS = [ConsentSettings::CLIENT_ID, ConsentSettings::COOKIES_VERSION, 'footer_menu_hook', 'item_content_hook'];

    /** @var array<string, string|null> */
    private array $previous = [];

    private ?Request $pushed = null;

    private ?Request $replaced = null;

    protected function setUp(): void
    {
        parent::setUp();

        ModuleConfigQuery::resetConfigCache();

        foreach (self::SETTINGS as $key) {
            $this->previous[$key] = TheliaCMS::getConfigValue($key);
        }
    }

    protected function tearDown(): void
    {
        if (null !== $this->pushed) {
            $stack = $this->getService(RequestStack::class);
            $stack->pop();
            $this->pushed = null;

            if (null !== $this->replaced) {
                $stack->push($this->replaced);
                $this->replaced = null;
            }
        }

        foreach ($this->previous as $key => $value) {
            TheliaCMS::setConfigValue($key, $value);
        }

        ModuleConfigQuery::resetConfigCache();
        parent::tearDown();
    }

    public function testEveryPlaceWritesWhatItWroteBeforeTheCoreWroteThem(): void
    {
        $this->everyWriterWrites();

        $printed = '';

        foreach (self::PLACES as $place => $parameters) {
            $written = $this->normalized($this->writtenByTheModule($place, 'LOCALE' === ($parameters['lang'] ?? null) ? ['context' => 'content', 'lang' => $this->locale()] : $parameters));
            $printed .= "=== {$place}\n".('sitemap.urls' === $place ? $this->entriesOfThePageMadeHere($written) : $written)."\n";
        }

        $record = getenv('PLACES_RECORD');

        if (\is_string($record) && '' !== $record) {
            $handlers = '';

            foreach (self::PLACES as $place => $_) {
                $handlers .= '--- writers of '.$place.', in the order of the renderer: '.implode(', ', $this->writersOf($place))."\n";
            }

            file_put_contents($record, $handlers.$printed);
            self::markTestSkipped('Recorded in '.$record);
        }

        self::assertStringEqualsFile(__DIR__.'/../../Fixtures/places/nine-places.txt', $printed);
    }

    private function renderer(): ThemeHookRenderer
    {
        return $this->getService(ThemeHookRenderer::class);
    }

    /**
     * What the writers of the module print on the place, in the order of the renderer, without the writers of other
     * modules. A writer that fails fails the test, where the renderer would log it and go on.
     *
     * @param array<string, mixed> $parameters
     */
    private function writtenByTheModule(string $place, array $parameters): string
    {
        $handlers = (new \ReflectionProperty(ThemeHookRenderer::class, 'handlers'))->getValue($this->renderer());
        $written = '';

        foreach ($handlers as $handler) {
            if ($handler->supports($place) && (str_starts_with($handler::class, 'TheliaCMS\\') || str_starts_with($handler::class, 'OpenStudio\\CmsBundle\\'))) {
                $written .= $handler->render($place, $parameters);
            }
        }

        return $written;
    }

    /**
     * @return list<string>
     */
    private function writersOf(string $place): array
    {
        $handlers = (new \ReflectionProperty(ThemeHookRenderer::class, 'handlers'))->getValue($this->renderer());
        $names = [];

        foreach ($handlers as $handler) {
            if ($handler->supports($place)) {
                $names[] = $handler::class;
            }
        }

        return $names;
    }

    /**
     * The sitemap lists every page of the test database, whose content depends on what ran before (a fresh database
     * holds the home page the module installs): only the entry of the page this test made is compared.
     */
    private function entriesOfThePageMadeHere(string $sitemap): string
    {
        preg_match_all('#<url>.*?</url>\n?#s', $sitemap, $entries);

        return implode('', array_filter($entries[0], static fn (string $entry): bool => str_contains($entry, '/livraison-et-retours<')));
    }

    private function normalized(string $text): string
    {
        $text = preg_replace('#<lastmod>[^<]*</lastmod>#', '<lastmod>DATE</lastmod>', $text) ?? $text;
        $text = preg_replace('#/pages/\d+/#', '/pages/ID/', $text) ?? $text;

        return preg_replace('#<loc>https?://[^/<]+#', '<loc>https://HOST', $text) ?? $text;
    }

    private function everyWriterWrites(): void
    {
        // Consent configured.
        TheliaCMS::setConfigValue(ConsentSettings::CLIENT_ID, 'a1b2c3');
        TheliaCMS::setConfigValue(ConsentSettings::COOKIES_VERSION, 'site-2026');

        // Typography set, and a component of the site with styles.
        $styles = $this->getService(SiteStyles::class);
        $styles->saveTypography(SiteTypography::fromArray(['h1' => ['size' => '2.5rem']], new \OpenStudio\CmsBundle\Settings\FontStacks()));
        $this->getService(SiteComponentRepository::class)->save(
            (new SiteComponentValidator())->validate(PriceTable::component('', '.price-table { color: red; }')),
            SiteComponentRepository::STATUS_READY,
        );

        // One script in each placement.
        $scripts = new PropelScriptRows();
        $scripts->add(new ScriptValues('Head tag', 'head', null, true, '<script>head();</script>', null), null);
        $scripts->add(new ScriptValues('Top tag', 'body_top', 'analytics', true, '<noscript>top</noscript>', null), null);
        $scripts->add(new ScriptValues('Bottom tag', 'body_bottom', null, true, '<script>bottom();</script>', null), null);

        // A published header zone.
        $zone = $this->ensuredZone();
        $this->writer()->saveContent((int) $zone->getId(), $this->locale(), Document::richText('<h2>Soldes</h2><p>Trente pourcents.</p>'));
        $this->writer()->publish((int) $zone->getId(), $this->locale());

        // The footer menu, on, with an entry on a published page.
        $page = $this->createPage('Livraison et retours');
        $menu = CmsMenuQuery::findShared('footer');

        if (!$menu instanceof CmsMenu) {
            $menu = (new CmsMenu())->setCode('footer');
            $menu->save();
        }

        (new CmsMenuItem())->setMenuId($menu->getId())->setParent(0)->setPosition(1)->setTargetType('page')->setTargetId((int) $page->getId())->save();
        TheliaCMS::setConfigValue('footer_menu_hook', '1');
        $this->getService(MenuCache::class)->invalidate();
        $this->getService(SitemapCache::class)->invalidate();

        // A product and a category with a published document.
        $writer = $this->getService(ContentWriter::class);

        foreach ([[CatalogueItemType::Product, '<p>Sur la fiche.</p>'], [CatalogueItemType::Category, '<p>Sur la rubrique.</p>']] as [$type, $html]) {
            $writer->saveContent($this->itemTarget($type, self::ITEM_ID, $this->locale()), Document::richText($html));
            $writer->publish($this->itemTarget($type, self::ITEM_ID, $this->locale()));
        }

        TheliaCMS::setConfigValue('item_content_hook', '1');

        // An administrator who may update pages, on a served page.
        $request = Request::create('/livraison');
        $session = new Session(new MockArraySessionStorage());
        $session->setAdminUser((new FixtureFactory($this->getPropelConnection()))->admin());
        $request->setSession($session);
        $request->attributes->set('_cms_served_page_id', (int) $page->getId());
        $stack = $this->getService(RequestStack::class);
        $this->replaced = $stack->pop();
        $stack->push($request);
        $this->pushed = $request;
    }
}

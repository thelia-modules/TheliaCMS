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

namespace TheliaCMS\Tests\Integration\Zone;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Tests\Contract\Admin\HeaderZoneScreenContract;
use OpenStudio\CmsBundle\Zone\HeaderZone;
use Propel\Runtime\ActiveQuery\Criteria;
use Symfony\Component\DomCrawler\Crawler;
use Thelia\Core\Security\AccessManager;
use Thelia\Model\LangQuery;
use Thelia\Model\ModuleQuery;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Model\Map\CmsPageTableMap;
use TheliaCMS\Tests\Integration\ReadsTheHeaderZone;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * The header zone as the editor and the visitor meet it on Thelia: the contract of the screen, and what only a shop has,
 * the notice of the module HeaderHighlights, the page `/` of the shop, the navigation and the settings of the back
 * office, and the address a page that became the zone still answers at.
 */
final class HeaderZoneScreenTest extends AdminScreenTestCase
{
    use HeaderZoneScreenContract;
    use ReadsTheHeaderZone;

    public function testTheScreenWarnsWhileHeaderHighlightsIsActive(): void
    {
        $zone = $this->ensuredZone();
        $url = \sprintf('/admin/cms/pages/%d/content', $zone->getId());

        ModuleQuery::create()->filterByCode('HeaderHighlights')->update(['Activate' => 0]);
        self::assertStringNotContainsString('HeaderHighlights', $this->screen($url)->filter('[data-testid="cms-content-notes"]')->text());

        ModuleQuery::create()->filterByCode('HeaderHighlights')->update(['Activate' => 1]);
        self::assertStringContainsString('HeaderHighlights', $this->screen($url)->filter('[data-testid="cms-content-notes"]')->text());
    }

    public function testTheSideNavigationAndTheSettingsLeadToTheZone(): void
    {
        self::assertSame(1, $this->screen('/admin/cms/pages')->filter('[data-testid="bo-nav-cms-header-zone"]')->count());
        self::assertSame(1, $this->screen('/admin/cms/settings')->filter('[data-testid="cms-settings-header-zone"]')->count());
    }

    public function testThePublishedZoneIsDrawnOnAPageOfTheShopToo(): void
    {
        $zone = $this->ensuredZone();
        $this->pageWriter()->saveContent((int) $zone->getId(), $this->locale(), Document::richText('<h2>Soldes</h2><p>Bandeau cyanotype de la zone.</p>'));
        $this->pageWriter()->publish((int) $zone->getId(), $this->locale());

        $this->client->request('GET', '/');
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertStringContainsString('Bandeau cyanotype de la zone.', (string) $this->client->getResponse()->getContent(), 'A page of the shop carries it too.');
    }

    public function testThePageOfTheZoneAnswers404AtItsAddress(): void
    {
        $page = $this->createPage('Zone qui a une adresse');
        $path = (string) parse_url((string) $page->getUrl($this->locale()), \PHP_URL_PATH);

        $this->client->request('GET', $path);
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), 'Online, the page answers: what follows is the zone flag.');

        $this->getPropelConnection()->exec(\sprintf('UPDATE cms_page SET model = 2, visible = 1 WHERE id = %d', $page->getId()));
        CmsPageTableMap::clearInstancePool();

        $this->client->request('GET', $path);
        self::assertSame(404, $this->client->getResponse()->getStatusCode(), 'A visible zone holding a published version is no page of the site.');
    }

    protected function openScreen(string $url): Crawler
    {
        return $this->screen($url);
    }

    protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int
    {
        return $this->send($method, $url, $parameters, [] === $server ? self::SAME_SITE : $server);
    }

    protected function lastLocation(): string
    {
        return (string) $this->client->getResponse()->headers->get('Location');
    }

    protected function signInAsViewerOfPages(): void
    {
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([CmsResources::PAGE => [AccessManager::VIEW]]));
    }

    protected function signInWithNoRightOnPages(): void
    {
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([CmsResources::SETTINGS => [AccessManager::VIEW]]));
    }

    protected function headerZone(): HeaderZone
    {
        CmsPageTableMap::clearInstancePool();

        return $this->getService(HeaderZone::class);
    }

    protected function pageWriter(): CmsPageWriter
    {
        return $this->getService(CmsPageWriter::class);
    }

    protected function languages(): Languages
    {
        return $this->getService(Languages::class);
    }

    protected function anotherLocale(): string
    {
        $other = LangQuery::create()->filterByActive(true)->filterByLocale($this->locale(), Criteria::NOT_EQUAL)->orderByPosition()->findOne();
        self::assertNotNull($other);

        return (string) $other->getLocale();
    }

    protected function aPublishedPage(string $title): int
    {
        return (int) $this->createPage($title)->getId();
    }

    protected function pathOf(int $pageId): string
    {
        CmsPageTableMap::clearInstancePool();

        return (string) parse_url((string) CmsPageQuery::create()->findPk($pageId)?->getUrl($this->locale()), \PHP_URL_PATH);
    }

    protected function visit(string $path): string
    {
        $this->client->request('GET', $path);
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), $path);

        return (string) $this->client->getResponse()->getContent();
    }

    protected function binAndVisibility(int $pageId): array
    {
        CmsPageTableMap::clearInstancePool();
        $stored = CmsPageQuery::create()->findPk($pageId);
        self::assertNotNull($stored);

        return ['binned' => null !== $stored->getDeletedAt(), 'visible' => 1 === (int) $stored->getVisible()];
    }
}

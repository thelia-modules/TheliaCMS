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

namespace TheliaCMS\Tests\Integration\Menu;

use OpenStudio\CmsBundle\Menu\Admin\CmsMenuRepository;
use OpenStudio\CmsBundle\Menu\Admin\CmsMenuWriter;
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Tests\Contract\Admin\MenuScreenContract;
use Propel\Runtime\ActiveQuery\Criteria;
use Symfony\Component\DomCrawler\Crawler;
use Thelia\Core\Security\AccessManager;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * The menu screens on Thelia, in the layout of its back office: the contract of the screens. What is this host's own
 * (the kinds of the catalogue, the legacy `edit_language_id` link, the flag) stays in `MenuScreenHostTest`.
 */
final class MenuScreenTest extends AdminScreenTestCase
{
    use MenuScreenContract;

    protected function setUp(): void
    {
        parent::setUp();

        $writer = $this->getService(CmsMenuWriter::class);

        foreach ($this->getService(CmsMenuRepository::class)->sharedMenus() as $menu) {
            $writer->deleteMenu($menu);
        }

        $this->getService(MenuCache::class)->invalidate();
    }

    protected function openScreen(string $url): Crawler
    {
        return $this->screen($url);
    }

    protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int
    {
        return $this->send($method, $url, $parameters, [] === $server ? self::SAME_SITE : $server);
    }

    protected function lastScreen(): Crawler
    {
        return $this->client->getCrawler();
    }

    protected function lastLocation(): string
    {
        return (string) $this->client->getResponse()->headers->get('Location');
    }

    protected function lastBody(): string
    {
        return (string) $this->client->getInternalResponse()->getContent();
    }

    protected function lastStatus(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    protected function signInAsViewerOfTheMenus(): void
    {
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([CmsResources::MENU => [AccessManager::VIEW]]));
    }

    protected function twoLocales(): array
    {
        $default = Lang::getDefaultLanguage()->getLocale();
        $other = LangQuery::create()->filterByLocale($default, Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($other);

        return [$default, $other->getLocale()];
    }

    protected function givenAPage(string $title, bool $binned = false): int
    {
        $page = $this->createPage($title);

        if ($binned) {
            $this->getService(CmsPageWriter::class)->moveToTrash((int) $page->getId());
        }

        return (int) $page->getId();
    }
}

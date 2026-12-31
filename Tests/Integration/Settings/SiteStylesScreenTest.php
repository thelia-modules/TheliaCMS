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

namespace TheliaCMS\Tests\Integration\Settings;

use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Tests\Contract\Settings\SiteStylesScreenContract;
use Symfony\Component\DomCrawler\Crawler;
use Thelia\Core\Security\AccessManager;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * The screen of the styles of the site in the back office of Thelia, on Flexy.
 */
final class SiteStylesScreenTest extends AdminScreenTestCase
{
    use SiteStylesScreenContract;

    private int $logged = 0;

    /** Flexy declares the variables its buttons do not read: they would be settings that change nothing. */
    public function testTheSizesOfTheButtonsAreNotOffered(): void
    {
        $screen = $this->openScreen('/admin/cms/styles');

        self::assertGreaterThan(20, $screen->filterXPath('//*[@data-kind="color"]')->count(), 'The colours of Flexy.');
        self::assertSame(3, $screen->filterXPath('//*[@data-kind="font"]')->count());
        self::assertSame(0, $screen->filterXPath('//*[contains(@data-cms-style, "-button-")]')->count());
    }

    protected function serviceOfTheHost(string $class): object
    {
        return $this->getService($class);
    }

    protected function openScreen(string $url): Crawler
    {
        return $this->screen($url);
    }

    protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int
    {
        return $this->send($method, $url, $parameters, [] === $server ? self::SAME_SITE : $server);
    }

    protected function sendFiles(string $url, array $parameters, array $files): int
    {
        $this->client->request('POST', $url, $parameters, $files, self::SAME_SITE);

        return $this->client->getResponse()->getStatusCode();
    }

    protected function followTheRedirect(): Crawler
    {
        return $this->client->followRedirect();
    }

    protected function lastBody(): string
    {
        return (string) $this->client->getInternalResponse()->getContent();
    }

    protected function signInWithRights(array $rights): void
    {
        $grants = array_map(static fn (array $levels): array => array_map(static fn (AccessLevel $level): string => match ($level) {
            AccessLevel::View => AccessManager::VIEW,
            AccessLevel::Create => AccessManager::CREATE,
            AccessLevel::Update => AccessManager::UPDATE,
            AccessLevel::Delete => AccessManager::DELETE,
        }, $levels), $rights);

        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin($grants));
    }

    protected function beginActivityLog(): void
    {
        $this->logged = (int) $this->getPropelConnection()->query('SELECT COALESCE(MAX(id), 0) FROM admin_log')->fetchColumn();
    }

    protected function activityLogged(): array
    {
        return $this->getPropelConnection()->query('SELECT action, message, resource FROM admin_log WHERE id > '.$this->logged.' ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC);
    }
}

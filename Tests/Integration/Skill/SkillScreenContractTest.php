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

namespace TheliaCMS\Tests\Integration\Skill;

use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Skill\SkillRepository;
use OpenStudio\CmsBundle\Skill\Storage\SkillRows;
use OpenStudio\CmsBundle\Tests\Contract\Admin\SkillScreenContract;
use Symfony\Component\DomCrawler\Crawler;
use Thelia\Core\Security\AccessManager;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Skill\PropelSkillRows;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * The skills screen on Thelia, in the layout of its back office: the contract of the screen.
 */
final class SkillScreenContractTest extends AdminScreenTestCase
{
    use SkillScreenContract;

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

    protected function followTheRedirect(): Crawler
    {
        return $this->client->followRedirect();
    }

    protected function signInWithAccess(string $resource, AccessLevel $access): void
    {
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([
            $resource => [\constant(AccessManager::class.'::'.strtoupper($access->name))],
        ]));
    }

    protected function skillRows(): SkillRows
    {
        return $this->getService(PropelSkillRows::class);
    }

    protected function sowSkills(): void
    {
        $this->getService(SkillRepository::class)->sow();
    }
}

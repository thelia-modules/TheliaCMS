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

namespace TheliaCMS\Tests\Integration\Form;

use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Form\Storage\SubmissionRows;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Tests\Contract\Admin\SubmissionScreenContract;
use Symfony\Component\DomCrawler\Crawler;
use Thelia\Core\Security\AccessManager;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Form\PropelFormRows;
use TheliaCMS\Form\PropelSubmissionRows;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * The answers of a form on Thelia, in the layout of its back office: the contract of the screens.
 */
final class SubmissionScreenTest extends AdminScreenTestCase
{
    use ReadsTheAdminLog;
    use SubmissionScreenContract;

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

    protected function lastLocation(): string
    {
        return (string) $this->client->getResponse()->headers->get('Location');
    }

    protected function lastBody(): string
    {
        return (string) $this->client->getInternalResponse()->getContent();
    }

    protected function lastHeader(string $name): string
    {
        return (string) $this->client->getResponse()->headers->get($name);
    }

    protected function formRows(): FormRows
    {
        return $this->getService(PropelFormRows::class);
    }

    protected function submissionRows(): SubmissionRows
    {
        return $this->getService(PropelSubmissionRows::class);
    }

    protected function twoLocales(): array
    {
        $default = Lang::getDefaultLanguage()->getLocale();
        $other = LangQuery::create()->filterByLocale($default, \Propel\Runtime\ActiveQuery\Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($other);

        return [$default, $other->getLocale()];
    }
}

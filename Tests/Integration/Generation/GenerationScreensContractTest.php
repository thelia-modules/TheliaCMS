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

namespace TheliaCMS\Tests\Integration\Generation;

use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Tests\Contract\Generation\GenerationScreensContract;
use Propel\Runtime\ActiveQuery\Criteria;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\RouterInterface;
use Thelia\Core\HttpFoundation\Session\Session;
use Thelia\Core\Security\AccessManager;
use Thelia\Domain\Ai\AiGatewayInterface;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;
use TheliaCMS\Tests\Support\FakeAiGateway;

/**
 * The screens of the generator on Thelia, in the layout of its back office, against a recorded API; and what is this
 * host's own: the editor of an item of the catalogue keeps its routes of the generator.
 */
final class GenerationScreensContractTest extends AdminScreenTestCase
{
    use GenerationScreensContract;

    private FakeAiGateway $api;

    private ?Lang $backOfficeLanguage = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->api = new FakeAiGateway();
        static::getContainer()->set(AiGatewayInterface::class, $this->api);
        $this->getService(SectionCatalog::class)->reset();
    }

    public function testTheRoutesOfTheGeneratorOfAnItemOfTheCatalogueStayWithThisHost(): void
    {
        $router = $this->getService(RouterInterface::class);

        foreach (['generate', 'revise', 'section', 'translate'] as $action) {
            self::assertSame(\sprintf('/admin/cms/catalogue/content/7/content/%s', $action), $router->generate('admin.cms.catalogue.content.'.$action, ['type' => 'content', 'id' => 7]), $action);
        }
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

    protected function lastBody(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    protected function signInWithoutTheGenerator(): void
    {
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([CmsResources::PAGE => [AccessManager::VIEW, AccessManager::UPDATE]]));
    }

    protected function signInWithEveryRightBut(string $right): void
    {
        $every = [AccessManager::VIEW, AccessManager::CREATE, AccessManager::UPDATE, AccessManager::DELETE];

        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin(array_fill_keys(array_values(array_diff(CmsResources::all(), [$right])), $every)));
    }

    protected function modelAnswers(string ...$texts): void
    {
        foreach ($texts as $text) {
            $this->api->answer(FakeAiGateway::response($text));
        }
    }

    protected function callsToTheModel(): int
    {
        return \count($this->api->requests);
    }

    protected function latestPromptToTheModel(): string
    {
        $messages = $this->api->requests[array_key_last($this->api->requests)]->messages;

        return $messages[array_key_last($messages)]->content;
    }

    protected function readTheBackOfficeIn(string $locale): void
    {
        // The session keeps the language of the back office from the login on, or from the switch of the profile menu.
        $this->backOfficeLanguage = LangQuery::create()->findOneByLocale($locale);
        $this->getService(EventDispatcherInterface::class)->addListener(KernelEvents::REQUEST, function (RequestEvent $event): void {
            $session = $event->getRequest()->hasSession(true) ? $event->getRequest()->getSession() : null;

            if ($session instanceof Session && $this->backOfficeLanguage instanceof Lang) {
                $session->setAdminLang($this->backOfficeLanguage);
            }
        }, 199);
    }

    protected function pageWriter(): CmsPageWriter
    {
        return $this->getService(CmsPageWriter::class);
    }

    protected function adminPages(): CmsPageAdminRepository
    {
        return $this->getService(CmsPageAdminRepository::class);
    }

    protected function siteComponents(): SiteComponentRepository
    {
        return $this->getService(SiteComponentRepository::class);
    }

    protected function twoLocales(): array
    {
        $default = Lang::getDefaultLanguage()->getLocale();
        $other = LangQuery::create()->filterByLocale($default, Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($other);

        return [$default, $other->getLocale()];
    }
}

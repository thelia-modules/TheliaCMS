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

namespace TheliaCMS\Tests\Integration\Security;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Tests\Support\SessionClosedOnceStreamed;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Thelia\Model\Admin;
use Thelia\Model\ConfigQuery;
use Thelia\Model\Lang;
use Thelia\Model\ModuleConfigQuery;
use Thelia\Test\FixtureFactory;
use Thelia\Test\WebIntegrationTestCase;
use TheliaCMS\Generation\Ai\AiAvailability;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Tests\Integration\BuildsItemTargets;
use TheliaCMS\Tests\Integration\Page\SavedDraft;
use TheliaCMS\Tests\Integration\ReadsTheHeaderZone;
use TheliaCMS\Tests\Support\FakeAiAvailability;

/**
 * The screens of the CMS, requested over HTTP by a logged-in administrator.
 *
 * Requests go through the whole kernel: routing, the guard of `/admin/cms`, the
 * controller and the template. A token is always read from the screen that
 * renders the action, so a template that forgets it fails the test.
 */
abstract class AdminScreenTestCase extends WebIntegrationTestCase
{
    use BuildsItemTargets;

    use ReadsTheHeaderZone;

    /**
     * What a browser adds to a request sent by a page of the same site. The
     * Symfony forms of the module check it on top of the back-office token.
     */
    protected const array SAME_SITE = ['HTTP_SEC_FETCH_SITE' => 'same-origin'];

    protected const array XHR = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_SEC_FETCH_SITE' => 'same-origin'];

    private AdminInSession $session;

    /**
     * The AI of the shop as the screens see it: available for every usage, the
     * database of the tests having no connection nor model. A test that wants
     * the AI off turns it off here, before the first screen it requests.
     */
    protected FakeAiAvailability $ai;

    protected function setUp(): void
    {
        parent::setUp();

        if ('default-twig' !== ConfigQuery::read('active-admin-template')) {
            self::markTestSkipped('The screens of the module are written for the default-twig back office, which this shop does not run.');
        }

        $this->ai = FakeAiAvailability::everythingAvailable();
        static::getContainer()->set(AiAvailability::class, $this->ai);

        $this->session = new AdminInSession();
        $this->dispatcher()->addSubscriber($this->session);
        $this->session->logIn((new FixtureFactory($this->getPropelConnection()))->admin());
    }

    protected function tearDown(): void
    {
        // A test skipped in setUp() never logged anyone in.
        if (isset($this->session)) {
            $this->session->logOut();
            $this->dispatcher()->removeSubscriber($this->session);
        }

        parent::tearDown();

        // The rollback takes back the settings a test saved, not the copy the
        // shop keeps of them in memory for the rest of the run.
        ModuleConfigQuery::resetConfigCache();
    }

    protected function logInAs(Admin $admin): void
    {
        $this->session->logIn($admin);
    }

    protected function logOut(): void
    {
        $this->session->logOut();
    }

    protected function screen(string $url): Crawler
    {
        $crawler = $this->client->request('GET', $url);

        self::assertSame(200, $this->client->getResponse()->getStatusCode(), \sprintf('%s answers %d.', $url, $this->client->getResponse()->getStatusCode()));

        return $crawler;
    }

    /**
     * The token carried by the form of the screen posting to the given address.
     */
    protected function tokenOfTheForm(Crawler $screen, string $action): string
    {
        $forms = $screen->filter('form')->reduce(
            static fn (Crawler $form): bool => parse_url((string) $form->attr('action'), \PHP_URL_PATH) === $action,
        );

        self::assertGreaterThan(0, $forms->count(), \sprintf('No form of the screen posts to %s.', $action));

        $token = $forms->first()->filter('input[name="_token"]');

        self::assertSame(1, $token->count(), \sprintf('The form posting to %s carries no token.', $action));

        return (string) $token->attr('value');
    }

    /**
     * The version of the draft the screen shows, which a write must post back.
     */
    protected function draftVersionOf(Crawler $screen): string
    {
        $field = $screen->filter('input[name="draft_version"]');

        self::assertGreaterThan(0, $field->count(), 'The screen carries no draft version.');

        return (string) $field->first()->attr('value');
    }

    /**
     * The token the layout of the back office gives its scripts.
     */
    protected function tokenOfTheScripts(Crawler $screen): string
    {
        $meta = $screen->filter('meta[name="bo-token"]');

        self::assertSame(1, $meta->count(), 'The layout renders no token for the scripts.');

        return (string) $meta->attr('content');
    }

    /**
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $server
     */
    protected function send(string $method, string $url, array $parameters = [], array $server = self::SAME_SITE): int
    {
        $this->client->request($method, $url, $parameters, [], $server);

        return $this->client->getResponse()->getStatusCode();
    }

    /**
     * A detail of the Symfony form theme that moves with the version of Symfony, not with the module: since
     * twig-bridge 7.4.24 the labels of the choices of an expanded choice (radios, checkboxes) no longer carry the
     * `required` class (`label_required: false` in `choice_widget_expanded`). A bytes test applies this to the
     * screen AND to the recorded bytes, so both print the choices the same way on any version.
     */
    protected static function withoutTheRequiredClassOfChoiceLabels(string $html): string
    {
        return str_replace('class="form-check-label required"', 'class="form-check-label"', $html);
    }

    /**
     * A detail of the language switcher of the Thelia back office (the `BoLanguageSwitcher` component of the core) that
     * moves with the version of Thelia, not with the module: the spaces before its first tag (four more on Thelia `main`
     * in December 2026), at the start of a line or after another tag on the same line (the sheet of a media). A bytes
     * test applies this to the screen AND to the recorded bytes.
     */
    protected static function withoutTheMarginOfTheLanguageSwitcher(string $html): string
    {
        return (string) preg_replace('/[ \t]*(<div class="dropdown" data-testid="bo-language-switcher">)/', '$1', $html);
    }

    /**
     * A detail of the layout of the Thelia back office (thelia-templates/default-twig) that moves with its version, not
     * with the module: since December 2026 its `<main>` carries `id="bo-main-content" tabindex="-1"`, the target of the
     * skip link. A bytes test applies this to the screen AND to the recorded bytes.
     */
    protected static function withoutTheSkipLinkTargetOfTheMain(string $html): string
    {
        return (string) preg_replace('/(<main\b[^>]*?) id="bo-main-content" tabindex="-1"/', '$1', $html);
    }

    protected function locale(): string
    {
        return Lang::getDefaultLanguage()->getLocale();
    }

    protected function createPage(string $title, bool $published = true): CmsPage
    {
        $writer = $this->getService(CmsPageWriter::class);
        \assert($writer instanceof CmsPageWriter);

        $page = new CmsPage();
        $page->setParent(0)->setPosition(0)->setVisible(1)->setPageType('default');

        SavedDraft::of($writer, $page, $this->locale(), new PageDraft(title: $title));
        $writer->saveContent((int) $page->getId(), $this->locale(), Document::richText(\sprintf('<h1>%s</h1><p>Written for the test.</p>', $title)));

        if ($published) {
            $writer->publish((int) $page->getId(), $this->locale());
        }

        return $page;
    }

    /**
     * From now on a streamed answer finds its session as a web server leaves it: written, closed, and impossible to open
     * again once the first event is out. The command line sends nothing before the end and would let it be opened.
     */
    protected function closeTheSessionOnceStreamed(): void
    {
        $this->dispatcher()->addListener(KernelEvents::RESPONSE, static function (ResponseEvent $event): void {
            if (!$event->isMainRequest() || !$event->getResponse() instanceof StreamedResponse) {
                return;
            }

            $session = $event->getRequest()->getSession();
            \assert($session instanceof Session);
            $class = $session::class;
            $closed = new $class(new SessionClosedOnceStreamed($session->getName()));
            $closed->setId($session->getId());
            $closed->replace($session->all());
            $closed->save();
            $event->getRequest()->setSession($closed);
        }, -2000);
    }

    private function dispatcher(): EventDispatcherInterface
    {
        $dispatcher = $this->getService(EventDispatcherInterface::class);
        \assert($dispatcher instanceof EventDispatcherInterface);

        return $dispatcher;
    }
}

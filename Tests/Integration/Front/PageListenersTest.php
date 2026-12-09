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

use OpenStudio\CmsBundle\Page\ServedPage;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use TheliaCMS\Page\CmsPageViewListener;
use TheliaCMS\Sitemap\SitemapThemeHook;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\TheliaCMS;
use TheliaCMS\Vitrine\NotFoundPageListener;

/**
 * What the Thelia listeners keep for themselves now that the core answers: which request they answer, and
 * what they leave on it.
 */
final class PageListenersTest extends CmsIntegrationTestCase
{
    private ?string $previous = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->previous = TheliaCMS::getConfigValue('404_page_id');
        $this->useAnInstalledFrontTheme();
    }

    protected function tearDown(): void
    {
        TheliaCMS::setConfigValue('404_page_id', $this->previous);

        parent::tearDown();
    }

    public function testAPageIsServedAndNamedOnTheRequest(): void
    {
        $page = $this->createPage('Servie', html: '<p>Servie</p>');
        $request = $this->requestFor((int) $page->getId());

        $event = new ViewEvent(static::$kernel, $request, HttpKernelInterface::MAIN_REQUEST, null);
        $this->getService(CmsPageViewListener::class)->onKernelView($event);

        self::assertSame(200, $event->getResponse()?->getStatusCode());
        self::assertSame((int) $page->getId(), $request->attributes->get(ServedPage::PAGE));
        self::assertSame((int) $page->getId(), $request->attributes->get(TheliaCMS::SERVED_PAGE_ATTRIBUTE));
        self::assertNotNull($request->attributes->get(ServedPage::HEAD));
        self::assertNull($request->attributes->get(ServedPage::STAND_IN));
    }

    public function testAnotherViewASubRequestAndAMissingIdAreNotServed(): void
    {
        $page = $this->createPage('Servie');
        $listener = $this->getService(CmsPageViewListener::class);

        $other = $this->requestFor((int) $page->getId());
        $other->attributes->set('_view', 'contact');
        $event = new ViewEvent(static::$kernel, $other, HttpKernelInterface::MAIN_REQUEST, null);
        $listener->onKernelView($event);
        self::assertNull($event->getResponse());

        $sub = new ViewEvent(static::$kernel, $this->requestFor((int) $page->getId()), HttpKernelInterface::SUB_REQUEST, null);
        $listener->onKernelView($sub);
        self::assertNull($sub->getResponse());

        $this->expectException(NotFoundHttpException::class);
        $listener->onKernelView(new ViewEvent(static::$kernel, $this->requestFor(0), HttpKernelInterface::MAIN_REQUEST, null));
    }

    public function testTheStandInIsNamedOnTheRequestAndOnlyAnAnswerToANotFoundIsServed(): void
    {
        $standIn = $this->createPage('Introuvable', html: '<p>Introuvable</p>');
        TheliaCMS::setConfigValue('404_page_id', (string) $standIn->getId());
        $listener = $this->getService(NotFoundPageListener::class);

        $request = Request::create('/rien');
        $event = new ExceptionEvent(static::$kernel, $request, HttpKernelInterface::MAIN_REQUEST, new NotFoundHttpException());
        $listener->onKernelException($event);

        self::assertSame(404, $event->getResponse()?->getStatusCode());
        self::assertSame((int) $standIn->getId(), $request->attributes->get(ServedPage::STAND_IN));
        self::assertSame((int) $standIn->getId(), $request->attributes->get(ServedPage::PAGE));
        self::assertNotNull($request->attributes->get(ServedPage::HEAD));

        $other = new ExceptionEvent(static::$kernel, Request::create('/rien'), HttpKernelInterface::MAIN_REQUEST, new \RuntimeException('boom'));
        $listener->onKernelException($other);
        self::assertNull($other->getResponse(), 'A failure is not a missing address.');

        $sub = new ExceptionEvent(static::$kernel, Request::create('/rien'), HttpKernelInterface::SUB_REQUEST, new NotFoundHttpException());
        $listener->onKernelException($sub);
        self::assertNull($sub->getResponse());
    }

    public function testTheHookAnswersTheSitemapHookOnly(): void
    {
        $hook = $this->getService(SitemapThemeHook::class);

        self::assertTrue($hook->supports('sitemap.urls'));
        self::assertFalse($hook->supports('main.head-bottom'));
    }

    private function requestFor(int $pageId): Request
    {
        $request = Request::create('/une-page?'.TheliaCMS::PAGE_VIEW.'_id='.$pageId);
        $request->attributes->set('_view', TheliaCMS::PAGE_VIEW);

        return $request;
    }
}

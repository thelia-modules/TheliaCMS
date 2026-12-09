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

namespace TheliaCMS\Tests\Integration\Seo;

use OpenStudio\CmsBundle\Page\Head\PageHead;
use SEOne\Event\AlternateHreflangEvent;
use SEOne\Event\SEOneUrlEvent;
use SEOne\Event\SEOneUrlEvents;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Thelia\Model\LangQuery;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Seo\CmsPageSeoElement;
use TheliaCMS\Seo\RequestPageHead;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\TheliaCMS;

/**
 * What SEOne is told of a page, case by case: which head is read for a request, what the element answers,
 * and what the listeners leave alone.
 */
final class RequestPageHeadTest extends CmsIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!class_exists(SEOneUrlEvent::class)) {
            self::markTestSkipped('SEOne is not installed on this shop.');
        }
    }

    public function testTheHeadOfTheRequestIsReadThenOneIsComputedForAPageView(): void
    {
        $page = $this->createPage('Nos tarifs');
        $heads = $this->getService(RequestPageHead::class);

        $computed = $heads->of($this->pageRequest($page));
        self::assertInstanceOf(PageHead::class, $computed);
        self::assertSame((int) $page->getId(), $computed->pageId);

        $carried = new PageHead(...[...get_object_vars($computed), 'title' => 'Carried by the request']);
        $request = Request::create('/nothing');
        $request->attributes->set(TheliaCMS::PAGE_HEAD_ATTRIBUTE, $carried);
        self::assertSame($carried, $heads->of($request), 'The one of the request, whatever the view.');
    }

    public function testAnotherViewOrNoPageIdHasNoHead(): void
    {
        $page = $this->createPage('Nos tarifs');
        $heads = $this->getService(RequestPageHead::class);

        $product = Request::create('/p?'.TheliaCMS::PAGE_VIEW.'_id='.$page->getId());
        $product->attributes->set('_view', 'product');
        $noId = Request::create('/p');
        $noId->attributes->set('_view', TheliaCMS::PAGE_VIEW);
        $zero = Request::create('/p?'.TheliaCMS::PAGE_VIEW.'_id=0');
        $zero->attributes->set('_view', TheliaCMS::PAGE_VIEW);

        self::assertNull($heads->of($product), 'A product page that happens to carry the query parameter.');
        self::assertNull($heads->of($noId));
        self::assertNull($heads->of($zero));
    }

    public function testADraftHasAHeadToo(): void
    {
        $draft = $this->createPage('Brouillon', published: false);
        $this->localized($draft)->setMetaTitle('Brouillon pour Google')->save();
        $published = $this->createPage('Publiée');

        $heads = $this->getService(RequestPageHead::class);

        $draftHead = $heads->forPage((int) $draft->getId());
        $publishedHead = $heads->forPage((int) $published->getId());
        self::assertNotNull($draftHead);
        self::assertNotNull($publishedHead);

        self::assertSame('Brouillon pour Google', $draftHead->title);
        self::assertSame('noindex, nofollow', $draftHead->metaRobots, 'A draft is never indexed.');
        self::assertNull($publishedHead->metaRobots, 'The published page is read first: its head, not the one of its draft.');
        self::assertNull($heads->forPage(987654));
    }

    public function testAStandInIsMarkedForItsOwnPageOnly(): void
    {
        $page = $this->createPage('Introuvable');
        $other = $this->createPage('Autre');
        $heads = $this->getService(RequestPageHead::class);

        $own = $this->pageRequest($page);
        $own->attributes->set(TheliaCMS::STAND_IN_PAGE_ATTRIBUTE, (int) $page->getId());
        $another = $this->pageRequest($page);
        $another->attributes->set(TheliaCMS::STAND_IN_PAGE_ATTRIBUTE, (int) $other->getId());

        self::assertTrue($heads->of($own)?->standIn);
        self::assertFalse($heads->of($another)?->standIn, 'The marker names another page.');
        self::assertFalse($heads->of($this->pageRequest($page))?->standIn);
        self::assertTrue($this->inRequest($own, static fn (): ?bool => $heads->forPage((int) $page->getId())?->standIn));
        self::assertFalse($this->inRequest($another, static fn (): ?bool => $heads->forPage((int) $page->getId())?->standIn));
    }

    public function testTheHeadOfAnotherPageOnTheRequestIsNotTheOneAskedFor(): void
    {
        $page = $this->createPage('Nos tarifs');
        $other = $this->createPage('Nos horaires');
        $heads = $this->getService(RequestPageHead::class);
        $request = Request::create('/nothing');
        $carried = $heads->forPage((int) $page->getId());
        $request->attributes->set(TheliaCMS::PAGE_HEAD_ATTRIBUTE, $carried);

        $asked = $this->inRequest($request, static fn (): ?PageHead => $heads->forPage((int) $other->getId()));

        self::assertSame((int) $other->getId(), $asked?->pageId);
        self::assertSame($carried, $this->inRequest($request, static fn (): ?PageHead => $heads->forPage((int) $page->getId())));
    }

    public function testTheElementAnswersFromTheHead(): void
    {
        $page = $this->createPage('Nos services');
        $this->localized($page)->setMetaDescription('Ce que nous faisons')->save();
        $element = $this->getService(CmsPageSeoElement::class);
        $id = (int) $page->getId();

        self::assertSame('Ce que nous faisons', $element->getSeoPageDesc($id));
        self::assertSame('Nos services', $element->getSeoPageH1($id, TheliaCMS::PAGE_VIEW));
        self::assertNotSame('', $element->getSeoMicroData($id, TheliaCMS::PAGE_VIEW));
        // A page that does not exist: nothing to describe, and no error, which would turn the 404 page into a 500.
        self::assertSame('', $element->getSeoMicroData(987654, TheliaCMS::PAGE_VIEW));
        self::assertSame('', $element->getSeoMicroData(0, TheliaCMS::PAGE_VIEW));
        self::assertSame('', $element->getSeoMicroData('', TheliaCMS::PAGE_VIEW));
        self::assertSame([], $element->getSeoBreadcrumb(0));
    }

    public function testAnAnswerAlreadyGivenToTheCanonicalEventIsLeftAlone(): void
    {
        $typed = $this->createPage('Nos tarifs');
        $this->localized($typed)->setCanonical('https://www.example.com/tarifs')->save();
        $request = $this->pageRequest($typed);

        $event = $this->inRequest($request, function (): SEOneUrlEvent {
            $event = new SEOneUrlEvent();
            $event->setUrl('https://first.example/answer');
            $this->getService(EventDispatcherInterface::class)->dispatch($event, SEOneUrlEvents::GENERATE_CANONICAL);

            return $event;
        });

        self::assertSame('https://first.example/answer', $event->getUrl());
    }

    public function testAViewThatIsNotAPageIsLeftToSeoOneByBothListeners(): void
    {
        $typed = $this->createPage('Nos tarifs');
        $this->localized($typed)->setCanonical('https://www.example.com/tarifs')->save();
        $request = Request::create('/un-produit?'.TheliaCMS::PAGE_VIEW.'_id='.$typed->getId());
        $request->attributes->set('_view', 'product');

        $canonical = $this->inRequest($request, function (): ?string {
            $event = new SEOneUrlEvent();
            $this->getService(EventDispatcherInterface::class)->dispatch($event, SEOneUrlEvents::GENERATE_CANONICAL);

            return $event->getUrl();
        });
        $lang = LangQuery::create()->filterByLocale($this->locale())->findOne();
        self::assertNotNull($lang);
        $hreflang = $this->inRequest($request, function () use ($request, $lang): string {
            $event = new AlternateHreflangEvent($lang, $request);
            $this->getService(EventDispatcherInterface::class)->dispatch($event, AlternateHreflangEvent::BASE_EVENT_NAME);

            return $event->getUrl();
        });

        self::assertNotSame('https://www.example.com/tarifs', $canonical, 'SEOne builds its own for a product.');
        self::assertNotSame('', $hreflang, 'SEOne keeps the address it filled in: the module only answers for pages.');
    }

    private function localized(CmsPage $page): CmsPage
    {
        return $page->setLocale($this->locale());
    }

    private function pageRequest(CmsPage $page): Request
    {
        $request = Request::create('/p?'.TheliaCMS::PAGE_VIEW.'_id='.$page->getId());
        $request->attributes->set('_view', TheliaCMS::PAGE_VIEW);

        return $request;
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function inRequest(Request $request, callable $work): mixed
    {
        $stack = $this->getService(RequestStack::class);
        $pushedByTheTestCase = $stack->pop();

        if ($pushedByTheTestCase?->hasSession()) {
            $request->setSession($pushedByTheTestCase->getSession());
        }

        $stack->push($request);

        try {
            return $work();
        } finally {
            $stack->pop();

            if (null !== $pushedByTheTestCase) {
                $stack->push($pushedByTheTestCase);
            }
        }
    }
}

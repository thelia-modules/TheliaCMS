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

namespace TheliaCMS\Tests\Integration\Locale;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use TheliaCMS\Locale\AlternateUrls;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Integration\PublishesInOtherLanguages;
use TheliaCMS\TheliaCMS;

/**
 * The language switcher of Thelia over the address rule of the core: the address of a page in each
 * language, what is advertised, and the address of any other view in another language.
 */
final class AlternateUrlsTest extends CmsIntegrationTestCase
{
    use PublishesInOtherLanguages;

    protected function setUp(): void
    {
        parent::setUp();

        $this->forgetLanguageCaches();
    }

    protected function tearDown(): void
    {
        $this->forgetLanguageCaches();

        parent::tearDown();
    }

    public function testAPageHasItsOwnAddressInEachLanguageItIsPublishedIn(): void
    {
        [$first, $second] = $this->twoOtherLocales();
        [$one, $two] = $this->twoPagesInThreeLanguages($first, $second);

        foreach ([$one, $two] as $page) {
            $urls = $this->inRequestOf($page, fn (AlternateUrls $alternates): array => [
                $first => $alternates->forLocale($first),
                $second => $alternates->forLocale($second),
                $this->locale() => $alternates->forLocale($this->locale()),
            ]);

            self::assertCount(3, array_unique($urls), 'A different address in each language.');

            foreach ($urls as $url) {
                self::assertStringStartsWith('http', (string) $url);
            }
        }

        self::assertNotSame(
            $this->inRequestOf($one, static fn (AlternateUrls $alternates): ?string => $alternates->forLocale($first)),
            $this->inRequestOf($two, static fn (AlternateUrls $alternates): ?string => $alternates->forLocale($first)),
            'Its own, not the one of another page.',
        );
    }

    public function testWhatIsAdvertisedLeavesOutAnoindexLanguageAndTheSwitcherKeepsIt(): void
    {
        [$first, $second] = $this->twoOtherLocales();
        [$quiet, $open] = $this->twoPagesInThreeLanguages($first, $second);
        $this->markNoindexIn($quiet, $first);

        $quietAdvertised = $this->inRequestOf($quiet, static fn (AlternateUrls $alternates): array => [$alternates->advertisedForLocale($first), $alternates->advertisedForLocale($second), $alternates->forLocale($first)]);
        $openAdvertised = $this->inRequestOf($open, static fn (AlternateUrls $alternates): ?string => $alternates->advertisedForLocale($first));
        $openSwitcher = $this->inRequestOf($open, static fn (AlternateUrls $alternates): ?string => $alternates->forLocale($first));

        self::assertNull($quietAdvertised[0], 'Noindex in that language: nothing to advertise.');
        self::assertNotNull($quietAdvertised[1]);
        self::assertNotNull($quietAdvertised[2], 'The switcher keeps it.');
        self::assertSame($openSwitcher, $openAdvertised, 'Advertised is the address of the switcher when there is nothing to leave out.');
    }

    public function testAnotherViewIsAskedForTheSameAddressInAnotherLanguageOnTheSite(): void
    {
        $stack = $this->getService(RequestStack::class);
        $pushedByTheTestCase = $stack->pop();
        $request = Request::create('http://localhost/panier?a=1');

        if ($pushedByTheTestCase?->hasSession()) {
            $request->setSession($pushedByTheTestCase->getSession());
        }

        $stack->push($request);

        try {
            $alternates = $this->getService(AlternateUrls::class);

            self::assertSame('http://localhost/panier?a=1&lang=fr_FR', $alternates->forLocale('fr_FR'));
            self::assertSame('http://localhost/une-page', $alternates->onSiteOf('/une-page', 'fr_FR'));
        } finally {
            $stack->pop();

            if (null !== $pushedByTheTestCase) {
                $stack->push($pushedByTheTestCase);
            }
        }
    }

    /**
     * @return array{0: CmsPage, 1: CmsPage}
     */
    private function twoPagesInThreeLanguages(string $first, string $second): array
    {
        $pages = [];

        foreach (['Page discrete', 'Page ouverte'] as $title) {
            $page = $this->createPage($title);
            $this->publishIn($page, $first, $title.' '.$first);
            $this->publishIn($page, $second, $title.' '.$second);
            $pages[] = $page;
        }

        return [$pages[0], $pages[1]];
    }

    /**
     * @template T
     *
     * @param callable(AlternateUrls): T $work
     *
     * @return T
     */
    private function inRequestOf(CmsPage $page, callable $work): mixed
    {
        $stack = $this->getService(RequestStack::class);
        $pushedByTheTestCase = $stack->pop();

        $request = Request::create('/'.$page->getId().'?'.TheliaCMS::PAGE_VIEW.'_id='.$page->getId());
        $request->attributes->set('_view', TheliaCMS::PAGE_VIEW);
        $request->attributes->set(TheliaCMS::PAGE_VIEW.'_id', (int) $page->getId());

        if ($pushedByTheTestCase?->hasSession()) {
            $request->setSession($pushedByTheTestCase->getSession());
        }

        $stack->push($request);

        try {
            return $work($this->getService(AlternateUrls::class));
        } finally {
            $stack->pop();

            if (null !== $pushedByTheTestCase) {
                $stack->push($pushedByTheTestCase);
            }
        }
    }
}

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

namespace TheliaCMS\Tests\Integration\Sitemap;

use OpenStudio\CmsBundle\Sitemap\SitemapCache;
use Thelia\Model\ConfigQuery;
use Thelia\Model\LangQuery;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageContentQuery;
use TheliaCMS\Sitemap\SitemapThemeHook;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Integration\PublishesInOtherLanguages;
use TheliaCMS\TheliaCMS;

/**
 * The home page in the sitemap: one entry when every language answers on the same address, one per language
 * when each has its own domain.
 */
final class SitemapHomeAddressTest extends CmsIntegrationTestCase
{
    use PublishesInOtherLanguages;

    private string $previousHome = '0';
    private ?string $previousDomains = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->previousHome = (string) TheliaCMS::getConfigValue('home_page_id', '0');
        $this->previousDomains = ConfigQuery::read('one_domain_foreach_lang');
        $this->startAfresh();
    }

    protected function tearDown(): void
    {
        // The configuration cache lives outside the transaction that takes the rows back.
        TheliaCMS::setConfigValue('home_page_id', $this->previousHome);
        ConfigQuery::write('one_domain_foreach_lang', $this->previousDomains ?? '0');
        $this->startAfresh();

        parent::tearDown();
    }

    public function testOneAddressForEveryLanguageIsListedOnceWithItsLatestDate(): void
    {
        [$first, $second] = $this->twoOtherLocales();
        $locales = [$this->locale(), $first, $second];
        $home = $this->homeIn($first, $second);

        // Each language in turn is the last published: the order they are read in decides nothing.
        foreach ($locales as $latest) {
            $this->publishedAt($home, [$latest => '2026-06-15 12:00:00'] + array_fill_keys($locales, '2026-06-01 12:00:00'));

            $entries = $this->homeEntries($this->render());

            self::assertCount(1, $entries);
            self::assertStringNotContainsString('hreflang', $entries[0], 'The same address in another language is not an alternate.');
            self::assertStringContainsString('<lastmod>'.(new \DateTimeImmutable('2026-06-15 12:00:00'))->format('c').'</lastmod>', $entries[0], $latest);
        }
    }

    public function testTheSitemapOfOneLanguageGivesTheDateOfThatLanguage(): void
    {
        [$first, $second] = $this->twoOtherLocales();
        $home = $this->homeIn($first, $second);
        $this->publishedAt($home, [$this->locale() => '2026-06-01 12:00:00', $first => '2026-06-15 12:00:00', $second => '2026-06-02 12:00:00']);

        $entries = $this->homeEntries($this->render($second));

        self::assertCount(1, $entries);
        self::assertStringNotContainsString('hreflang', $entries[0]);
        self::assertStringContainsString('<lastmod>'.(new \DateTimeImmutable('2026-06-02 12:00:00'))->format('c').'</lastmod>', $entries[0]);
    }

    public function testADomainForEachLanguageKeepsOneEntryPerLanguage(): void
    {
        [$first, $second] = $this->twoOtherLocales();
        $this->homeIn($first, $second);
        $this->domains(static fn (string $locale): string => 'https://'.strtolower(substr($locale, 0, 2)).'.shop.example');

        $entries = $this->homeEntries($this->render());

        self::assertCount(3, $entries);

        foreach ($entries as $entry) {
            self::assertSame(3, substr_count($entry, 'hreflang='));
        }
    }

    public function testTwoLanguagesOnOneDomainAreListedOnceNextToTheThird(): void
    {
        [$first, $second] = $this->twoOtherLocales();
        $this->homeIn($first, $second);
        $this->domains(static fn (string $locale): string => $second === $locale ? 'https://other.example' : 'https://shop.example');

        $entries = $this->homeEntries($this->render());

        self::assertCount(2, $entries);

        foreach ($entries as $entry) {
            self::assertSame(1, substr_count($entry, 'href="https://shop.example/"'));
            self::assertSame(1, substr_count($entry, 'href="https://other.example/"'));
        }
    }

    private function homeIn(string ...$locales): CmsPage
    {
        $home = $this->createPage('Accueil du site');

        foreach ($locales as $locale) {
            $this->publishIn($home, $locale, 'Accueil '.$locale);
        }

        TheliaCMS::setConfigValue('home_page_id', (string) $home->getId());
        $this->startAfresh();

        return $home;
    }

    /**
     * @param array<string, string> $dates by locale
     */
    private function publishedAt(CmsPage $page, array $dates): void
    {
        foreach ($dates as $locale => $date) {
            CmsPageContentQuery::create()->filterByPageId($page->getId())->filterByLocale($locale)->update(['PublishedAt' => $date]);
        }

        $this->startAfresh();
    }

    /**
     * @param callable(string): string $domainOf
     */
    private function domains(callable $domainOf): void
    {
        ConfigQuery::write('one_domain_foreach_lang', '1');

        foreach (LangQuery::create()->find() as $lang) {
            $lang->setUrl($domainOf((string) $lang->getLocale()))->save();
        }

        $this->startAfresh();
    }

    /**
     * @return list<string>
     */
    private function homeEntries(string $xml): array
    {
        preg_match_all('#<url>\s*<loc>https?://[^/<]+/</loc>.*?</url>#s', $xml, $entries);

        return $entries[0];
    }

    private function startAfresh(): void
    {
        $this->forgetLanguageCaches();
        $this->getService(SitemapCache::class)->invalidate();
    }

    private function render(string $locale = ''): string
    {
        return $this->getService(SitemapThemeHook::class)->render('sitemap.urls', ['context' => 'content', 'lang' => $locale]);
    }
}

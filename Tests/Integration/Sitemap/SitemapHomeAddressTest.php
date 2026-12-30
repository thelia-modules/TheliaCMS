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
use OpenStudio\CmsBundle\Sitemap\SitemapUrls;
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

    public function testOneAddressForEveryLanguageIsListedOnce(): void
    {
        [$first, $second] = $this->twoOtherLocales();
        $home = $this->homeIn($first, $second);
        $latest = new \DateTimeImmutable('2026-06-15 12:00:00');
        foreach ([$this->locale() => '2026-06-01 12:00:00', $first => $latest->format('Y-m-d H:i:s'), $second => '2026-06-02 12:00:00'] as $locale => $date) {
            CmsPageContentQuery::create()->filterByPageId($home->getId())->filterByLocale($locale)->update(['PublishedAt' => $date]);
        }
        $this->startAfresh();

        $entries = $this->homeEntries($this->render());

        self::assertCount(1, $entries);
        self::assertStringNotContainsString('hreflang', $entries[0], 'the same address in another language is not an alternate');
        self::assertStringContainsString('<lastmod>'.$latest->format('c').'</lastmod>', $entries[0], 'the latest publication');
    }

    public function testTheOtherPagesKeepTheirEntriesAndTheirAlternates(): void
    {
        [$first, $second] = $this->twoOtherLocales();
        $this->homeIn($first, $second);
        $page = $this->createPage('Atelier de reliure');
        $this->publishIn($page, $first, 'Bookbinding first');
        $this->publishIn($page, $second, 'Bookbinding second');
        $this->startAfresh();

        $ofTheCore = $this->entriesWithout('/</loc>', $this->getService(SitemapUrls::class)->entries('', 'cli'));

        self::assertGreaterThanOrEqual(3, \count($ofTheCore));
        self::assertSame($ofTheCore, $this->entriesWithout('/</loc>', $this->render()));
    }

    public function testADomainForEachLanguageKeepsOneEntryPerLanguage(): void
    {
        [$first, $second] = $this->twoOtherLocales();
        $this->homeIn($first, $second);

        ConfigQuery::write('one_domain_foreach_lang', '1');
        foreach (LangQuery::create()->find() as $lang) {
            $lang->setUrl('https://'.$lang->getCode().'.shop.example')->save();
        }
        $this->startAfresh();

        $xml = $this->render();

        self::assertCount(3, $this->homeEntries($xml));
        self::assertStringContainsString('hreflang="'.str_replace('_', '-', $first).'"', $this->homeEntries($xml)[0]);
        self::assertSame($this->getService(SitemapUrls::class)->entries('', 'cli'), $xml, 'nothing changes, to the byte');
    }

    public function testTwoLanguagesOnOneDomainAreListedOnceNextToTheThird(): void
    {
        [$first, $second] = $this->twoOtherLocales();
        $this->homeIn($first, $second);

        ConfigQuery::write('one_domain_foreach_lang', '1');
        foreach (LangQuery::create()->find() as $lang) {
            $lang->setUrl($second === $lang->getLocale() ? 'https://other.example' : 'https://shop.example')->save();
        }
        $this->startAfresh();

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

        return $home;
    }

    /**
     * @return list<string>
     */
    private function homeEntries(string $xml): array
    {
        preg_match_all('#<url>\s*<loc>https?://[^/<]+/</loc>.*?</url>#s', $xml, $entries);

        return $entries[0];
    }

    /**
     * @return list<string>
     */
    private function entriesWithout(string $text, string $xml): array
    {
        preg_match_all('#<url>.*?</url>#s', $xml, $entries);

        return array_values(array_filter($entries[0], static fn (string $entry): bool => !str_contains($entry, $text)));
    }

    private function startAfresh(): void
    {
        $this->forgetLanguageCaches();
        $this->getService(SitemapCache::class)->invalidate();
    }

    private function render(): string
    {
        return $this->getService(SitemapThemeHook::class)->render('sitemap.urls', ['context' => 'content', 'lang' => '']);
    }
}

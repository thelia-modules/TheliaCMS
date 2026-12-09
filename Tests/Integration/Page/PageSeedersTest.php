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

namespace TheliaCMS\Tests\Integration\Page;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Install\LegalPageTemplates;
use Thelia\Model\LangQuery;
use TheliaCMS\Address\TheliaPageAddresses;
use TheliaCMS\Install\HomePageSeeder;
use TheliaCMS\Install\LegalPagesSeeder;
use TheliaCMS\Page\PropelPageContentRows;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\TheliaCMS;

/**
 * The pages the module seeds when it is activated: the home page, online with no title band and an address in each
 * language it has a text in, set as the home page of the site; the legal pages, online, in order, with no published
 * content. Played in the transaction of the test, the home page setting put back.
 */
final class PageSeedersTest extends CmsIntegrationTestCase
{
    private mixed $formerHome = '0';

    protected function setUp(): void
    {
        parent::setUp();

        $this->formerHome = TheliaCMS::getConfigValue('home_page_id', '0');
    }

    protected function tearDown(): void
    {
        TheliaCMS::setConfigValue('home_page_id', (string) $this->formerHome);

        parent::tearDown();
    }

    public function testTheHomePageIsSeededOnlineWithoutATitleBandAndSetAsTheHome(): void
    {
        $id = (new HomePageSeeder())->seed();

        self::assertNotNull($id);
        $rows = new PropelPageRows();
        $page = $rows->find($id);
        self::assertSame([0, 1, 0, 'default', 0], [$page?->titleBand, $page?->visible, $page?->parent, $page?->pageType, $page?->model]);
        self::assertSame((string) $id, (string) TheliaCMS::getConfigValue('home_page_id', '0'));
        $addresses = new TheliaPageAddresses();
        $contents = new PropelPageContentRows();
        $seeded = 0;

        foreach ($this->seededLocales(HomePageSeeder::PAGES) as $locale) {
            self::assertNotSame('', trim((string) $rows->textsIn($id, $locale)->title), 'The title in '.$locale);
            self::assertNotNull($addresses->current($id, $locale), 'The address in '.$locale);

            $content = $contents->find($id, $locale);
            $document = HomePageSeeder::document(HomePageSeeder::PAGES[$locale])->toJson();
            self::assertSame($document, $content?->draftDocument, 'The draft in '.$locale);
            self::assertNotSame('', (string) $content->draftHtml);
            self::assertSame($document, $content->publishedDocument, 'Online in '.$locale);
            self::assertSame($content->draftHtml, $content->publishedHtml);
            self::assertNotNull($content->publishedAt);
            self::assertEquals($content->publishedAt, $content->updatedAt, 'Not changed since its publication.');
            self::assertSame(0, $content->draftVersion);
            ++$seeded;
        }

        self::assertEqualsCanonicalizing($this->seededLocales(HomePageSeeder::PAGES), $contents->locales($id), 'A content in each language seeded, and no other.');

        self::assertGreaterThan(0, $seeded);
    }

    public function testTheLegalPagesAreSeededOnlineInOrderWithTheirTitlesAndAddresses(): void
    {
        $rows = new PropelPageRows();
        $contents = new PropelPageContentRows();
        $addresses = new TheliaPageAddresses();
        $known = array_map(static fn ($page): int => $page->id, $rows->ordinaryChildrenOf(0));

        (new LegalPagesSeeder())->seed();

        $created = array_values(array_filter($rows->ordinaryChildrenOf(0), static fn ($page): bool => !\in_array($page->id, $known, true)));
        $templates = array_values(array_filter(LegalPageTemplates::PAGES, fn (array $translations): bool => [] !== $this->seededLocales($translations)));

        self::assertNotSame([], $templates);
        self::assertCount(\count($templates), $created);
        self::assertSame(range(1, \count($templates)), array_map(static fn ($page): int => $page->position, $created), 'In the order of the templates, from 1.');

        foreach ($created as $index => $page) {
            self::assertSame(1, $page->visible, 'Online, with no published content.');

            foreach ($this->seededLocales($templates[$index]) as $locale) {
                self::assertSame($templates[$index][$locale]['title'], $rows->textsIn($page->id, $locale)->title);
                self::assertNotNull($addresses->current($page->id, $locale), 'The address in '.$locale);

                $html = LegalPageTemplates::html($templates[$index][$locale]);
                $content = $contents->find($page->id, $locale);
                self::assertSame(Document::richText($html)->toJson(), $content?->draftDocument, 'The draft in '.$locale);
                self::assertSame($html, $content->draftHtml);
                self::assertNull($content->publishedHtml, 'A draft until someone writes the real text.');
                self::assertNull($content->publishedAt);
            }

            self::assertEqualsCanonicalizing($this->seededLocales($templates[$index]), $contents->locales($page->id));
        }
    }

    public function testASiteThatHoldsAPageIsNotSeededAgain(): void
    {
        $this->createPage('Page déjà là');
        $before = (new PropelPageRows())->count();
        $home = TheliaCMS::getConfigValue('home_page_id', '0');

        self::assertFalse(TheliaCMS::seedWhenNoPage());

        self::assertSame($before, (new PropelPageRows())->count(), 'No home page, no legal page.');
        self::assertSame($home, TheliaCMS::getConfigValue('home_page_id', '0'));
    }

    public function testASiteWithNoPageIsSeededWithItsHomeAndItsLegalPages(): void
    {
        $this->getPropelConnection()->exec('DELETE FROM cms_page');
        $rows = new PropelPageRows();
        self::assertSame(0, $rows->count());

        self::assertTrue(TheliaCMS::seedWhenNoPage());

        self::assertGreaterThan(1, $rows->count(), 'The home page and the legal pages.');
        self::assertSame((string) $rows->ordinaryChildrenOf(0)[0]->id, (string) TheliaCMS::getConfigValue('home_page_id', '0'), 'The first page of the tree is the home page.');
    }

    /**
     * @param array<string, mixed> $texts by locale
     *
     * @return list<string>
     */
    private function seededLocales(array $texts): array
    {
        $active = [];

        foreach (LangQuery::create()->filterByActive(true)->find() as $lang) {
            $active[] = (string) $lang->getLocale();
        }

        return array_values(array_intersect($active, array_keys($texts)));
    }
}

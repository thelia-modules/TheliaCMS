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

use OpenStudio\CmsBundle\Content\Admin\SectionUsageFinder;
use OpenStudio\CmsBundle\Content\Site\SiteComponentUsage;
use OpenStudio\CmsBundle\Content\Site\SitePropReader;
use OpenStudio\CmsBundle\Page\FoundPageNamer;
use OpenStudio\CmsBundle\Partial\Catalogue\PickablePages;
use OpenStudio\CmsBundle\Tests\Support\Component\PriceTable;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageContentQuery;
use TheliaCMS\Model\CmsPageI18nQuery;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * What the report services do with the rows of the page reports: the sentence of a breakage, the pages a component
 * counts, the names a warning gives, the pages a field offers. Each reads the storage port; the contract of the port
 * says what it returns, these say what is made of it.
 */
final class PageReportServicesTest extends CmsIntegrationTestCase
{
    private const string SECTION = '{"sections":[{"id":"plans","component":"Site:PriceTable","props":{"plans":[{"name":"Studio","price":"40 €"}]}}]}';

    public function testABreakageNamesThePageItsLanguageItsTitleAndTheSideThatBreaks(): void
    {
        $draftOnly = $this->createPage('Brouillon fautif', published: false);
        $publishedOnly = $this->createPage('En ligne fautif');
        $this->holds($draftOnly, self::SECTION, null);
        $this->holds($publishedOnly, null, self::SECTION);
        $renamed = PriceTable::renamingThePlanName();

        $breakages = $this->getService(SiteComponentUsage::class)->breakages($renamed, (new SitePropReader())->read($renamed->props));
        $mine = array_values(array_filter($breakages, static fn (string $line): bool => str_contains($line, '#'.$draftOnly->getId().',') || str_contains($line, '#'.$publishedOnly->getId().',')));

        self::assertCount(2, $mine);
        self::assertStringContainsString(\sprintf('The page "Brouillon fautif" (#%d, %s, draft)', $draftOnly->getId(), $this->locale()), $mine[0], 'The side that holds it is the draft.');
        self::assertStringContainsString(\sprintf('The page "En ligne fautif" (#%d, %s, published)', $publishedOnly->getId(), $this->locale()), $mine[1], 'And here the published one.');
        self::assertSame([['pageId' => (int) $draftOnly->getId(), 'locale' => $this->locale()]], array_values(array_filter($this->getService(SiteComponentUsage::class)->drafts('Site:PriceTable'), static fn (array $draft): bool => $draft['pageId'] === (int) $draftOnly->getId())), 'The drafts to render again are those whose draft holds it.');
        self::assertSame([], array_values(array_filter($this->getService(SiteComponentUsage::class)->drafts('Site:PriceTable'), static fn (array $draft): bool => $draft['pageId'] === (int) $publishedOnly->getId())));
    }

    public function testAComponentUsedByThePublishedDocumentAloneCountsItsPage(): void
    {
        $before = $this->getService(SectionUsageFinder::class)->pageCounts()['Site:PriceTable'] ?? 0;
        $publishedOnly = $this->createPage('Seulement en ligne');
        $draftOnly = $this->createPage('Seulement brouillon', published: false);
        $this->holds($publishedOnly, null, self::SECTION);
        $this->holds($draftOnly, self::SECTION, null);

        self::assertSame($before + 2, $this->getService(SectionUsageFinder::class)->pageCounts()['Site:PriceTable'] ?? 0, 'A page counts by either of its documents.');
        self::assertContains(['type' => 'page', 'id' => (int) $publishedOnly->getId()], $this->getService(SectionUsageFinder::class)->usersOf('Site:PriceTable'));
    }

    public function testAPageIsNamedByTheTitleOfTheLanguageItWasFoundInThenByTheOneOfTheScreen(): void
    {
        $other = 'fr_FR' === $this->locale() ? 'en_US' : 'fr_FR';
        $both = $this->createPage('Titre ecran');
        $this->setTitle($both, $other, 'Title found');
        $screenOnly = $this->createPage('Seulement ecran');
        $spaces = $this->createPage('  Avec espaces  ');
        $none = $this->createPage('Sans titre');
        $this->setTitle($none, $this->locale(), null);
        $emptyFound = $this->createPage('Ecran quand meme');
        $this->setTitle($emptyFound, $other, '   ');
        $found = [
            ['id' => (int) $both->getId(), 'locale' => $other],
            ['id' => (int) $screenOnly->getId(), 'locale' => $other],
            ['id' => (int) $spaces->getId(), 'locale' => $this->locale()],
            ['id' => (int) $none->getId(), 'locale' => $other],
            ['id' => (int) $emptyFound->getId(), 'locale' => $other],
        ];

        $named = $this->getService(FoundPageNamer::class)->named($found, $this->locale());

        self::assertSame('Title found', $named[0]['title'], 'The title of the language the page was found in.');
        self::assertSame('Seulement ecran', $named[1]['title'], 'The language of the screen when the page has none there.');
        self::assertSame('Avec espaces', $named[2]['title'], 'A title is trimmed.');
        self::assertSame('#'.$none->getId(), $named[3]['title'], 'A page with no title anywhere is named by its number.');
        self::assertSame('Ecran quand meme', $named[4]['title'], 'A blank title is no title.');
    }

    public function testTheTotalOfThePagesAFieldOffersLeavesOutThePagesItCannotTake(): void
    {
        $mark = 'Offered'.bin2hex(random_bytes(3));
        $root = $this->createPage($mark.' racine');
        $child = $this->createPage($mark.' enfant', parent: (int) $root->getId());

        self::assertSame(2, $this->getService(PickablePages::class)->total($mark, $this->locale()));
        self::assertSame(1, $this->getService(PickablePages::class)->total($mark, $this->locale(), [(int) $child->getId()]), 'The page left out is not counted.');
        self::assertSame([(int) $root->getId()], array_map(static fn ($item): int => $item->id, $this->getService(PickablePages::class)->search($mark, $this->locale(), [(int) $child->getId()])));
        self::assertSame((int) $root->getId(), $this->getService(PickablePages::class)->find((int) $root->getId(), 'zz_ZZ')?->id, 'A page is found whatever the language asked.');
    }

    private function holds(CmsPage $page, ?string $draft, ?string $published): void
    {
        foreach (CmsPageContentQuery::create()->filterByPageId($page->getId())->filterByLocale($this->locale())->find() as $content) {
            $content->setDraftDocument($draft)->setPublishedDocument($published)->save();
        }
    }

    private function setTitle(CmsPage $page, string $locale, ?string $title): void
    {
        $texts = CmsPageI18nQuery::create()->filterById($page->getId())->filterByLocale($locale)->findOneOrCreate();
        $texts->setTitle($title)->save();
    }
}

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
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Http\CachePurgerInterface;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use TheliaCMS\Catalogue\Admin\ContentTargets;
use TheliaCMS\Model\CmsPageRevisionQuery;
use TheliaCMS\Page\PropelPageContentRows;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Page\PropelPageSearchRows;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The services over the content row and the search row (lot J2b1): what the publication writes in the index, what a
 * revision keeps of the draft, what removing the mark does for a page online.
 */
final class PageContentServicesTest extends CmsIntegrationTestCase
{
    public function testTheTextOfThePageInTheIndexIsItsTitleThenItsWordsWithoutMarkup(): void
    {
        $page = $this->createPage('Titre indexé', html: '<h2>Sous-titre</h2><p>Des mots <strong>en gras</strong> ici.</p>');

        $text = (string) (new PropelPageSearchRows())->textOf((int) $page->getId(), $this->locale());

        self::assertStringStartsWith('Titre indexé ', $text);
        self::assertStringContainsString('Des mots en gras ici', $text);
        self::assertStringNotContainsString('<', $text, 'Plain text, never the markup.');
    }

    public function testAPageThatIsGoneHasNoTarget(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->getService(ContentTargets::class)->forPage(2_000_000_000, $this->locale());
    }

    public function testAPageWithNoTitleIsIndexedByItsWordsAloneWithoutALeadingBlank(): void
    {
        $page = $this->createPage('A retirer', html: '<h2>Seulement</h2><p>Des mots.</p>');
        $id = (int) $page->getId();
        (new PropelPageRows())->writeTexts($id, new StoredPageTexts($this->locale(), ''), null);
        $page = \TheliaCMS\Model\CmsPageQuery::create()->findPk($id);
        \assert(null !== $page);

        $this->writer()->publish((int) $page->getId(), $this->locale());

        $text = (string) (new PropelPageSearchRows())->textOf($id, $this->locale());
        self::assertNotSame('', $text);
        self::assertSame(trim($text), $text, 'Trimmed: no blank where the title was.');
    }

    public function testTheTitleIndexedIsTheOneOfTheLanguagePublished(): void
    {
        $first = $this->locale();
        $second = $this->otherLocale($first);
        $page = $this->createPage('Titre premier');
        SavedDraft::of($this->writer(), $page, $second, new PageDraft(title: 'Titre second'));
        $this->writer()->saveContent((int) $page->getId(), $second, Document::richText('<h2>Second</h2><p>Un texte.</p>'));
        $page->setLocale($first);

        $this->writer()->publish((int) $page->getId(), $second);

        self::assertStringStartsWith('Titre second ', (string) (new PropelPageSearchRows())->textOf((int) $page->getId(), $second));
    }

    public function testTheDraftKeptBeforeAGenerationIsTheDraftWithItsMark(): void
    {
        $page = $this->createPage('Brouillon gardé', published: false);
        $id = (int) $page->getId();
        $locale = $this->locale();
        $contents = new PropelPageContentRows();
        $draft = $contents->find($id, $locale);
        $contents->replaceDraftProvenance($id, $locale, '{"mark":1}');

        $this->writer()->keepDraft((int) $page->getId(), $locale);

        $revision = CmsPageRevisionQuery::create()->filterByPageId($id)->filterByLocale($locale)->orderById(\Propel\Runtime\ActiveQuery\Criteria::DESC)->findOne();
        self::assertNotNull($revision);
        self::assertSame($draft?->draftDocument, $revision->getDocument());
        self::assertSame($draft?->draftHtml, $revision->getHtml());
        self::assertNotSame('', (string) $revision->getHtml());
    }

    public function testRemovingTheMarkOfAPageOnlineTellsTheCacheAndOfAnotherDoesNot(): void
    {
        $locale = $this->locale();
        $contents = new PropelPageContentRows();
        $online = $this->createPage('En ligne');
        $onlineId = (int) $online->getId();
        $draft = $contents->find($onlineId, $locale);
        $contents->publish($onlineId, $locale, new ContentSnapshot((string) $draft?->draftDocument, (string) $draft?->draftHtml, '{"online":1}'));
        $contents->replaceDraftProvenance($onlineId, $locale, null);
        $spy = $this->spy();

        self::assertTrue($this->writerPurgingWith($spy)->removeProvenance((int) $online->getId(), $locale), 'A mark on what is online alone is a mark.');

        self::assertNull($contents->find($onlineId, $locale)?->publishedProvenance);
        self::assertNotSame([], $spy->purged, 'What is online changed: the cache is told.');

        $offline = $this->createPage('Hors ligne', published: false);
        $offlineId = (int) $offline->getId();
        $contents->replaceDraftProvenance($offlineId, $locale, '{"draft":1}');
        $spy = $this->spy();

        self::assertTrue($this->writerPurgingWith($spy)->removeProvenance((int) $offline->getId(), $locale));

        self::assertNull($contents->find($offlineId, $locale)?->draftProvenance);
        self::assertSame([], $spy->purged, 'Nothing online, nothing to purge.');
        self::assertFalse($this->writer()->removeProvenance((int) $offline->getId(), $locale), 'No mark left.');
    }

    private function otherLocale(string $locale): string
    {
        foreach ($this->getService(Languages::class)->active() as $language) {
            if ($language->locale !== $locale) {
                return $language->locale;
            }
        }

        self::fail('The shop of the tests has a second language.');
    }

    /**
     * @return CachePurgerInterface&object{purged: list<string>}
     */
    private function spy(): CachePurgerInterface
    {
        return new class implements CachePurgerInterface {
            /** @var list<string> */
            public array $purged = [];

            public function purge(array $tags): void
            {
                array_push($this->purged, ...$tags);
            }
        };
    }
}

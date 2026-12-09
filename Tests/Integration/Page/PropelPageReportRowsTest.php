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

use OpenStudio\CmsBundle\Page\Storage\PageReportRows;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageReportRowsContract;
use Propel\Runtime\Map\TableMap;
use Propel\Runtime\Propel;
use Thelia\Model\Lang;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageContent;
use TheliaCMS\Model\CmsPageI18n;
use TheliaCMS\Page\PropelPageReportRows;
use TheliaCMS\Tests\Integration\CountsStatements;

/**
 * The reports over the pages on Thelia: the statements of the port run on the connection of the models, the rows of
 * the cases written by the models (which spell four-byte characters out) and by SQL for the stored form.
 *
 * Without the instance pool of Propel for the contract: the reports read by SQL and never give an object back, and the
 * pool would give back the object a case wrote.
 */
final class PropelPageReportRowsTest extends IntegrationTestCase
{
    use CountsStatements;
    use PageReportRowsContract;

    protected function setUp(): void
    {
        parent::setUp();

        Propel::disableInstancePooling();
    }

    protected function tearDown(): void
    {
        Propel::enableInstancePooling();

        parent::tearDown();
    }

    /** The content of every page is read by SQL: what the models spelled out as references comes back as characters, in one statement. */
    public function testTheContentOfEveryPageIsReadAsCharactersInOneStatement(): void
    {
        $page = $this->storePage();
        $this->storeContent($page, 'fr_FR', ['draft_document' => 'x']);
        Propel::getConnection('TheliaMain')->prepare('UPDATE cms_page_content SET draft_document = ?, draft_html = ?, published_document = ?, published_html = ?, draft_provenance = ?, published_provenance = ?, source_fingerprint = ? WHERE page_id = ? AND locale = ?')
            ->execute(['D&#128512;', 'H&#128512;', 'PD&#128512;', 'PH&#128512;', 'DP&#128512;', 'PP&#128512;', 'F&#128512;', $page, 'fr_FR']);

        $rows = array_values(array_filter($this->pageReportRows()->contentsOutOfTheBin(), static fn ($row): bool => $row->pageId === $page));

        self::assertCount(1, $rows);
        self::assertSame("D\u{1F600}", $rows[0]->draftDocument);
        self::assertSame("H\u{1F600}", $rows[0]->draftHtml);
        self::assertSame("PD\u{1F600}", $rows[0]->publishedDocument);
        self::assertSame("PH\u{1F600}", $rows[0]->publishedHtml);
        self::assertSame("DP\u{1F600}", $rows[0]->draftProvenance);
        self::assertSame("PP\u{1F600}", $rows[0]->publishedProvenance);
        self::assertSame("F\u{1F600}", $rows[0]->sourceFingerprint);
        self::assertSame(1, $this->statementsFor(fn () => $this->pageReportRows()->contentsOutOfTheBin()));
    }

    /** The models spell four-byte characters out: the reports decode what they read, and spell the search out to find it. */
    public function testFourByteCharactersAreStoredAsReferencesAndReadAsCharacters(): void
    {
        $parent = $this->storePage();
        $this->storeTexts($parent, 'zz_ZZ', ['title' => "Parent\u{1F600}"]);
        $page = $this->storePage(['parent' => $parent, 'updated_at' => '2037-12-31 23:00:00']);
        $this->storeTexts($page, 'zz_ZZ', ['title' => "Emoji\u{1F600}title", 'og_title' => "Source\u{1F600}"]);
        $this->storeContent($page, 'fr_FR', ['published_document' => "{\"y\":\"\u{1F600}\"}", 'draft_document' => "{\"x\":\"\u{1F600}\"}", 'published_html' => "<img src=\"/a.jpg\" alt=\"\u{1F600}\">", 'published_at' => '2026-03-04 10:20:30', 'translated_from' => 'zz_ZZ', 'source_fingerprint' => 'fp']);
        $this->storeContent($page, 'zz_ZZ', ['draft_document' => "{\"x\":\"\u{1F600}\"}"]);
        $stored = Propel::getConnection('TheliaMain')->prepare('SELECT draft_document, published_html FROM cms_page_content WHERE page_id = ? AND locale = ?');
        $stored->execute([$page, 'fr_FR']);

        self::assertSame(['draft_document' => '{"x":"&#128512;"}', 'published_html' => '<img src="/a.jpg" alt="&#128512;">'], $stored->fetch(\PDO::FETCH_ASSOC), 'The raw table holds the references.');
        self::assertSame([[$page, 'fr_FR'], [$page, 'zz_ZZ']], array_map(static fn ($row): array => [$row->pageId, $row->locale], $this->pageReportRows()->documentsHolding("\u{1F600}")), 'The search is spelled out to find them.');
        self::assertSame("{\"x\":\"\u{1F600}\"}", $this->pageReportRows()->documentsHolding("\u{1F600}")[0]->draftDocument, 'What is read is decoded.');
        self::assertSame("<img src=\"/a.jpg\" alt=\"\u{1F600}\">", $this->of($page, $this->pageReportRows()->publishedHtmlWithImagesOrLinks(new \DateTimeImmutable(), 0, 100000))->html);
        self::assertSame("<img src=\"/a.jpg\" alt=\"\u{1F600}\">", $this->of($page, $this->pageReportRows()->publishedHtmlHolding(['alt']))->html);

        $translated = $this->pageReportRows()->translatedWithSource('fr_FR', [$page]);

        self::assertSame("{\"x\":\"\u{1F600}\"}", $translated[0]->sourceDraft, 'The draft of the source is decoded.');
        self::assertSame("Source\u{1F600}", $translated[0]->sourceHeader['og_title'], 'So is its header.');
        self::assertSame(["Parent\u{1F600}", "Emoji\u{1F600}title (Parent\u{1F600})"], array_map(static fn ($item): string => $item->name, $this->pageReportRows()->pickable("\u{1F600}", 'zz_ZZ', [], 20)), 'The title and the path are decoded.');
        self::assertSame("Emoji\u{1F600}title (Parent\u{1F600})", $this->pageReportRows()->pickablePage($page, 'zz_ZZ')?->name);
        self::assertSame(2, $this->pageReportRows()->countPickable("\u{1F600}", 'zz_ZZ', []));
        self::assertSame("Emoji\u{1F600}title", $this->pageReportRows()->lastChanged('zz_ZZ', 1)[0]->title, 'The title of the page written last is decoded.');
        self::assertSame("{\"y\":\"\u{1F600}\"}", $this->pageReportRows()->documentsHolding("\u{1F600}")[0]->publishedDocument, 'So is the published document.');
        self::assertSame([$page], array_map(static fn ($row): int => $row->pageId, $this->pageReportRows()->publishedHtmlHolding(["\u{1F600}"])), 'A word with a four-byte character is spelled out to be found.');
    }

    /**
     * @param list<\OpenStudio\CmsBundle\Page\Storage\PublishedPageHtml> $rows
     */
    private function of(int $page, array $rows): \OpenStudio\CmsBundle\Page\Storage\PublishedPageHtml
    {
        foreach ($rows as $row) {
            if ($row->pageId === $page) {
                return $row;
            }
        }

        self::fail('The page is not among the rows.');
    }

    protected function pageReportRows(): PageReportRows
    {
        return new PropelPageReportRows();
    }

    protected function storePage(array $columns = []): int
    {
        $page = new CmsPage();
        $page->fromArray($columns, TableMap::TYPE_FIELDNAME);
        $page->save();

        return (int) $page->getId();
    }

    protected function storeTexts(int $pageId, string $locale, array $columns): void
    {
        $texts = new CmsPageI18n();
        $texts->fromArray(['id' => $pageId, 'locale' => $locale] + $columns, TableMap::TYPE_FIELDNAME);
        $texts->save();
    }

    protected function storeContent(int $pageId, string $locale, array $columns): void
    {
        $content = new CmsPageContent();
        $content->fromArray(['page_id' => $pageId, 'locale' => $locale] + $columns, TableMap::TYPE_FIELDNAME);
        $content->save();
    }

    protected function defaultLocale(): string
    {
        return (string) Lang::getDefaultLanguage()->getLocale();
    }
}

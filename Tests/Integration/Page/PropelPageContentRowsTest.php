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

use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Page\Storage\ImportedPageContent;
use OpenStudio\CmsBundle\Page\Storage\NewPageContent;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageContentRowsContract;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageContentWritesContract;
use Propel\Runtime\Map\TableMap;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageContent;
use TheliaCMS\Model\CmsPageContentQuery;
use TheliaCMS\Page\PropelPageContentRows;
use TheliaCMS\Tests\Integration\CountsStatements;

/**
 * The content of the pages on Thelia, through the Propel model of `cms_page_content`. The rows of the cases are
 * written by the models, and by SQL for the stored form of four-byte characters.
 *
 * Without the instance pool of Propel for the contract: a read would otherwise give back the object written.
 */
final class PropelPageContentRowsTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use CountsStatements;
    use PageContentRowsContract;
    use PageContentWritesContract;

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

    /** The model spells four-byte characters out; a read that passes it by decodes the column itself. */
    public function testFourByteCharactersStoredAsReferencesAreReadAsCharacters(): void
    {
        $page = $this->storePage(['model' => 2, 'content_kind' => 'contract-bytes']);
        $this->storeContent($page, 'fr_FR', ['published_at' => '2026-03-04 10:20:30']);
        Propel::getConnection('TheliaMain')
            ->prepare('UPDATE cms_page_content SET draft_document = ?, draft_html = ?, published_document = ?, published_html = ?, draft_provenance = ?, published_provenance = ?, source_fingerprint = ? WHERE page_id = ? AND locale = ?')
            ->execute(['{"d":"&#128512;"}', '<p>D&#128512;</p>', '{"p":"&#128512;"}', '<p>P&#128512;</p>', '{"x":"&#128512;"}', '{"y":"&#128512;"}', 'f&#128512;', $page, 'fr_FR']);

        $content = $this->contentRows()->find($page, 'fr_FR');

        self::assertSame("{\"d\":\"\u{1F600}\"}", $content?->draftDocument);
        self::assertSame("<p>D\u{1F600}</p>", $content->draftHtml);
        self::assertSame("{\"p\":\"\u{1F600}\"}", $content->publishedDocument);
        self::assertSame("<p>P\u{1F600}</p>", $content->publishedHtml);
        self::assertSame("{\"x\":\"\u{1F600}\"}", $content->draftProvenance);
        self::assertSame("{\"y\":\"\u{1F600}\"}", $content->publishedProvenance);
        self::assertSame("f\u{1F600}", $content->sourceFingerprint);
        self::assertSame("<p>P\u{1F600}</p>", $this->contentRows()->publishedHtmlOfKind('fr_FR', 2, 'contract-bytes'));
    }

    /** The pool of a site is on: an object modified and never saved stays in it, and the read gives the table. */
    public function testAContentModifiedInMemoryAndNeverSavedIsReadAsTheTableHoldsIt(): void
    {
        $page = $this->storePage();
        $this->storeContent($page, 'fr_FR', ['draft_html' => '<p>saved</p>', 'draft_version' => 2]);
        Propel::enableInstancePooling();

        $content = CmsPageContentQuery::create()->filterByPageId($page)->filterByLocale('fr_FR')->findOne();
        self::assertNotNull($content);
        $content->setDraftHtml('<p>unsaved</p>')->setDraftVersion(9);

        self::assertSame('<p>saved</p>', $this->contentRows()->find($page, 'fr_FR')?->draftHtml);
        self::assertSame(2, $this->contentRows()->find($page, 'fr_FR')->draftVersion);
    }

    /** The model spells four-byte characters out: the adapter writes through it, and the raw table holds the references. */
    public function testFourByteCharactersAreWrittenAsReferences(): void
    {
        $page = $this->storePage();
        $this->contentRows()->saveDraft($page, 'fr_FR', "{\"d\":\"\u{1F600}\"}", "<p>D\u{1F600}</p>", null, "{\"x\":\"\u{1F600}\"}", 1);
        $this->contentRows()->publish($page, 'fr_FR', new ContentSnapshot("{\"p\":\"\u{1F600}\"}", "<p>P\u{1F600}</p>", "{\"y\":\"\u{1F600}\"}"));
        $this->contentRows()->followSource($page, 'fr_FR', 'en_US', "f\u{1F600}");

        self::assertSame('{"d":"&#128512;"}', $this->storedColumn($page, 'fr_FR', 'draft_document'));
        self::assertSame('<p>D&#128512;</p>', $this->storedColumn($page, 'fr_FR', 'draft_html'));
        self::assertSame('{"x":"&#128512;"}', $this->storedColumn($page, 'fr_FR', 'draft_provenance'));
        self::assertSame('{"p":"&#128512;"}', $this->storedColumn($page, 'fr_FR', 'published_document'));
        self::assertSame('<p>P&#128512;</p>', $this->storedColumn($page, 'fr_FR', 'published_html'));
        self::assertSame('{"y":"&#128512;"}', $this->storedColumn($page, 'fr_FR', 'published_provenance'));
        self::assertSame('f&#128512;', $this->storedColumn($page, 'fr_FR', 'source_fingerprint'));

        $this->contentRows()->create(new NewPageContent($page, 'en_US', "\u{1F600}", "<p>\u{1F600}</p>", "\u{1F600}", null, 'fr_FR', "\u{1F600}"));
        $this->contentRows()->rewriteDraftHtml($page, 'en_US', "<i>\u{1F600}</i>");
        $this->contentRows()->rewritePublishedHtml($page, 'fr_FR', "<i>\u{1F600}</i>");

        self::assertSame('&#128512;', $this->storedColumn($page, 'en_US', 'draft_document'));
        self::assertSame('&#128512;', $this->storedColumn($page, 'en_US', 'draft_provenance'));
        self::assertSame('&#128512;', $this->storedColumn($page, 'en_US', 'source_fingerprint'));
        self::assertSame('<i>&#128512;</i>', $this->storedColumn($page, 'en_US', 'draft_html'));
        self::assertSame('<i>&#128512;</i>', $this->storedColumn($page, 'fr_FR', 'published_html'));
    }

    /** The pool of a site is on: a model read before a write of the port holds the values the table holds after it. */
    public function testAModelReadBeforeAWriteOfThePortIsReadAsTheTableHoldsItAfter(): void
    {
        $page = $this->storePage();
        $this->storeContent($page, 'fr_FR', ['draft_html' => '<p>one</p>', 'draft_version' => 1]);
        Propel::enableInstancePooling();

        $model = static fn (): CmsPageContent => CmsPageContentQuery::create()->filterByPageId($page)->filterByLocale('fr_FR')->findOne();
        self::assertSame('<p>one</p>', $model()->getDraftHtml());

        $this->contentRows()->saveDraft($page, 'fr_FR', 'doc', '<p>two</p>', 4, null, 2);

        self::assertSame('<p>two</p>', $model()->getDraftHtml());
        self::assertSame(2, $model()->getDraftVersion());

        $this->contentRows()->publish($page, 'fr_FR', new ContentSnapshot('doc', '<p>online</p>', null));

        self::assertSame('<p>online</p>', $model()->getPublishedHtml());
        self::assertNotNull($model()->getPublishedAt());

        $this->contentRows()->takeOffline($page, 'fr_FR');

        self::assertNull($model()->getPublishedHtml());
        self::assertNull($model()->getPublishedAt());

        $this->contentRows()->removeProvenance($page, 'fr_FR');
        $this->contentRows()->rewriteDraftHtml($page, 'fr_FR', '<p>three</p>');

        self::assertSame('<p>three</p>', $model()->getDraftHtml());
    }

    public function testAnImportWritesFourByteCharactersAsReferencesAndEmptiesThePool(): void
    {
        $page = $this->storePage();
        $this->storeContent($page, 'fr_FR', ['draft_html' => '<p>one</p>', 'draft_version' => 1]);
        Propel::enableInstancePooling();
        $model = static fn (): CmsPageContent => CmsPageContentQuery::create()->filterByPageId($page)->filterByLocale('fr_FR')->findOne();
        self::assertSame('<p>one</p>', $model()->getDraftHtml());

        $this->contentRows()->overwrite($page, 'fr_FR', new ImportedPageContent("{\"d\":\"\u{1F600}\"}", "<p>D\u{1F600}</p>", "\u{1F600}", "{\"p\":\"\u{1F600}\"}", "<p>P\u{1F600}</p>", "\u{1F600}", new \DateTimeImmutable('2026-03-04 10:20:30'), new \DateTimeImmutable('2026-03-05 10:20:30')));

        self::assertSame('{"d":"&#128512;"}', $this->storedColumn($page, 'fr_FR', 'draft_document'));
        self::assertSame('<p>D&#128512;</p>', $this->storedColumn($page, 'fr_FR', 'draft_html'));
        self::assertSame('&#128512;', $this->storedColumn($page, 'fr_FR', 'draft_provenance'));
        self::assertSame('{"p":"&#128512;"}', $this->storedColumn($page, 'fr_FR', 'published_document'));
        self::assertSame('<p>P&#128512;</p>', $this->storedColumn($page, 'fr_FR', 'published_html'));
        self::assertSame('&#128512;', $this->storedColumn($page, 'fr_FR', 'published_provenance'));
        self::assertSame("<p>D\u{1F600}</p>", $this->contentRows()->find($page, 'fr_FR')?->draftHtml, 'Read back as characters.');
        self::assertSame(2, $model()->getDraftVersion(), 'A model read before holds the values of after.');
    }

    /** A write refused by the unique index or the key, with the pool on, leaves the table and the models as they were. */
    public function testRefusedWritesLeaveNothingInThePool(): void
    {
        $page = $this->storePage();
        $this->storeContent($page, 'fr_FR', ['draft_document' => 'kept', 'draft_version' => 1]);
        Propel::enableInstancePooling();
        $held = CmsPageContentQuery::create()->filterByPageId($page)->filterByLocale('fr_FR')->findOne();
        self::assertSame('kept', $held?->getDraftDocument());
        $missing = $page + 1000;

        foreach ([
            fn () => $this->contentRows()->create(new NewPageContent($page, 'fr_FR', 'refused')),
            fn () => $this->contentRows()->create(new NewPageContent($missing, 'fr_FR', 'refused')),
            fn () => $this->contentRows()->saveDraft($missing, 'fr_FR', 'refused', 'refused', null, null, 1),
            fn () => $this->contentRows()->publish($missing, 'fr_FR', new ContentSnapshot('refused', 'refused', null)),
            fn () => $this->contentRows()->overwrite($missing, 'fr_FR', new ImportedPageContent('refused', 'refused', null, null, null, null, null, new \DateTimeImmutable('2026-03-05 10:20:30'))),
        ] as $write) {
            try {
                $write();
                self::fail('Refused.');
            } catch (\Throwable) {
                // Refused by the unique index or the key.
            }
        }

        self::assertSame('kept', CmsPageContentQuery::create()->filterByPageId($page)->filterByLocale('fr_FR')->findOne()?->getDraftDocument());
        self::assertSame('kept', $this->contentRows()->find($page, 'fr_FR')?->draftDocument);
        self::assertSame(0, CmsPageContentQuery::create()->filterByPageId($missing)->count());
        self::assertNull($this->contentRows()->find($missing, 'fr_FR'));
    }

    protected function storedColumn(int $pageId, string $locale, string $column): ?string
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT `'.$column.'` FROM cms_page_content WHERE page_id = ? AND locale = ?');
        $statement->execute([$pageId, $locale]);
        $value = $statement->fetchColumn();

        return \is_string($value) ? $value : null;
    }

    protected function storedRowCount(int $pageId): int
    {
        return CmsPageContentQuery::create()->filterByPageId($pageId)->count();
    }

    /** One statement for the whole selection, never one per page. */
    public function testThePagesPublishedAmongSeveralCostOneStatement(): void
    {
        $ids = [];

        foreach (range(1, 5) as $unused) {
            $ids[] = $id = $this->storePage();
            $this->storeContent($id, 'fr_FR', ['published_at' => '2026-03-04 10:20:30']);
        }

        self::assertSame(1, $this->statementsFor(fn () => $this->contentRows()->publishedAmong($ids, 'fr_FR')));
        self::assertSame(0, $this->statementsFor(fn () => $this->contentRows()->publishedAmong([], 'fr_FR')));
    }

    protected function contentRows(): PageContentRows
    {
        return new PropelPageContentRows();
    }

    protected function storePage(array $columns = []): int
    {
        $page = new CmsPage();
        $page->fromArray($columns, TableMap::TYPE_FIELDNAME);
        $page->save();

        return (int) $page->getId();
    }

    protected function storeContent(int $pageId, string $locale, array $columns): void
    {
        $content = new CmsPageContent();
        $content->fromArray(['page_id' => $pageId, 'locale' => $locale] + $columns, TableMap::TYPE_FIELDNAME);
        $content->save();
    }
}

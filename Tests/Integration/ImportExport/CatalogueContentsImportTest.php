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

namespace TheliaCMS\Tests\Integration\ImportExport;

use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\DocumentValidator;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\ImportExport\ExportFormat;
use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\ImportExport\ImportReport;
use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use OpenStudio\CmsBundle\ImportExport\SiteImporter;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Catalogue\PropelItemContentRows;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * What the import writes of the documents of the catalogue items: the draft and what is online as the file says,
 * the dates of the file, the item it is put on, and what it does to a row already there.
 */
final class CatalogueContentsImportTest extends CmsIntegrationTestCase
{
    use ClockSensitiveTrait;

    public function testTheDraftAndWhatIsOnlineComeAsTheFileSaysThemWithItsDates(): void
    {
        $id = $this->product('CONTENTS-IMPORT-A');

        $this->import('product', 'CONTENTS-IMPORT-A', [
            'draft_document' => Document::richText('<p>Brouillon</p>')->toJson(),
            'draft_html' => '<p>Brouillon</p>',
            'published_document' => Document::richText('<p>En ligne</p>')->toJson(),
            'published_html' => '<p>En ligne</p>',
            'published_at' => '2026-10-01T08:00:00+00:00',
            'updated_at' => '2026-10-02T09:00:00+00:00',
        ]);

        $row = $this->rows()->find(new ContentKey('product', $id, $this->locale()));

        self::assertNotNull($row);
        self::assertSame($this->validated('<p>Brouillon</p>'), $row->draftDocument);
        self::assertSame('<p>Brouillon</p>', $row->draftHtml);
        self::assertSame($this->validated('<p>En ligne</p>'), $row->publishedDocument);
        self::assertSame('<p>En ligne</p>', $row->publishedHtml);
        self::assertSame((new \DateTimeImmutable('2026-10-01T08:00:00+00:00'))->getTimestamp(), $row->publishedAt?->getTimestamp());
        self::assertSame((new \DateTimeImmutable('2026-10-02T09:00:00+00:00'))->getTimestamp(), $row->updatedAt?->getTimestamp());
        self::assertSame(0, $row->draftVersion);
    }

    public function testARowWithNoUpdateDateIsDatedByItsPublicationAndThenByNow(): void
    {
        self::mockTime('2026-07-01 10:00:00');
        $dated = $this->product('CONTENTS-IMPORT-B');
        $undated = $this->product('CONTENTS-IMPORT-C');

        $this->import('product', 'CONTENTS-IMPORT-B', ['draft_document' => Document::richText('<p>Un</p>')->toJson(), 'draft_html' => '<p>Un</p>', 'published_at' => '2026-06-15T08:00:00+00:00']);
        $this->import('product', 'CONTENTS-IMPORT-C', ['draft_document' => Document::richText('<p>Deux</p>')->toJson(), 'draft_html' => '<p>Deux</p>']);

        $published = $this->rows()->find(new ContentKey('product', $dated, $this->locale()));
        $draft = $this->rows()->find(new ContentKey('product', $undated, $this->locale()));

        self::assertEquals($published?->publishedAt, $published?->updatedAt, 'Or every imported document would read "modified since publication".');
        self::assertEquals(new \DateTimeImmutable('2026-07-01 10:00:00'), $draft?->updatedAt);
        self::assertNull($draft?->publishedAt);
        self::assertNull($draft->publishedDocument);
    }

    public function testAnItemHeldUnderAnotherFamilyIsNotAnItemAlreadyHere(): void
    {
        $id = $this->product('CONTENTS-IMPORT-D');
        $this->rows()->saveDraft(new ContentKey('category', $id, $this->locale()), 'a category with the same id', '<p>x</p>', null, null, 1);

        $report = $this->import('product', 'CONTENTS-IMPORT-D', ['draft_document' => Document::richText('<p>Cat</p>')->toJson(), 'draft_html' => '<p>Cat</p>']);

        self::assertSame(['catalogue contents' => 1], $report->createdCounts());
        self::assertSame([], $report->skippedCounts());
        self::assertNotNull($this->rows()->find(new ContentKey('product', $id, $this->locale())));
    }

    public function testAnItemAlreadyHereIsKeptUnlessTheImportReplaces(): void
    {
        $id = $this->product('CONTENTS-IMPORT-E');
        $key = new ContentKey('product', $id, $this->locale());
        $this->import('product', 'CONTENTS-IMPORT-E', ['draft_document' => Document::richText('<p>Premier</p>')->toJson(), 'draft_html' => '<p>Premier</p>']);

        $kept = $this->import('product', 'CONTENTS-IMPORT-E', ['draft_document' => Document::richText('<p>Second</p>')->toJson(), 'draft_html' => '<p>Second</p>']);

        self::assertSame(['catalogue contents' => 1], $kept->skippedCounts());
        self::assertSame($this->validated('<p>Premier</p>'), $this->rows()->find($key)?->draftDocument);
        self::assertSame(0, $this->rows()->find($key)->draftVersion);

        $replaced = $this->import('product', 'CONTENTS-IMPORT-E', ['draft_document' => Document::richText('<p>Second</p>')->toJson(), 'draft_html' => '<p>Second</p>'], new ImportOptions(replace: true));

        self::assertSame(['catalogue contents' => 1], $replaced->replacedCounts());
        self::assertSame([], $replaced->createdCounts());
        self::assertSame($this->validated('<p>Second</p>'), $this->rows()->find($key)?->draftDocument);
        self::assertSame(1, $this->rows()->find($key)->draftVersion, 'A draft replaced moves its version.');
    }

    public function testWhatTheImportDoesNotCarryIsKeptOnARowItReplaces(): void
    {
        $id = $this->product('CONTENTS-IMPORT-F');
        $key = new ContentKey('product', $id, $this->locale());
        $this->rows()->saveDraft($key, 'old', '<p>old</p>', 9, null, 4);
        $this->rows()->followSource($key, 'en_US', 'abc');
        $this->rows()->publish($key, new ContentSnapshot('old', '<p>old</p>', null));

        $this->import('product', 'CONTENTS-IMPORT-F', ['draft_document' => Document::richText('<p>Neuf</p>')->toJson(), 'draft_html' => '<p>Neuf</p>'], new ImportOptions(replace: true));

        $row = $this->rows()->find($key);

        self::assertSame(5, $row?->draftVersion);
        self::assertSame(9, $row->draftUpdatedBy);
        self::assertSame('en_US', $row->translatedFrom);
        self::assertNull($row->publishedDocument, 'What is online comes from the file: nothing there, nothing online.');
        self::assertNull($row->publishedAt);
    }

    /**
     * @param array<string, mixed> $contents
     */
    private function import(string $type, string $reference, array $contents, ImportOptions $options = new ImportOptions()): ImportReport
    {
        return $this->getService(SiteImporter::class)->import(SiteDocument::fromArray([
            'format' => ExportFormat::NAME,
            'version' => ExportFormat::VERSION,
            'module_version' => '2.3.1',
            'locales' => [$this->locale()],
            'catalogue_contents' => [[
                'type' => $type,
                'key' => ['reference' => $reference, 'urls' => []],
                'contents' => [$this->locale() => $contents],
            ]],
        ]), $options);
    }

    private function product(string $reference): int
    {
        $factory = new FixtureFactory($this->getPropelConnection());

        return (int) $factory->product($factory->category(), $factory->taxRule(), $factory->currency(), ['ref' => $reference])->getId();
    }

    private function validated(string $html): string
    {
        return $this->getService(DocumentValidator::class)->validate(Document::richText($html))->toJson();
    }

    private function rows(): ItemContentRows
    {
        return new PropelItemContentRows();
    }
}

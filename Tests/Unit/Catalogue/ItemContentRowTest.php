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

namespace TheliaCMS\Tests\Unit\Catalogue;

use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemContent;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Tests\Support\InMemoryItemContentRows;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use TheliaCMS\Catalogue\Admin\ItemContentRow;

/**
 * What the shared writer sees of the row of a catalogue item, over the double of the port: what it reads of the
 * storage, and the gesture each of its writes asks of it.
 */
final class ItemContentRowTest extends TestCase
{
    use ClockSensitiveTrait;

    private InMemoryItemContentRows $rows;

    private ContentKey $key;

    protected function setUp(): void
    {
        $this->rows = new InMemoryItemContentRows();
        $this->key = new ContentKey('product', 42, 'fr_FR');
    }

    public function testARowNeverSavedReadsEmpty(): void
    {
        $row = $this->row();

        self::assertTrue($row->isNew());
        self::assertNull($row->draftDocument());
        self::assertNull($row->draftProvenance());
        self::assertNull($row->publishedDocument());
        self::assertNull($row->publishedHtml());
        self::assertFalse($row->isOnline());
        self::assertNull($row->updatedAt());
        self::assertSame(0, $row->draftVersion());
        self::assertNull($row->draftAuthor());
        self::assertNull($row->followedSource());
        self::assertNull($row->headerWords());
    }

    public function testAHeldRowReadsWhatTheStorageHolds(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $this->rows->saveDraft($this->key, 'draft', '<p>draft</p>', 7, '{"d":1}', 3);
        $this->rows->publish($this->key, new \OpenStudio\CmsBundle\Content\Editing\ContentSnapshot('online', '<p>online</p>', '{"p":1}'));
        self::mockTime('2026-06-01 10:05:00');
        $this->rows->saveDraft($this->key, 'draft 2', '<p>draft 2</p>', 8, null, 4);
        $this->rows->followSource($this->key, 'en_US', 'abc');

        $row = $this->row();

        self::assertFalse($row->isNew());
        self::assertSame('draft 2', $row->draftDocument());
        self::assertSame('{"d":1}', $row->draftProvenance());
        self::assertSame('online', $row->publishedDocument());
        self::assertSame('<p>online</p>', $row->publishedHtml());
        self::assertTrue($row->isOnline());
        self::assertEquals(new \DateTimeImmutable('2026-06-01 10:05:00'), $row->updatedAt());
        self::assertSame(4, $row->draftVersion());
        self::assertSame(8, $row->draftAuthor());
        self::assertSame(['locale' => 'en_US', 'fingerprint' => 'abc'], $row->followedSource());
        self::assertNull($row->headerWords());
    }

    public function testAnItemIsOnlineByItsPublicationDateAlone(): void
    {
        $row = new ItemContentRow($this->key, $this->stored(publishedDocument: 'online', publishedAt: null), $this->rows);

        self::assertFalse($row->isOnline());
        self::assertTrue((new ItemContentRow($this->key, $this->stored(publishedAt: new \DateTimeImmutable('2026-06-01')), $this->rows))->isOnline());
        self::assertFalse((new ItemContentRow($this->key, $this->stored(), $this->rows))->isOnline());
    }

    public function testTheUpdateDateIsNotTheCreationDate(): void
    {
        $row = new ItemContentRow($this->key, $this->stored(createdAt: new \DateTimeImmutable('2026-01-01'), updatedAt: new \DateTimeImmutable('2026-02-02')), $this->rows);

        self::assertEquals(new \DateTimeImmutable('2026-02-02'), $row->updatedAt());
    }

    public function testASourceIsFollowedOnlyWithItsLanguageAndItsFingerprint(): void
    {
        self::assertNull((new ItemContentRow($this->key, $this->stored(translatedFrom: 'en_US'), $this->rows))->followedSource());
        self::assertNull((new ItemContentRow($this->key, $this->stored(sourceFingerprint: 'abc'), $this->rows))->followedSource());
        self::assertNull((new ItemContentRow($this->key, $this->stored(translatedFrom: '', sourceFingerprint: 'abc'), $this->rows))->followedSource());
        self::assertNull((new ItemContentRow($this->key, $this->stored(translatedFrom: 'en_US', sourceFingerprint: ''), $this->rows))->followedSource());
        self::assertSame(['locale' => 'en_US', 'fingerprint' => 'abc'], (new ItemContentRow($this->key, $this->stored(translatedFrom: 'en_US', sourceFingerprint: 'abc'), $this->rows))->followedSource());
    }

    public function testSavingTheDraftAsksTheStorageForTheDraftWithItsAuthorMarkAndVersion(): void
    {
        $this->row()->saveDraft('doc', '<p>doc</p>', 7, '{"m":1}', 5);

        $stored = $this->rows->find($this->key);

        self::assertSame('doc', $stored?->draftDocument);
        self::assertSame('<p>doc</p>', $stored->draftHtml);
        self::assertSame(7, $stored->draftUpdatedBy);
        self::assertSame('{"m":1}', $stored->draftProvenance);
        self::assertSame(5, $stored->draftVersion);

        $this->row()->saveDraft('doc 2', '<p>doc 2</p>', 7, null, 6);

        self::assertSame('{"m":1}', $this->rows->find($this->key)?->draftProvenance, 'No mark given leaves the mark of the draft.');
    }

    public function testReplacingTheMarkOfTheDraft(): void
    {
        $this->rows->saveDraft($this->key, 'doc', '<p>doc</p>', null, '{"m":1}', 1);

        $this->row()->replaceDraftProvenance('{"m":2}');

        self::assertSame('{"m":2}', $this->rows->find($this->key)?->draftProvenance);

        $this->row()->replaceDraftProvenance(null);

        self::assertNull($this->rows->find($this->key)->draftProvenance);
    }

    public function testPublishingPutsTheDraftOnlineWithTheHtmlGiven(): void
    {
        $this->rows->saveDraft($this->key, 'draft', '<p>draft html</p>', null, '{"d":1}', 1);

        $snapshot = $this->row()->publish('<p>published html</p>');

        self::assertSame('draft', $snapshot->document);
        self::assertSame('<p>published html</p>', $snapshot->html);
        self::assertSame('{"d":1}', $snapshot->provenance);

        $stored = $this->rows->find($this->key);

        self::assertSame('draft', $stored?->publishedDocument);
        self::assertSame('<p>published html</p>', $stored->publishedHtml);
        self::assertSame('{"d":1}', $stored->publishedProvenance);
        self::assertNotNull($stored->publishedAt);
        self::assertSame('<p>draft html</p>', $stored->draftHtml);
    }

    public function testRewritingTheHtmlFollowingASourceAndTakingOffline(): void
    {
        $this->rows->saveDraft($this->key, 'draft', '<p>draft</p>', null, null, 1);
        $this->rows->publish($this->key, new \OpenStudio\CmsBundle\Content\Editing\ContentSnapshot('online', '<p>online</p>', null));

        $this->row()->rewritePublishedHtml('<p>again</p>');
        $this->row()->followSource('en_US', 'abc');

        $stored = $this->rows->find($this->key);

        self::assertSame('<p>again</p>', $stored?->publishedHtml);
        self::assertSame('en_US', $stored->translatedFrom);
        self::assertSame('abc', $stored->sourceFingerprint);

        $this->row()->takeOffline();

        self::assertNull($this->rows->find($this->key)?->publishedDocument);
        self::assertNull($this->rows->find($this->key)?->publishedAt);
        self::assertSame('draft', $this->rows->find($this->key)?->draftDocument);
    }

    private function row(): ItemContentRow
    {
        return new ItemContentRow($this->key, $this->rows->find($this->key), $this->rows);
    }

    private function stored(
        ?string $publishedDocument = null,
        ?\DateTimeImmutable $publishedAt = null,
        ?\DateTimeImmutable $createdAt = null,
        ?\DateTimeImmutable $updatedAt = null,
        ?string $translatedFrom = null,
        ?string $sourceFingerprint = null,
    ): StoredItemContent {
        return new StoredItemContent(1, 'product', 42, 'fr_FR', null, null, null, null, 0, $publishedDocument, null, null, $publishedAt, $translatedFrom, $sourceFingerprint, $createdAt, $updatedAt);
    }
}

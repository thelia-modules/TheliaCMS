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

use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Tests\Support\InMemoryItemContentRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryItemRevisionRows;
use PHPUnit\Framework\TestCase;
use TheliaCMS\Catalogue\Admin\ItemRevisionStore;

/**
 * The versions of the catalogue items as the shared editing code reads them: the draft the item holds now, and the
 * revisions through the port, over the doubles.
 */
final class ItemRevisionStoreTest extends TestCase
{
    private InMemoryItemRevisionRows $revisions;

    private InMemoryItemContentRows $contents;

    private ItemRevisionStore $store;

    private ContentKey $key;

    protected function setUp(): void
    {
        $this->revisions = new InMemoryItemRevisionRows();
        $this->contents = new InMemoryItemContentRows();
        $this->store = new ItemRevisionStore($this->revisions, $this->contents);
        $this->key = new ContentKey('category', 8, 'fr_FR');
    }

    public function testAnItemWithNoRowHoldsNoDraft(): void
    {
        self::assertNull($this->store->draftOf($this->key));
    }

    public function testTheDraftIsTheDraftAndNeverWhatIsOnline(): void
    {
        $this->contents->saveDraft($this->key, 'draft', '<p>draft</p>', null, '{"d":1}', 1);
        $this->contents->publish($this->key, new ContentSnapshot('online', '<p>online</p>', '{"p":1}'));

        $draft = $this->store->draftOf($this->key);

        self::assertSame('draft', $draft?->document);
        self::assertSame('<p>draft</p>', $draft->html);
        self::assertSame('{"d":1}', $draft->provenance);
    }

    public function testARevisionIsAddedWithItsLabelAndItsAuthor(): void
    {
        $this->store->add($this->key, new ContentSnapshot('a', '<p>a</p>', '{"a":1}'), 'draft', 9);
        $this->store->add($this->key, new ContentSnapshot('b', null, null), null, null);

        $draft = $this->store->revisions($this->key, 'draft')[0];
        $publication = $this->store->revisions($this->key, null)[0];

        self::assertSame('a', $draft->snapshot->document);
        self::assertSame(9, $this->revisions->author($draft->id));
        self::assertSame('b', $publication->snapshot->document);
        self::assertNull($this->revisions->author($publication->id));
        self::assertSame([], $this->store->revisions(new ContentKey('product', 8, 'fr_FR'), null));
    }

    public function testTheRevisionsComeWithTheirOffsetAndLimit(): void
    {
        foreach (['a', 'b', 'c', 'd'] as $document) {
            $this->store->add($this->key, new ContentSnapshot($document, null, null), null, null);
        }

        $documents = static fn (array $revisions): array => array_map(static fn ($revision): ?string => $revision->snapshot->document, $revisions);

        self::assertSame(['d', 'c', 'b', 'a'], $documents($this->store->revisions($this->key, null)));
        self::assertSame(['c', 'b'], $documents($this->store->revisions($this->key, null, 1, 2)));
        self::assertSame(['b', 'a'], $documents($this->store->revisions($this->key, null, 2)));
        self::assertSame(['d', 'c'], $documents($this->store->revisions($this->key, null, 0, 2)));
    }

    public function testARevisionIsFoundUnderItsLabelAndDeletedByItsKey(): void
    {
        $this->store->add($this->key, new ContentSnapshot('a', null, null), 'draft', null);
        $id = $this->store->revisions($this->key, 'draft')[0]->id;

        self::assertSame('a', $this->store->find($this->key, 'draft', $id)?->snapshot->document);
        self::assertNull($this->store->find($this->key, null, $id));

        $this->store->delete($this->key, $id);

        self::assertNull($this->store->find($this->key, 'draft', $id));
    }
}

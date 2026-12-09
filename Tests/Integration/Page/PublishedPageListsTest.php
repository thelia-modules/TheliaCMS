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

use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Media\CmsMediaLibrary;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\PageCard;
use OpenStudio\CmsBundle\Page\PageListQuery;
use OpenStudio\CmsBundle\Page\PageTagColor;
use OpenStudio\CmsBundle\Page\PageTagWriter;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Page\Storage\StoredTag;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaLibrary\Model\LibraryImage;

/**
 * What the lists of the repository make of the rows the storage lists: the instant given, the order of the pages
 * published together, the tag each card carries.
 */
final class PublishedPageListsTest extends CmsIntegrationTestCase
{
    public function testPagesPublishedAtTheSameSecondComeByPageId(): void
    {
        $tag = $this->tags()->add('Listtie', PageTagColor::of('#dc4a7b', '#ffffff'));
        $first = $this->tagged('Listtie A', $tag);
        $second = $this->tagged('Listtie B', $tag);
        $third = $this->tagged('Listtie C', $tag);
        $this->getPropelConnection()->exec(\sprintf("UPDATE cms_page_content SET published_at = '2020-01-01 10:00:00' WHERE page_id IN (%d, %d, %d)", $first->getId(), $second->getId(), $third->getId()));

        $ids = array_map(static fn (PageCard $card): int => $card->id, $this->repository()->withTag('Listtie', $this->locale()));

        self::assertSame([(int) $first->getId(), (int) $second->getId(), (int) $third->getId()], $ids);
    }

    public function testTheListsAreOnlineAtTheInstantGiven(): void
    {
        $tag = $this->tags()->add('Listnow');
        $now = new \DateTimeImmutable('+10 days');
        $soon = $this->tagged('Listnow soon', $tag);
        $soon->setPublishAt(new \DateTimeImmutable('+5 days'))->setPageType('default')->save();
        $leaving = $this->tagged('Listnow leaving', $tag);
        $leaving->setUnpublishAt(new \DateTimeImmutable('+5 days'))->save();
        $parent = $this->createPage('Listnow parent');
        $under = $this->createPage('Listnow under', parent: (int) $parent->getId());
        $under->setPublishAt(new \DateTimeImmutable('+5 days'))->save();

        $today = $this->ids($this->repository()->withTag('Listnow', $this->locale()));
        $later = $this->ids($this->repository()->withTag('Listnow', $this->locale(), $now));

        self::assertSame([(int) $leaving->getId()], $today);
        self::assertSame([(int) $soon->getId()], $later);
        self::assertSame([], $this->ids($this->repository()->under((int) $parent->getId(), false, null, $this->locale())));
        self::assertSame([(int) $under->getId()], $this->ids($this->repository()->under((int) $parent->getId(), false, null, $this->locale(), null, $now)));
        self::assertContains((int) $under->getId(), $this->ids($this->repository()->ofType('default', $this->locale(), new PageListQuery(limit: 1000), $now)));
        self::assertNotContains((int) $under->getId(), $this->ids($this->repository()->ofType('default', $this->locale(), new PageListQuery(limit: 1000))));
    }

    public function testEveryCardOfAListCarriesTheTagOfItsPage(): void
    {
        $tag = $this->tags()->add('Listcard', PageTagColor::of('#dc4a7b', '#ffffff'));
        $parent = $this->createPage('Listcard parent');
        $one = $this->createPage('Listcard one', parent: (int) $parent->getId());
        $one->setTagId($tag->id)->save();
        $two = $this->createPage('Listcard two', parent: (int) $parent->getId());
        $two->setTagId($tag->id)->save();
        $this->createPage('Listcard none', parent: (int) $parent->getId());

        $cards = $this->repository()->under((int) $parent->getId(), false, null, $this->locale(), new PageListQuery(sort: PageListQuery::SORT_TITLE));

        self::assertSame(['Listcard none', 'Listcard one', 'Listcard two'], array_map(static fn (PageCard $card): string => $card->title, $cards));
        self::assertSame([null, 'Listcard', 'Listcard'], array_map(static fn (PageCard $card): ?string => $card->tag, $cards));
        self::assertSame([null, '#dc4a7b', '#dc4a7b'], array_map(static fn (PageCard $card): ?string => $card->tagColor, $cards));
        self::assertSame([null, '#ffffff', '#ffffff'], array_map(static fn (PageCard $card): ?string => $card->tagTextColor, $cards));
    }

    public function testPagesOfATagComeMostRecentlyPublishedFirstWhateverTheirId(): void
    {
        $tag = $this->tags()->add('Listrecent');
        $older = $this->tagged('Listrecent A', $tag);
        $newer = $this->tagged('Listrecent B', $tag);
        $this->getPropelConnection()->exec(\sprintf("UPDATE cms_page_content SET published_at = '2020-01-01 10:00:00' WHERE page_id = %d", $older->getId()));
        $this->getPropelConnection()->exec(\sprintf("UPDATE cms_page_content SET published_at = '2024-01-01 10:00:00' WHERE page_id = %d", $newer->getId()));

        self::assertSame([(int) $newer->getId(), (int) $older->getId()], $this->ids($this->repository()->withTag('Listrecent', $this->locale())));
    }

    public function testEachCardOfAListHasItsOwnTagItsDateItsAddressItsTextsAndItsImage(): void
    {
        $red = $this->tags()->add('Listown red', PageTagColor::of('#dc4a7b', '#ffffff'));
        $blue = $this->tags()->add('Listown blue', PageTagColor::of('#0d6efd', '#000000'));
        $image = new LibraryImage();
        $image->setLocale($this->locale())->setFileName('listown.jpg')->setTitle('listown.jpg')->setAlt('Un visuel');
        $image->save();
        $this->getService(CmsMediaLibrary::class)->tag((int) $image->getId());
        $parent = $this->createPage('Listown parent');
        $one = $this->createPage('Listown one', parent: (int) $parent->getId());
        $one->setTagId($red->id)->setImageId((int) $image->getId())->setPosition(2)->save();
        $one->setLocale($this->locale())->setChapo('Un chapô')->setDescription('   ')->save();
        $two = $this->createPage('Listown two', parent: (int) $parent->getId());
        $two->setTagId($blue->id)->setPosition(1)->save();
        $two->setLocale($this->locale())->setChapo('  ')->setDescription('Une description')->save();
        $this->getPropelConnection()->exec(\sprintf("UPDATE cms_page_content SET published_at = '2024-01-01 10:00:00' WHERE page_id = %d", $two->getId()));

        $byPosition = $this->repository()->under((int) $parent->getId(), false, null, $this->locale(), new PageListQuery(sort: PageListQuery::SORT_POSITION));
        self::assertSame(['Listown two', 'Listown one'], array_map(static fn (PageCard $card): string => $card->title, $byPosition));
        [$cardTwo, $cardOne] = $byPosition;
        self::assertSame(['Listown blue', '#0d6efd', '#000000'], [$cardTwo->tag, $cardTwo->tagColor, $cardTwo->tagTextColor]);
        self::assertSame(['Listown red', '#dc4a7b', '#ffffff'], [$cardOne->tag, $cardOne->tagColor, $cardOne->tagTextColor]);
        self::assertSame('2024-01-01 10:00:00', $cardTwo->publishedAt?->format('Y-m-d H:i:s'));
        self::assertNotNull($cardOne->publishedAt);
        self::assertStringContainsString('listown-one', $cardOne->url);
        self::assertStringContainsString('listown-two', $cardTwo->url);
        self::assertSame('Un chapô', $cardOne->chapo);
        self::assertNull($cardOne->description, 'A blank text is no text.');
        self::assertSame((int) $image->getId(), $cardOne->image?->id);
        self::assertNull($cardTwo->image);
        self::assertNull($cardTwo->chapo, 'A blank text is no text.');
        self::assertSame('Une description', $cardTwo->description);

        $two->setTagId($red->id)->save();
        $tagged = $this->repository()->withTag('Listown red', $this->locale());
        self::assertCount(2, $tagged);
        $byTitle = array_column(array_map(static fn (PageCard $card): array => [$card->title, $card], $tagged), 1, 0);
        self::assertSame('Un chapô', $byTitle['Listown one']->chapo);
        self::assertNull($byTitle['Listown one']->description);
        self::assertSame((int) $image->getId(), $byTitle['Listown one']->image?->id);
        self::assertStringContainsString('listown-one', $byTitle['Listown one']->url);
        self::assertNull($byTitle['Listown two']->chapo);
        self::assertSame('Une description', $byTitle['Listown two']->description);
        self::assertNull($byTitle['Listown two']->image);
    }

    public function testTheCardsOfAListCarryTheFieldsOfTheirType(): void
    {
        $writer = $this->getService(PageTypeWriter::class);
        $writer->add('listfield-test');
        $writer->describe('listfield-test', $this->locale(), 'Liste', 'Pages à champs.', new Brief('Une page.', 'neutre'));
        $writer->saveField('listfield-test', null, $this->locale(), ['code' => 'servings', 'kind' => 'integer', 'label' => 'Personnes']);
        $tag = $this->tags()->add('Listfield');
        $page = $this->createPage('Listfield one', published: false);
        $page->setPageType('listfield-test')->setTagId($tag->id)->save();
        SavedDraft::of($this->writer(), $page, $this->locale(), new PageDraft(title: 'Listfield one', fields: ['servings' => 4]));
        $this->writer()->publish((int) $page->getId(), $this->locale());

        self::assertSame(['servings' => 4], $this->repository()->withTag('Listfield', $this->locale())[0]->fields);
        self::assertSame(['servings' => 4], $this->repository()->ofType('listfield-test', $this->locale())[0]->fields);
    }

    /**
     * @param list<PageCard> $cards
     *
     * @return list<int>
     */
    private function ids(array $cards): array
    {
        return array_map(static fn (PageCard $card): int => $card->id, $cards);
    }

    private function tagged(string $title, StoredTag $tag): CmsPage
    {
        $page = $this->createPage($title);
        $page->setTagId($tag->id)->save();

        return $page;
    }

    private function repository(): PublishedPageRepository
    {
        return $this->getService(PublishedPageRepository::class);
    }

    private function tags(): PageTagWriter
    {
        return $this->getService(PageTagWriter::class);
    }
}

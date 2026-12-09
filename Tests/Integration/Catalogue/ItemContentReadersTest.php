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

namespace TheliaCMS\Tests\Integration\Catalogue;

use OpenStudio\CmsBundle\Content\Admin\SectionUsageFinder;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Content\Site\SiteComponentUsage;
use OpenStudio\CmsBundle\Content\Site\SiteComponentValidator;
use OpenStudio\CmsBundle\Content\Site\SitePropReader;
use OpenStudio\CmsBundle\Tests\Support\Component\PriceTable;
use TheliaCMS\Catalogue\PropelItemContentRows;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * What the readers of the documents of the items take from the port: the components in use, in the draft and in
 * what is online, in every language, and the versions of a component that would break a document.
 */
final class ItemContentReadersTest extends CmsIntegrationTestCase
{
    private const string COMPONENT = 'Probe:ItemUsage';

    private const int BASE = 900400;

    public function testAComponentIsUsedByEveryItemHoldingItInItsDraftOrWhatIsOnline(): void
    {
        $rows = new PropelItemContentRows();
        $document = json_encode(['version' => 1, 'sections' => [['id' => 'a', 'component' => self::COMPONENT, 'props' => []]]], \JSON_THROW_ON_ERROR);
        $rows->saveDraft(new ContentKey('product', self::BASE + 1, 'fr_FR'), $document, '<p>x</p>', null, null, 1);
        $rows->saveDraft(new ContentKey('product', self::BASE + 1, 'en_US'), $document, '<p>x</p>', null, null, 1);
        $rows->publish(new ContentKey('product', self::BASE + 2, 'fr_FR'), new ContentSnapshot($document, '<p>x</p>', null));
        $rows->saveDraft(new ContentKey('category', self::BASE + 1, 'fr_FR'), $document, '<p>x</p>', null, null, 1);
        $rows->saveDraft(new ContentKey('product', self::BASE + 3, 'fr_FR'), '{"version":1,"sections":[]}', '<p>x</p>', null, null, 1);

        $finder = $this->getService(SectionUsageFinder::class);

        self::assertSame(3, $finder->pageCounts()[self::COMPONENT] ?? 0, 'An item in two languages is one use; the same id of another family is another.');
        self::assertSame(
            [['type' => 'category', 'id' => self::BASE + 1], ['type' => 'product', 'id' => self::BASE + 1], ['type' => 'product', 'id' => self::BASE + 2]],
            $finder->usersOf(self::COMPONENT),
        );
    }

    public function testAVersionOfAComponentIsCheckedAgainstWhatIsOnlineToo(): void
    {
        $repository = $this->getService(SiteComponentRepository::class);
        $repository->save((new SiteComponentValidator())->validate(PriceTable::component()), SiteComponentRepository::STATUS_READY);
        $document = (new Document([new Section('plans', 'Site:PriceTable', ['plans' => [['name' => 'Studio', 'price' => '40 €']]])]))->toJson();
        $rows = new PropelItemContentRows();
        $rows->publish(new ContentKey('product', self::BASE + 4, 'fr_FR'), new ContentSnapshot($document, '<p>x</p>', null));
        $rows->saveDraft(new ContentKey('category', self::BASE + 5, 'en_US'), $document, '<p>x</p>', null, null, 1);

        $renamed = PriceTable::renamingThePlanName();
        $breakages = $this->getService(SiteComponentUsage::class)->breakages($renamed, (new SitePropReader())->read($renamed->props));
        $mine = array_values(array_filter($breakages, static fn (string $breakage): bool => str_contains($breakage, '#'.(self::BASE + 4).' ') || str_contains($breakage, '#'.(self::BASE + 5).' ')));

        self::assertCount(2, $mine);
        self::assertStringContainsString(\sprintf('The product #%d (fr_FR, published)', self::BASE + 4), $mine[1]);
        self::assertStringContainsString(\sprintf('The category #%d (en_US, draft)', self::BASE + 5), $mine[0]);
    }
}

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

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\EventDispatcher\Event;
use Thelia\Core\Event\Category\CategoryDeleteEvent;
use Thelia\Core\Event\Content\ContentDeleteEvent;
use Thelia\Core\Event\Folder\FolderDeleteEvent;
use Thelia\Core\Event\Product\ProductDeleteEvent;
use Thelia\Core\Event\TheliaEvents;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Catalogue\PropelItemTemplateRows;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * An item the shop deletes takes the page template it followed with it: nothing else would, no key ties the two.
 *
 * Sabotage: take the template out of ItemContentRepository::forget().
 */
final class ItemDeletionListenerTest extends CmsIntegrationTestCase
{
    /**
     * @param \Closure(FixtureFactory): int $create
     * @param \Closure(int): Event          $event
     */
    #[DataProvider('items')]
    public function testADeletedItemTakesItsTemplateWithItAndNoOther(CatalogueItemType $type, \Closure $create, \Closure $event, string $eventName): void
    {
        $id = $create(new FixtureFactory($this->getPropelConnection()));
        $templates = new PropelItemTemplateRows();

        foreach (CatalogueItemType::cases() as $family) {
            $templates->assign($family->value, $id, 'recipe');
        }

        $this->getService(EventDispatcherInterface::class)->dispatch($event($id), $eventName);

        foreach (CatalogueItemType::cases() as $family) {
            self::assertSame($family === $type ? null : 'recipe', $templates->pageTypeOf($family->value, $id), $family->value);
        }
    }

    /**
     * @return iterable<string, array{CatalogueItemType, \Closure(FixtureFactory): int, \Closure(int): Event, string}>
     */
    public static function items(): iterable
    {
        yield 'product' => [CatalogueItemType::Product, static fn (FixtureFactory $factory): int => (int) $factory->product($factory->category(), $factory->taxRule(), $factory->currency())->getId(), static fn (int $id): Event => new ProductDeleteEvent($id), TheliaEvents::PRODUCT_DELETE];
        yield 'category' => [CatalogueItemType::Category, static fn (FixtureFactory $factory): int => (int) $factory->category()->getId(), static fn (int $id): Event => new CategoryDeleteEvent($id), TheliaEvents::CATEGORY_DELETE];
        yield 'folder' => [CatalogueItemType::Folder, static fn (FixtureFactory $factory): int => (int) $factory->folder()->getId(), static fn (int $id): Event => new FolderDeleteEvent($id), TheliaEvents::FOLDER_DELETE];
        yield 'content' => [CatalogueItemType::Content, static fn (FixtureFactory $factory): int => (int) $factory->content($factory->folder())->getId(), static fn (int $id): Event => new ContentDeleteEvent($id), TheliaEvents::CONTENT_DELETE];
    }
}

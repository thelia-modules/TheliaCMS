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

namespace TheliaCMS\Catalogue\Admin;

use OpenStudio\CmsBundle\Catalogue\CatalogueItem;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Catalogue\ItemFields;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Content\Editing\ContentTarget;
use OpenStudio\CmsBundle\Content\Kind\UnknownContentKindException;
use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use OpenStudio\CmsBundle\Http\CachePurger;
use OpenStudio\CmsBundle\Page\Admin\PageContentTargets;

/**
 * Builds the `ContentTarget` of a catalogue item for the shared writer, and
 * hands the pages to `PageContentTargets` of the core, so the callers that
 * serve both families ask one class.
 */
final readonly class ContentTargets
{
    public function __construct(
        private ActivityLog $activityLog,
        private ItemContentRows $itemContents,
        private CachePurger $httpCache,
        private ItemRevisionStore $itemRevisions,
        private PageContentTargets $pageTargets,
        private ItemFields $itemFields,
    ) {
    }

    /**
     * The target of a page, kinds included: built by the core.
     *
     * @throws UnknownContentKindException when the page is a hidden content of a kind no active module declares
     */
    public function forPage(int $pageId, string $locale): ContentTarget
    {
        return $this->pageTargets->forPage($pageId, $locale);
    }

    public function forItem(CatalogueItem $item): ItemContentTarget
    {
        return $this->forItemKey($item->type, $item->id, $item->locale);
    }

    /** For the callers that hold the type, the id and the language, not the item. */
    public function forItemKey(CatalogueItemType $type, int $id, string $locale): ItemContentTarget
    {
        return new ItemContentTarget($type, $id, $locale, $this->itemContents, $this->activityLog, $this->httpCache, $this->itemRevisions, $this->itemFields);
    }
}

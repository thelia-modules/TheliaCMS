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

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Catalogue\ItemFields;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\ContentRow;
use OpenStudio\CmsBundle\Content\Editing\ContentTarget;
use OpenStudio\CmsBundle\Content\Editing\PublishedWithoutSections;
use OpenStudio\CmsBundle\Content\Editing\RevisionStore;
use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use OpenStudio\CmsBundle\Http\CachePurger;
use OpenStudio\CmsBundle\Page\Admin\MissingPageFieldsException;
use OpenStudio\CmsBundle\Page\Field\FieldDefinition;

/**
 * A catalogue item in one language, for the shared writer. The template it
 * follows may require values, and those of its fields go online with the
 * document, or alone. It has no search index; it adds the purge of its
 * key in a shared cache, on every publication, rendering and unpublication,
 * even when nothing was online. Its log entries are filed under the page
 * resource (the default of `ActivityLog::record()`) with the id of the item.
 */
final readonly class ItemContentTarget implements ContentTarget, PublishedWithoutSections
{
    public function __construct(
        private CatalogueItemType $type,
        private int $id,
        private string $locale,
        private ItemContentRows $contents,
        private ActivityLog $activityLog,
        private CachePurger $httpCache,
        private ItemRevisionStore $revisions,
        private ItemFields $fields,
    ) {
    }

    public function key(): ContentKey
    {
        return new ContentKey($this->type->value, $this->id, $this->locale);
    }

    public function row(): ContentRow
    {
        $key = $this->key();

        return new ItemContentRow($key, $this->contents->find($key), $this->contents);
    }

    public function revisions(): RevisionStore
    {
        return $this->revisions;
    }

    public function refuseBeforeRendering(): void
    {
        $missing = $this->fields->of($this->type, $this->id, $this->locale)->missing();

        if ([] !== $missing) {
            throw MissingPageFieldsException::forItem($this->type, $this->id, $this->locale, array_map(fn (FieldDefinition $field): string => $field->label($this->locale), $missing));
        }
    }

    public function hasMoreThanSections(): bool
    {
        return $this->fields->of($this->type, $this->id, $this->locale)->isFilled();
    }

    public function refuseRendered(string $html): void
    {
    }

    public function emptyContent(): \Throwable
    {
        return EmptyItemContentException::for($this->type, $this->id, $this->locale);
    }

    public function notAKeptDraft(int $revisionId): \InvalidArgumentException
    {
        return new \InvalidArgumentException(\sprintf('Revision #%d is not a kept draft of the %s #%d in %s.', $revisionId, $this->type->value, $this->id, $this->locale));
    }

    public function brokenHeadings(array $problems): \Throwable
    {
        return ItemHeadingStructureException::for($this->type, $this->id, $this->locale, $problems);
    }

    public function inaccessible(array $problems): \Throwable
    {
        return ItemAccessibilityException::for($this->type, $this->id, $this->locale, $problems);
    }

    public function duringPublication(string $html): void
    {
        $this->fields->publish($this->type, $this->id, $this->locale);
    }

    public function afterSaved(): void
    {
        $this->activityLog->record('UPDATE', $this->id, \sprintf('CMS content of the %s #%d edited in %s', $this->type->value, $this->id, $this->locale));
    }

    public function afterPublished(bool $wasOnline, bool $withCustomCode): void
    {
        $this->httpCache->purge([$this->type->cacheKey($this->id)]);
        $this->activityLog->record('PUBLISH', $this->id, \sprintf(
            'CMS content of the %s #%d published in %s%s',
            $this->type->value,
            $this->id,
            $this->locale,
            $withCustomCode ? ' (custom code allowed)' : '',
        ));
    }

    public function afterRenderedAgain(): void
    {
        $this->httpCache->purge([$this->type->cacheKey($this->id)]);
    }

    public function afterUnpublished(bool $wasOnline): void
    {
        $this->httpCache->purge([$this->type->cacheKey($this->id)]);
        $this->activityLog->record('UNPUBLISH', $this->id, \sprintf('CMS content of the %s #%d unpublished in %s', $this->type->value, $this->id, $this->locale));
    }
}

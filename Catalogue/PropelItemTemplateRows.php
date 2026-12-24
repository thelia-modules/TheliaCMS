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

namespace TheliaCMS\Catalogue;

use OpenStudio\CmsBundle\Catalogue\Storage\ItemTemplateRows;
use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemFields;
use OpenStudio\CmsBundle\Catalogue\Storage\StoredItemTemplate;
use OpenStudio\CmsBundle\Page\Field\WrittenFields;
use OpenStudio\CmsBundle\Storage\StoredTime;
use Propel\Runtime\Propel;
use TheliaCMS\Model\CmsItemTemplate;
use TheliaCMS\Model\CmsItemTemplateI18n;
use TheliaCMS\Model\CmsItemTemplateI18nQuery;
use TheliaCMS\Model\CmsItemTemplateQuery;
use TheliaCMS\Model\Map\CmsItemTemplateI18nTableMap;
use TheliaCMS\Model\Map\CmsItemTemplateTableMap;

/**
 * The page template of each catalogue item through the Propel model of `cms_item_template`. The dates are set here from
 * the clock of the core, never left to the timestampable behaviour.
 */
final readonly class PropelItemTemplateRows implements ItemTemplateRows
{
    public function pageTypeOf(string $itemType, int $itemId): ?string
    {
        return $this->query($itemType, $itemId)->findOne()?->getPageType();
    }

    public function all(): array
    {
        $links = [];

        foreach (CmsItemTemplateQuery::create()->orderByItemType()->orderByItemId()->find() as $row) {
            $links[] = new StoredItemTemplate((string) $row->getItemType(), (int) $row->getItemId(), (string) $row->getPageType());
        }

        return $links;
    }

    public function countsByPageType(): array
    {
        $counts = [];

        /** @var list<array{PageType: string, items: int|string}> $rows */
        $rows = CmsItemTemplateQuery::create()
            ->withColumn('COUNT(*)', 'items')
            ->groupByPageType()
            ->orderByPageType()
            ->select(['PageType', 'items'])
            ->find()
            ->toArray();

        foreach ($rows as $row) {
            $counts[$row['PageType']] = (int) $row['items'];
        }

        return $counts;
    }

    public function assign(string $itemType, int $itemId, string $pageType): void
    {
        $now = StoredTime::now();
        $row = $this->query($itemType, $itemId)->findOne()
            ?? (new CmsItemTemplate())->setItemType($itemType)->setItemId($itemId)->setCreatedAt($now);
        $row->setPageType($pageType);

        if (!$row->isModified()) {
            return;
        }

        $this->save($row->setUpdatedAt($now));
    }

    public function fieldsOf(string $itemType, int $itemId, string $locale): ?StoredItemFields
    {
        $row = $this->query($itemType, $itemId)->findOne();

        if (null === $row) {
            return null;
        }

        $texts = $this->texts($row, $locale);

        return new StoredItemFields(
            $row->getDraftFields(),
            $texts?->getDraftTranslatedFields(),
            $row->getFields(),
            $texts?->getTranslatedFields(),
        );
    }

    public function fieldLocales(string $itemType, int $itemId): array
    {
        $row = $this->query($itemType, $itemId)->findOne();
        $locales = [];

        if (null !== $row) {
            foreach (CmsItemTemplateI18nQuery::create()->filterById($row->getId())->orderByLocale()->find() as $texts) {
                $locales[] = (string) $texts->getLocale();
            }
        }

        return $locales;
    }

    public function saveDraftFields(string $itemType, int $itemId, string $locale, WrittenFields $fields): void
    {
        $held = $this->fieldsOf($itemType, $itemId, $locale) ?? new StoredItemFields();

        $this->overwriteFields($itemType, $itemId, $locale, new StoredItemFields($fields->fields, $fields->translatedFields, $held->fields, $held->translatedFields));
    }

    public function publishFields(string $itemType, int $itemId, string $locale): void
    {
        $held = $this->fieldsOf($itemType, $itemId, $locale);

        if (null !== $held) {
            $this->overwriteFields($itemType, $itemId, $locale, new StoredItemFields($held->draftFields, $held->draftTranslatedFields, $held->draftFields, $held->draftTranslatedFields));
        }
    }

    public function overwriteFields(string $itemType, int $itemId, string $locale, StoredItemFields $fields): void
    {
        $row = $this->query($itemType, $itemId)->findOne()
            ?? throw new \LogicException(\sprintf('The %s #%d follows no page template: it holds no value.', $itemType, $itemId));

        // The shared values and the ones of the language are two rows: both, or none.
        Propel::getWriteConnection(CmsItemTemplateTableMap::DATABASE_NAME)->transaction(function () use ($row, $locale, $fields): void {
            $this->save($row->setDraftFields($fields->draftFields)->setFields($fields->fields));
            $texts = $this->texts($row, $locale);

            if (null === $texts && null === $fields->draftTranslatedFields && null === $fields->translatedFields) {
                return;
            }

            $texts ??= (new CmsItemTemplateI18n())->setId($row->getId())->setLocale($locale);
            $texts->setDraftTranslatedFields($fields->draftTranslatedFields)->setTranslatedFields($fields->translatedFields);

            try {
                $texts->save();
            } catch (\Throwable $throwable) {
                CmsItemTemplateI18nTableMap::removeInstanceFromPool($texts);

                throw $throwable;
            }
        });
    }

    public function removeOfItem(string $itemType, int $itemId): void
    {
        // The rows of the languages go by the key of the database.
        $this->query($itemType, $itemId)->delete();
        CmsItemTemplateTableMap::clearInstancePool();
        CmsItemTemplateI18nTableMap::clearInstancePool();
    }

    private function save(CmsItemTemplate $row): void
    {
        try {
            $row->keepUpdateDateUnchanged()->save();
        } catch (\Throwable $throwable) {
            // The pooled instance holds what was refused: a later read of the request must see the table.
            CmsItemTemplateTableMap::removeInstanceFromPool($row);

            throw $throwable;
        }
    }

    private function texts(CmsItemTemplate $row, string $locale): ?CmsItemTemplateI18n
    {
        return CmsItemTemplateI18nQuery::create()->filterById($row->getId())->filterByLocale($locale)->findOne();
    }

    private function query(string $itemType, int $itemId): CmsItemTemplateQuery
    {
        return CmsItemTemplateQuery::create()->filterByItemType($itemType)->filterByItemId($itemId);
    }
}

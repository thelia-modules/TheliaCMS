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

namespace TheliaCMS\Generation\Component;

use OpenStudio\CmsBundle\Content\PickedRecord;
use OpenStudio\CmsBundle\Generation\Component\CatalogueSamples;
use OpenStudio\CmsBundle\Generation\Component\SampleRecord;
use Propel\Runtime\ActiveQuery\Criteria;
use Thelia\Model\Category;
use Thelia\Model\CategoryQuery;
use Thelia\Model\Folder;
use Thelia\Model\FolderQuery;
use Thelia\Model\Product;
use Thelia\Model\ProductQuery;

/**
 * The products, categories and folders of the shop shown on the site, read through Propel.
 */
final readonly class TheliaCatalogueSamples implements CatalogueSamples
{
    public function offered(PickedRecord $kind, int $limit, array $locales): array
    {
        $query = $this->visible($kind);

        if (null === $query) {
            return [];
        }

        $records = [];

        foreach ($query->orderByCreatedAt(Criteria::DESC)->orderById(Criteria::DESC)->limit($limit)->find() as $model) {
            $name = $this->nameOf($model, $locales);

            if ($model instanceof Product) {
                $name = '' === $name ? (string) $model->getRef() : \sprintf('%s (%s)', $name, $model->getRef());
            }

            $records[] = new SampleRecord($kind, (int) $model->getId(), $name);
        }

        return $records;
    }

    public function shown(PickedRecord $kind, array $ids): array
    {
        $query = $this->visible($kind);

        if (null === $query) {
            return [];
        }

        return array_map(intval(...), $query->filterById($ids, Criteria::IN)->select('Id')->find()->toArray());
    }

    private function visible(PickedRecord $kind): ProductQuery|CategoryQuery|FolderQuery|null
    {
        return match ($kind) {
            PickedRecord::Product => ProductQuery::create()->filterByVisible(1),
            PickedRecord::Category => CategoryQuery::create()->filterByVisible(1),
            PickedRecord::Folder => FolderQuery::create()->filterByVisible(1),
            default => null,
        };
    }

    /**
     * The title in the language of the sample, then in the default language
     * of the shop.
     *
     * @param list<string> $locales
     */
    private function nameOf(Product|Category|Folder $model, array $locales): string
    {
        foreach ($locales as $locale) {
            $model->setLocale($locale);
            $title = trim((string) $model->getTitle());

            if ('' !== $title) {
                return $title;
            }
        }

        return '';
    }
}

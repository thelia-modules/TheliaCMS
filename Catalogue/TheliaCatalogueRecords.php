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

use OpenStudio\CmsBundle\Catalogue\CatalogueRecords;
use Propel\Runtime\ActiveQuery\Criteria;
use Thelia\Model\CategoryQuery;
use Thelia\Model\FolderQuery;
use Thelia\Model\ProductQuery;

/**
 * The products, categories and folders of the shop, read through the models of the core of Thelia.
 */
final readonly class TheliaCatalogueRecords implements CatalogueRecords
{
    public function existing(string $kind, array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $query = match ($kind) {
            self::PRODUCT => ProductQuery::create(),
            self::CATEGORY => CategoryQuery::create(),
            self::FOLDER => FolderQuery::create(),
            default => null,
        };

        if (null === $query) {
            return [];
        }

        return array_map(intval(...), $query->filterById($ids, Criteria::IN)->orderById()->select('Id')->find()->toArray());
    }
}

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

namespace TheliaCMS\Menu;

use OpenStudio\CmsBundle\Menu\CatalogueMenuTarget;
use OpenStudio\CmsBundle\Menu\CatalogueMenuTargets;
use OpenStudio\CmsBundle\Menu\MenuTargetType;
use Thelia\Model\CategoryQuery;
use Thelia\Model\ContentQuery;
use Thelia\Model\FolderQuery;
use Thelia\Model\ProductQuery;
use TheliaCMS\Http\CoreUrls;

/**
 * The content, folder, category and product of the shop a menu entry points at: the row, its title in the
 * language, whether it is online and its rewritten address.
 */
final readonly class TheliaCatalogueMenuTargets implements CatalogueMenuTargets
{
    public function find(MenuTargetType $type, int $id, string $locale): ?CatalogueMenuTarget
    {
        $item = match ($type) {
            MenuTargetType::Content => ContentQuery::create()->findPk($id),
            MenuTargetType::Folder => FolderQuery::create()->findPk($id),
            MenuTargetType::Category => CategoryQuery::create()->findPk($id),
            MenuTargetType::Product => ProductQuery::create()->findPk($id),
            default => null,
        };

        if (null === $item) {
            return null;
        }

        $item->setLocale($locale);
        $visible = 1 === $item->getVisible();

        return new CatalogueMenuTarget(
            (string) $item->getTitle(),
            $visible,
            $visible ? $this->rewrittenUrl($type->value, $id, $locale) : null,
        );
    }

    /**
     * `Model::getUrl()` cannot be used here: it dereferences the URL singleton,
     * which does not exist outside an HTTP request, so a menu rendered from a
     * command would take the whole command down.
     */
    private function rewrittenUrl(string $view, int $id, string $locale): ?string
    {
        $urls = CoreUrls::instance();

        if (null === $urls) {
            return null;
        }

        try {
            return $urls->retrieve($view, $id, $locale)->toString();
        } catch (\Throwable) {
            return null;
        }
    }
}

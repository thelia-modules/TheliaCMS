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

namespace TheliaCMS\Tests\Integration\ImportExport;

use TheliaCMS\Model\Map\CmsComponentTableMap;
use TheliaCMS\Model\Map\CmsPageContentTableMap;
use TheliaCMS\Model\Map\CmsPageI18nTableMap;
use TheliaCMS\Model\Map\CmsPageTableMap;
use TheliaCMS\Model\Map\CmsPageTypeDefinitionTableMap;
use TheliaLibrary\Model\LibraryImage;

/**
 * The shop the contracts of the export and of the import are played on.
 */
trait TransfersATheliaSite
{
    protected function serviceOfTheSite(string $class): object
    {
        return $this->getService($class);
    }

    protected function localeOfTheSite(): string
    {
        return $this->locale();
    }

    protected function rowsOfTheSite(string $sql): array
    {
        return $this->getPropelConnection()->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
    }

    protected function writeOnTheSite(string $sql): void
    {
        $this->getPropelConnection()->exec($sql);
    }

    protected function forgetTheAddresses(): void
    {
        $this->writeOnTheSite("DELETE FROM rewriting_url WHERE view = 'cmspage'");
    }

    protected function addressOf(int $pageId, string $locale): ?string
    {
        return $this->rowsOfTheSite(\sprintf("SELECT url FROM rewriting_url WHERE view = 'cmspage' AND redirected IS NULL AND view_id = %d AND view_locale = '%s'", $pageId, $locale))[0]['url'] ?? null;
    }

    protected function anImageNamed(string $fileName): int
    {
        $image = (new LibraryImage())->setLocale($this->locale())->setFileName($fileName)->setTitle($fileName);
        $image->save();

        return (int) $image->getId();
    }

    /** Propel keeps the rows it has read: the ones deleted by a statement would be found again. */
    protected function forgetWhatIsInMemory(): void
    {
        foreach ([CmsPageTableMap::class, CmsPageI18nTableMap::class, CmsPageContentTableMap::class, CmsPageTypeDefinitionTableMap::class, CmsComponentTableMap::class] as $table) {
            $table::clearInstancePool();
        }
    }
}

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

use OpenStudio\CmsBundle\ImportExport\SiteExporter;
use TheliaCMS\Model\Map\CmsPageContentTableMap;
use TheliaCMS\Model\Map\CmsPageI18nTableMap;
use TheliaCMS\Model\Map\CmsPageTableMap;
use TheliaCMS\Model\Map\CmsTagTableMap;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Integration\CountsStatements;

/**
 * What the export of a site costs: the contents and the texts of the pages come in one read each, whatever the number
 * of pages (it was a read per page, and per language).
 */
final class SiteExportCostTest extends CmsIntegrationTestCase
{
    use CountsStatements;

    public function testTheContentsAndTheTextsOfAllThePagesAreEachOneStatement(): void
    {
        $exporter = $this->getService(SiteExporter::class);
        $tables = [CmsPageTableMap::class, CmsPageI18nTableMap::class, CmsPageContentTableMap::class, CmsTagTableMap::class];
        $count = function (int $pages) use ($exporter, $tables): array {
            for ($index = 0; $index < $pages; ++$index) {
                $this->createPage('Page de coût '.uniqid(), html: '<p>x</p>');
            }

            $this->forgetWhatWasRead($tables);
            $statements = $this->statementsSentBy(static function () use ($exporter): void {
                $exporter->export();
            });

            return [
                \count(array_filter($statements, static fn (string $statement): bool => str_contains($statement, 'FROM `cms_page_content`') || str_contains($statement, 'FROM cms_page_content'))),
                \count(array_filter($statements, static fn (string $statement): bool => str_contains($statement, 'FROM `cms_page_i18n`'))),
                \count($statements),
            ];
        };

        [$contentsFew, $textsFew] = $count(2);
        [$contentsMany, $textsMany, $total] = $count(6);

        self::assertSame(1, $contentsFew);
        self::assertSame(1, $contentsMany);
        self::assertSame(1, $textsFew);
        self::assertSame(1, $textsMany);
        // The addresses of the pages (one read per page and language, by the port of the addresses) are the rest.
        self::assertLessThan(120, $total);
    }
}

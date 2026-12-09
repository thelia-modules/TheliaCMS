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

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\ImportExport\ExportFormat;
use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use TheliaCMS\ImportExport\SiteImporter;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The import is one unit of work: the pages, their texts, their contents, their search rows and their addresses go
 * through the storage on the connection of the transaction the importer opens, so a file that fails halfway leaves the
 * site as it was (lot J2b2). Played outside the transaction of the suite, so that the commit and the rollback are real;
 * what the import made is deleted afterwards.
 */
final class ImportUnitOfWorkTest extends CmsIntegrationTestCase
{
    private const string TRIGGER = 'cms_test_refuse_search_of_import';

    protected bool $useTransaction = false;

    private int $lastPageBefore = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lastPageBefore = (int) $this->getPropelConnection()->query('SELECT COALESCE(MAX(id), 0) FROM cms_page')->fetchColumn();
    }

    protected function tearDown(): void
    {
        $connection = $this->getPropelConnection();
        $connection->exec('DROP TRIGGER IF EXISTS '.self::TRIGGER);
        $connection->exec(\sprintf("DELETE FROM rewriting_url WHERE view IN ('cmspage', 'cms-page') AND view_id > %d", $this->lastPageBefore));
        $connection->exec(\sprintf('DELETE FROM cms_page WHERE id > %d', $this->lastPageBefore));

        parent::tearDown();
    }

    public function testAFileThatFailsHalfwayLeavesNothingOfThePagesItAlreadyWrote(): void
    {
        $this->getPropelConnection()->exec(\sprintf(
            "CREATE TRIGGER %s BEFORE INSERT ON cms_page_search FOR EACH ROW BEGIN IF NEW.content LIKE '%%Refusedword%%' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refused by the test'; END IF; END",
            self::TRIGGER,
        ));

        try {
            $this->import([$this->page('Importedfirst', 'Firstword'), $this->page('Importedsecond', 'Refusedword')]);
            self::fail('The search row of the second page is refused, so the import fails.');
        } catch (\Throwable $throwable) {
            self::assertStringContainsString('refused by the test', $throwable->getMessage().$throwable->getPrevious()?->getMessage());
        }

        $connection = $this->getPropelConnection();
        $after = static fn (string $sql) => (int) $connection->query($sql)->fetchColumn();

        self::assertSame(0, $after(\sprintf('SELECT COUNT(*) FROM cms_page WHERE id > %d', $this->lastPageBefore)), 'No page of the file is left.');
        self::assertSame(0, $after(\sprintf('SELECT COUNT(*) FROM cms_page_i18n WHERE id > %d', $this->lastPageBefore)), 'No text.');
        self::assertSame(0, $after(\sprintf('SELECT COUNT(*) FROM cms_page_content WHERE page_id > %d', $this->lastPageBefore)), 'No content.');
        self::assertSame(0, $after(\sprintf('SELECT COUNT(*) FROM cms_page_search WHERE page_id > %d', $this->lastPageBefore)), 'No search row.');
        self::assertSame(0, $after(\sprintf("SELECT COUNT(*) FROM rewriting_url WHERE view IN ('cmspage', 'cms-page') AND view_id > %d", $this->lastPageBefore)), 'No address.');
    }

    public function testTheSameFileWithoutTheRefusalCommitsEveryPageWithItsContentSearchRowAndAddress(): void
    {
        $report = $this->import([$this->page('Importedfirst', 'Firstword'), $this->page('Importedsecond', 'Secondword')]);

        self::assertSame(['pages' => 2], $report->createdCounts());
        $connection = $this->getPropelConnection();
        $after = static fn (string $sql) => (int) $connection->query($sql)->fetchColumn();

        self::assertSame(2, $after(\sprintf('SELECT COUNT(*) FROM cms_page WHERE id > %d', $this->lastPageBefore)));
        self::assertSame(2, $after(\sprintf('SELECT COUNT(*) FROM cms_page_content WHERE page_id > %d AND published_at IS NOT NULL', $this->lastPageBefore)));
        self::assertSame(2, $after(\sprintf('SELECT COUNT(*) FROM cms_page_search WHERE page_id > %d', $this->lastPageBefore)));
        self::assertSame(2, $after(\sprintf("SELECT COUNT(*) FROM rewriting_url WHERE view IN ('cmspage', 'cms-page') AND view_id > %d", $this->lastPageBefore)));
    }

    /**
     * @param list<array<string, mixed>> $pages
     */
    private function import(array $pages): \OpenStudio\CmsBundle\ImportExport\ImportReport
    {
        return $this->getService(SiteImporter::class)->import(SiteDocument::fromArray([
            'format' => ExportFormat::NAME,
            'version' => ExportFormat::VERSION,
            'module_version' => '2.3.1',
            'locales' => [$this->locale()],
            'pages' => $pages,
        ]), new ImportOptions());
    }

    /**
     * @return array<string, mixed>
     */
    private function page(string $title, string $word): array
    {
        $html = '<p>'.$word.'</p>';
        $document = Document::richText($html)->toJson();

        return [
            'uid' => 'page-'.$title,
            'parent' => null,
            'position' => 0,
            'visible' => true,
            'page_type' => 'default',
            'translations' => [$this->locale() => ['title' => $title, 'slug' => 'import-uow-'.strtolower($title)]],
            'contents' => [$this->locale() => [
                'draft_document' => $document,
                'draft_html' => $html,
                'published_document' => $document,
                'published_html' => $html,
                'published_at' => '2026-10-01T00:00:00+00:00',
            ]],
        ];
    }
}

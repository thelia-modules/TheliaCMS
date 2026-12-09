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

namespace TheliaCMS\Tests\Integration\Page;

use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Document\PageDocumentWriter;
use OpenStudio\CmsBundle\Page\PageTypeRepository;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Storage\Transactions;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Thelia\Model\AdminLogQuery;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Support\TheliaLocalFiles;

/**
 * The unit of work of the deletion of a page type: its model goes with it in one transaction, and the files of the
 * model and the entry of the log come after the commit, never after a rollback.
 *
 * Runs outside the transaction of the suite: a nested rollback of Propel only marks the outer one and undoes nothing.
 */
final class PageTypeWriterUnitOfWorkTest extends CmsIntegrationTestCase
{
    protected bool $useTransaction = false;

    public function testTheFilesOfTheModelAndTheLogComeAfterTheCommitNeverAfterARollback(): void
    {
        $code = 'uow-'.bin2hex(random_bytes(3));
        [$modelId, $file, $path] = $this->givenATypeWithAModelHoldingADocument($code);
        $writer = $this->getService(PageTypeWriter::class);

        try {
            $this->getService(Transactions::class)->run(static function () use ($writer, $code): void {
                $writer->delete($code);

                throw new \RuntimeException('The unit the deletion joined fails after it.');
            });
        } catch (\RuntimeException $failure) {
            self::assertSame('The unit the deletion joined fails after it.', $failure->getMessage());
        }

        self::assertTrue($this->getService(PageTypeRepository::class)->exists($code), 'The type is back.');
        self::assertNotNull((new PropelPageRows())->find($modelId), 'The model is back.');
        self::assertFileExists($file, 'The files are deleted once the outermost unit has committed, never after a rollback.');
        self::assertSame(0, $this->logEntriesAbout($code), 'Nothing is logged for a unit that failed.');

        $writer->delete($code);

        self::assertFalse($this->getService(PageTypeRepository::class)->exists($code));
        self::assertNull((new PropelPageRows())->find($modelId), 'The model went with its type.');
        self::assertFileDoesNotExist($file);
        self::assertSame(1, $this->logEntriesAbout($code), 'The deletion is logged once, after the commit.');
        @unlink($path);
    }

    /**
     * @return array{0: int, 1: string, 2: string}
     */
    private function givenATypeWithAModelHoldingADocument(string $code): array
    {
        $this->getService(PageTypeWriter::class)->add($code);
        $modelId = $this->getService(CmsPageWriter::class)->createModel($code, $this->locale(), $code.' (model)');
        $path = (string) tempnam(sys_get_temp_dir(), 'cms-page-document-');
        file_put_contents($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
        $stored = $this->getService(PageDocumentWriter::class)->add($modelId, [new UploadedFile($path, 'fiche.pdf', null, \UPLOAD_ERR_OK, test: true)])->stored[0];

        return [$modelId, TheliaLocalFiles::documents()->path($stored->file), $path];
    }

    private function logEntriesAbout(string $code): int
    {
        $count = 0;

        foreach (AdminLogQuery::create()->filterByResource(CmsResources::SETTINGS)->find() as $entry) {
            if (str_contains((string) $entry->getMessage(), \sprintf('Page type "%s" deleted', $code))) {
                ++$count;
            }
        }

        return $count;
    }
}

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

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\Storage\StepValues;
use OpenStudio\CmsBundle\Http\CachePurgerInterface;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\Admin\PagePlacement;
use OpenStudio\CmsBundle\Page\Document\PageDocumentWriter;
use OpenStudio\CmsBundle\Page\TrashPurger;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Storage\Transactions;
use Propel\Runtime\Connection\ConnectionWrapper;
use Propel\Runtime\Propel;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Thelia\Model\AdminLogQuery;
use TheliaCMS\Address\TheliaPageAddresses;
use TheliaCMS\Content\Editing\PropelContentStepRows;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Support\TheliaLocalFiles;

/**
 * The unit of work of the writes of a page: what the bin and the settings write goes in one transaction with the
 * addresses, and the purge of the cache and the log come after the commit, never after a failure.
 *
 * Runs outside the transaction of the suite: a nested rollback of Propel only marks the outer one and undoes
 * nothing. The failure is a trigger of the test database that refuses the deletion of an address, which the bin
 * asks for after it wrote the pages.
 */
final class PageWriterUnitOfWorkTest extends CmsIntegrationTestCase
{
    private const string TRIGGER = 'cms_test_refuse_address_deletion';

    protected bool $useTransaction = false;

    protected function tearDown(): void
    {
        $this->getPropelConnection()->exec('DROP TRIGGER IF EXISTS '.self::TRIGGER);

        parent::tearDown();
    }

    public function testTheBinTakesTheAddressesOutInTheSameUnitAndThePurgeComesAfterTheCommit(): void
    {
        $page = $this->createPage('Page qui part à la corbeille');
        $id = (int) $page->getId();
        $addresses = new TheliaPageAddresses();
        self::assertNotNull($addresses->current($id, $this->locale()), 'The page has an address.');
        $purger = $this->spy();
        $depth = $this->depth();

        $this->writerPurgingWith($purger)->moveToTrash((int) $page->getId());

        self::assertNotNull((new PropelPageRows())->find($id)?->deletedAt);
        self::assertNull($addresses->current($id, $this->locale()), 'The address went with the page, in the same unit.');
        self::assertNotSame([], $purger->purged);
        self::assertSame(array_fill(0, \count($purger->depths), $depth), $purger->depths, 'The purge ran once the unit was committed.');
    }

    public function testARefusedRemovalOfTheAddressesLeavesTheBranchOutOfTheBinAndPurgesNothing(): void
    {
        $parent = $this->createPage('Page parente');
        $child = $this->createPage('Page enfant', null, (int) $parent->getId());
        $addresses = new TheliaPageAddresses();
        $this->getPropelConnection()->exec('DROP TRIGGER IF EXISTS '.self::TRIGGER);
        $this->getPropelConnection()->exec(\sprintf("CREATE TRIGGER %s BEFORE DELETE ON rewriting_url FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refused by the test'", self::TRIGGER));
        $purger = $this->spy();

        try {
            $this->writerPurgingWith($purger)->moveToTrash((int) $parent->getId());
            self::fail('The removal of the addresses is refused, so the bin fails.');
        } catch (\Throwable $throwable) {
            self::assertStringContainsString('rewriting_url', $throwable->getMessage());
        }

        $rows = new PropelPageRows();
        self::assertNull($rows->find((int) $parent->getId())?->deletedAt, 'The parent stays out of the bin.');
        self::assertNull($rows->find((int) $child->getId())?->deletedAt, 'The child stays out of the bin.');
        self::assertNotNull($addresses->current((int) $parent->getId(), $this->locale()));
        self::assertNotNull($addresses->current((int) $child->getId(), $this->locale()));
        self::assertSame([], $purger->purged, 'A failed unit purges nothing.');
    }

    public function testANewPageRefusedAtItsAddressLeavesNoRowAnywhere(): void
    {
        $connection = $this->getPropelConnection();
        $count = static fn (): array => [
            (int) $connection->query('SELECT COUNT(*) FROM cms_page')->fetchColumn(),
            (int) $connection->query('SELECT COUNT(*) FROM cms_page_i18n')->fetchColumn(),
            (int) $connection->query('SELECT COUNT(*) FROM cms_page_content')->fetchColumn(),
        ];
        $before = $count();
        $connection->exec('DROP TRIGGER IF EXISTS '.self::TRIGGER);
        $connection->exec(\sprintf("CREATE TRIGGER %s BEFORE INSERT ON rewriting_url FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refused by the test'", self::TRIGGER));
        $purger = $this->spy();

        try {
            $this->writerPurgingWith($purger)->saveDraft(null, $this->locale(), new PageDraft(title: 'Page refusée'));
            self::fail('The address is refused, so the save fails.');
        } catch (\Throwable $throwable) {
            self::assertStringContainsString('rewriting_url', $throwable->getMessage());
        }

        self::assertSame($before, $count(), 'The page, its texts and its content row were written in the unit that the address broke.');
        self::assertSame([], $purger->purged);
    }

    public function testTheSettingsOfAPageArePurgedOnceTheyAreCommitted(): void
    {
        $page = $this->createPage('Page réglée');
        $purger = $this->spy();
        $depth = $this->depth();

        SavedDraft::of($this->writerPurgingWith($purger), $page, $this->locale(), new PageDraft(title: 'Page réglée autrement'));

        self::assertSame('Page réglée autrement', (new PropelPageRows())->textsIn((int) $page->getId(), $this->locale())->title);
        self::assertNotSame([], $purger->purged);
        self::assertSame(array_fill(0, \count($purger->depths), $depth), $purger->depths);
    }

    public function testThePurgeDeletesWhatWasBinnedBeforeTheRetentionWithItsStepsAndKeepsTheRest(): void
    {
        $old = $this->createPage('Page vieille corbeille');
        $recent = $this->createPage('Page corbeille récente');
        $writer = $this->writer();
        $writer->moveToTrash((int) $old->getId());
        $writer->moveToTrash((int) $recent->getId());
        $this->getPropelConnection()->prepare('UPDATE cms_page SET deleted_at = ? WHERE id = ?')->execute(['2000-01-01 00:00:00', $old->getId()]);
        $steps = new PropelContentStepRows();
        $steps->add(ContentKey::page((int) $old->getId(), $this->locale()), new StepValues('add', null, null, null, '{}', null, null));
        $steps->add(ContentKey::page((int) $recent->getId(), $this->locale()), new StepValues('add', null, null, null, '{}', null, null));

        $purged = $this->getService(TrashPurger::class)->purge();

        self::assertSame(1, $purged);
        $rows = new PropelPageRows();
        self::assertNull($rows->find((int) $old->getId()));
        self::assertNotNull($rows->find((int) $recent->getId()));
        self::assertNull($steps->latestDone(ContentKey::page((int) $old->getId(), $this->locale())), 'The steps of Undo of a purged page go with it.');
        self::assertNotNull($steps->latestDone(ContentKey::page((int) $recent->getId(), $this->locale())));
    }

    public function testAFailedPurgeKeepsTheFilesOfTheDocumentsBecauseTheyAreDeletedAfterTheCommit(): void
    {
        $page = $this->createPage('Page dont la purge échoue');
        $path = tempnam(sys_get_temp_dir(), 'cms-page-document-');
        file_put_contents($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
        $stored = $this->getService(PageDocumentWriter::class)->add((int) $page->getId(), [new UploadedFile($path, 'fiche.pdf', null, \UPLOAD_ERR_OK, test: true)])->stored[0];
        $file = TheliaLocalFiles::documents()->path($stored->file);
        $this->writer()->moveToTrash((int) $page->getId());
        $this->getPropelConnection()->prepare('UPDATE cms_page SET deleted_at = ? WHERE id = ?')->execute(['2000-01-01 00:00:00', $page->getId()]);
        $this->getPropelConnection()->exec('DROP TRIGGER IF EXISTS '.self::TRIGGER);
        $this->getPropelConnection()->exec(\sprintf("CREATE TRIGGER %s BEFORE DELETE ON cms_page FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refused by the test'", self::TRIGGER));

        try {
            $this->getService(TrashPurger::class)->purge();
            self::fail('The deletion of the page is refused, so the purge fails.');
        } catch (\Throwable) {
        }

        self::assertFileExists($file, 'The file is deleted once the rows are, never before.');
        self::assertNotNull((new PropelPageRows())->find((int) $page->getId()));

        $this->getPropelConnection()->exec('DROP TRIGGER IF EXISTS '.self::TRIGGER);
        $this->getService(TrashPurger::class)->purge();

        self::assertFileDoesNotExist($file);
        @unlink($path);
    }

    public function testTheFilesOfAPurgedPageSurviveWhenTheUnitThePurgeJoinedIsRolledBack(): void
    {
        $page = $this->createPage('Page purgée dans une unité qui échoue');
        $path = tempnam(sys_get_temp_dir(), 'cms-page-document-');
        file_put_contents($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
        $stored = $this->getService(PageDocumentWriter::class)->add((int) $page->getId(), [new UploadedFile($path, 'fiche.pdf', null, \UPLOAD_ERR_OK, test: true)])->stored[0];
        $file = TheliaLocalFiles::documents()->path($stored->file);
        $this->writer()->moveToTrash((int) $page->getId());
        $this->getPropelConnection()->prepare('UPDATE cms_page SET deleted_at = ? WHERE id = ?')->execute(['2000-01-01 00:00:00', $page->getId()]);
        $purger = $this->getService(TrashPurger::class);

        try {
            $this->getService(Transactions::class)->run(static function () use ($purger): void {
                self::assertSame(1, $purger->purge());

                throw new \RuntimeException('The unit the purge joined fails after it.');
            });
        } catch (\RuntimeException $failure) {
            self::assertSame('The unit the purge joined fails after it.', $failure->getMessage());
        }

        self::assertNotNull((new PropelPageRows())->find((int) $page->getId()), 'The rows are back.');
        self::assertFileExists($file, 'The files are deleted once the outermost unit has committed, never after a rollback.');

        $purger->purge();

        self::assertFileDoesNotExist($file);
        @unlink($path);
    }

    public function testTheVisibilityIsPurgedOnceTheOutermostUnitHasCommittedNeverBefore(): void
    {
        $page = $this->createPage('Page masquée dans une unité');
        $id = (int) $page->getId();
        $purger = $this->spy();
        $writer = $this->writerPurgingWith($purger);

        try {
            $this->getService(Transactions::class)->run(static function () use ($writer, $id): void {
                $writer->toggleVisibility($id);

                throw new \RuntimeException('The unit the toggle joined fails after it.');
            });
        } catch (\RuntimeException) {
        }

        self::assertSame(1, (new PropelPageRows())->find($id)?->visible, 'The unit is rolled back.');
        self::assertSame([], $purger->purged, 'The purge waits for the outermost unit: it did not run.');

        $writer->toggleVisibility($id);

        self::assertSame(0, (new PropelPageRows())->find($id)->visible);
        self::assertNotSame([], $purger->purged);
    }

    public function testAPageMovedUnderAnotherIsRolledBackWithItsAddressesAndPurgesNothingWhenTheUnitFails(): void
    {
        $page = $this->createPage('Page à déplacer');
        $target = $this->createPage('Page cible');
        $id = (int) $page->getId();
        $addresses = new TheliaPageAddresses();
        $address = $addresses->current($id, $this->locale());
        $purger = $this->spy();
        $writer = $this->writerPurgingWith($purger);

        try {
            $this->getService(Transactions::class)->run(static function () use ($writer, $id, $target): void {
                $writer->place($id, (int) $target->getId(), PagePlacement::Inside);

                throw new \RuntimeException('The unit the move joined fails after it.');
            });
        } catch (\RuntimeException) {
        }

        self::assertSame(0, (new PropelPageRows())->find($id)?->parent, 'The move is rolled back.');
        self::assertSame($address, $addresses->current($id, $this->locale()), 'The address too.');
        self::assertSame([], $purger->purged, 'Nothing is purged before the outermost unit commits.');

        $writer->place($id, (int) $target->getId(), PagePlacement::Inside);

        self::assertSame((int) $target->getId(), (new PropelPageRows())->find($id)->parent);
        self::assertNotSame([], $purger->purged);
    }

    public function testTheSearchEngineTextsArePurgedOnceTheOutermostUnitHasCommittedNeverBefore(): void
    {
        $page = $this->createPage('Page à référencer');
        $id = (int) $page->getId();
        $locale = $this->locale();
        $purger = $this->spy();
        $writer = $this->writerPurgingWith($purger);

        try {
            $this->getService(Transactions::class)->run(static function () use ($writer, $id, $locale): void {
                self::assertSame(['meta_title'], $writer->saveSeo($id, $locale, ['meta_title' => 'Un titre pour les moteurs']));

                throw new \RuntimeException('The unit the save joined fails after it.');
            });
        } catch (\RuntimeException) {
        }

        self::assertSame([], $purger->purged, 'The purge waits for the outermost unit: it did not run.');
        self::assertSame(0, $this->logEntriesAbout($id, 'written in'), 'Nor did the log.');

        self::assertSame(['meta_title'], $writer->saveSeo($id, $locale, ['meta_title' => 'Un titre pour les moteurs']));

        self::assertNotSame([], $purger->purged);
        self::assertSame(1, $this->logEntriesAbout($id, 'written in'));
    }

    public function testARestoredPageIsPurgedAndLoggedOnceTheOutermostUnitHasCommittedNeverBefore(): void
    {
        $page = $this->createPage('Page à restaurer dans une unité');
        $id = (int) $page->getId();
        $locale = $this->locale();
        $this->writer()->moveToTrash($id);
        $purger = $this->spy();
        $writer = $this->writerPurgingWith($purger);

        try {
            $this->getService(Transactions::class)->run(static function () use ($writer, $id, $locale): void {
                $writer->restore($id, $locale);

                throw new \RuntimeException('The unit the restore joined fails after it.');
            });
        } catch (\RuntimeException) {
        }

        self::assertNotNull((new PropelPageRows())->find($id)?->deletedAt, 'The unit is rolled back: the page is still in the bin.');
        self::assertSame([], $purger->purged, 'The purge waits for the outermost unit: it did not run.');
        self::assertSame(0, $this->logEntriesAbout($id, 'restored from the bin'), 'Nor did the log.');

        $writer->restore($id, $locale);

        self::assertNull((new PropelPageRows())->find($id)->deletedAt);
        self::assertNotSame([], $purger->purged);
        self::assertSame(1, $this->logEntriesAbout($id, 'restored from the bin'));
    }

    public function testTheMarkOfAnAiIsTakenOffAndLoggedAndOnlyALivePageIsPurged(): void
    {
        $provenance = '{"ai_generated":true,"usage":"theliacms.page_generation","model":"fake-model","generated_at":"2026-11-19T10:00:00+00:00","log_id":1}';
        $draft = (int) $this->createPage('Page marquée en brouillon', published: false)->getId();
        $live = (int) $this->createPage('Page marquée en ligne', published: false)->getId();
        $purger = $this->spy();
        $writer = $this->writerPurgingWith($purger);

        foreach ([$draft, $live] as $id) {
            $writer->saveContent($id, $this->locale(), Document::richText('<h2>Marquée</h2><p>Un texte.</p>'), $provenance);
        }

        $writer->publish($live, $this->locale());
        $purgedBefore = $purger->purged;

        self::assertTrue($writer->removeProvenance($draft, $this->locale()));
        self::assertSame($purgedBefore, $purger->purged, 'A mark taken off a draft changes nothing a visitor sees.');
        self::assertSame(1, $this->logEntriesAbout($draft, 'AI mark removed'));

        self::assertTrue($writer->removeProvenance($live, $this->locale()));
        self::assertNotSame($purgedBefore, $purger->purged, 'A mark taken off a live page changes what is served.');
        self::assertSame(1, $this->logEntriesAbout($live, 'AI mark removed'));
    }

    public function testTheHomePageIsLoggedOnceItIsSet(): void
    {
        $page = $this->createPage('Nouvelle page d\'accueil');
        $id = (int) $page->getId();

        $this->writerPurgingWith($this->spy())->setAsHome($id);

        self::assertSame(1, $this->logEntriesAbout($id, 'set as the home page'));
    }

    private function logEntriesAbout(int $pageId, string $messagePart): int
    {
        $count = 0;

        foreach (AdminLogQuery::create()->filterByResource(CmsResources::PAGE)->filterByResourceId($pageId)->find() as $entry) {
            if (str_contains((string) $entry->getMessage(), $messagePart)) {
                ++$count;
            }
        }

        return $count;
    }

    private function depth(): int
    {
        $connection = Propel::getConnection('TheliaMain');

        return $connection instanceof ConnectionWrapper ? $connection->getNestedTransactionCount() : -1;
    }

    /**
     * @return CachePurgerInterface&object{purged: list<string>, depths: list<int>}
     */
    private function spy(): CachePurgerInterface
    {
        return new class implements CachePurgerInterface {
            /** @var list<string> */
            public array $purged = [];

            /** @var list<int> transaction depth of the connection at each call */
            public array $depths = [];

            public function purge(array $tags): void
            {
                $connection = Propel::getConnection('TheliaMain');
                $this->depths[] = $connection instanceof ConnectionWrapper ? $connection->getNestedTransactionCount() : -1;
                array_push($this->purged, ...$tags);
            }
        };
    }
}

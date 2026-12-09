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

namespace TheliaCMS\Tests\Integration\Kind;

use OpenStudio\CmsBundle\Page\Kind\KindContents;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Storage\Transactions;
use OpenStudio\CmsBundle\Tests\Support\GuideKind;
use OpenStudio\CmsBundle\Zone\HeaderZone;
use Propel\Runtime\Connection\ConnectionWrapper;
use Propel\Runtime\Propel;
use Symfony\Component\HttpFoundation\RequestStack;
use Thelia\Core\HttpFoundation\Request;
use Thelia\Model\AdminLogQuery;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Support\DepthRecordingPurger;

/**
 * Each gesture of the kinds is one unit of work, and the purge of the cache waits for its end (lot J2b2). Played
 * outside the transaction of the suite: a nested rollback of Propel only marks the outer one. What was made is deleted
 * afterwards.
 */
final class KindContentsUnitOfWorkTest extends CmsIntegrationTestCase
{
    use DeclaresTestKinds;

    private const string TRIGGER = 'cms_test_refuse_kind_text';

    protected bool $useTransaction = false;

    private int $lastPageBefore = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->declareTestKinds();
        $this->lastPageBefore = (int) $this->getPropelConnection()->query('SELECT COALESCE(MAX(id), 0) FROM cms_page')->fetchColumn();
    }

    protected function tearDown(): void
    {
        $this->getPropelConnection()->exec('DROP TRIGGER IF EXISTS '.self::TRIGGER);
        $this->getPropelConnection()->exec(\sprintf('DELETE FROM cms_page WHERE id > %d', $this->lastPageBefore));

        parent::tearDown();
    }

    public function testTheGesturesPurgeTheCacheOnceTheUnitIsCommitted(): void
    {
        $spy = new DepthRecordingPurger();
        $depth = $this->depth();
        $contents = $this->purgingWith(KindContents::class, $spy);

        $created = $contents->create('test_guide', [$this->locale() => 'Guide du jour']);
        $contents->moveToBin('test_guide', $created->id);
        $contents->restore('test_guide', $created->id);

        self::assertSame([GuideKind::tagOf($created->id), GuideKind::tagOf($created->id)], $spy->purged, 'One purge for the bin, one for the restore.');
        self::assertSame(array_fill(0, 2, $depth), $spy->depths, 'Each ran once the unit was committed.');
        self::assertNull($this->getService(PageRows::class)->find($created->id)?->deletedAt);
    }

    public function testTheBinAndTheRestoreInsideAnOuterUnitThatFailsChangeNothingAndPurgeNothing(): void
    {
        $contents = $this->getService(KindContents::class);
        $id = $contents->create('test_guide', [$this->locale() => 'Guide en sursis'])->id;
        $spy = new DepthRecordingPurger();
        $guarded = $this->purgingWith(KindContents::class, $spy);

        try {
            $this->getService(Transactions::class)->run(static function () use ($guarded, $id): void {
                $guarded->moveToBin('test_guide', $id);

                throw new \RuntimeException('the outer unit fails');
            });
        } catch (\RuntimeException) {
            self::addToAssertionCount(1);
        }

        self::assertNull($this->getService(PageRows::class)->find($id)?->deletedAt, 'The bin was rolled back with the unit it joined.');
        self::assertSame([], $spy->purged, 'Nothing reached the cache.');

        $guarded->moveToBin('test_guide', $id);
        $spy->purged = [];

        try {
            $this->getService(Transactions::class)->run(static function () use ($guarded, $id): void {
                $guarded->restore('test_guide', $id);

                throw new \RuntimeException('the outer unit fails');
            });
        } catch (\RuntimeException) {
            self::addToAssertionCount(1);
        }

        self::assertNotNull($this->getService(PageRows::class)->find($id)?->deletedAt, 'The restore was rolled back.');
        self::assertSame([], $spy->purged);
    }

    public function testTheHeaderZoneMadeInTwoLanguagesIsMadeWhollyOrNotAtAll(): void
    {
        $this->getPropelConnection()->exec(\sprintf(
            "CREATE TRIGGER %s BEFORE INSERT ON cms_page_i18n FOR EACH ROW BEGIN IF NEW.title = 'Header zone' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refused by the test'; END IF; END",
            self::TRIGGER,
        ));
        $zones = (int) $this->getPropelConnection()->query('SELECT COUNT(*) FROM cms_page WHERE model = 2 AND content_kind = \'header\'')->fetchColumn();

        try {
            $this->getService(HeaderZone::class)->ensure();
            self::fail('The title in English is refused, so the zone is not made.');
        } catch (\Throwable $throwable) {
            self::assertStringContainsString('refused by the test', $throwable->getMessage().$throwable->getPrevious()?->getMessage());
        }

        self::assertSame($zones, (int) $this->getPropelConnection()->query('SELECT COUNT(*) FROM cms_page WHERE model = 2 AND content_kind = \'header\'')->fetchColumn(), 'No half of a zone.');
        self::assertSame(0, (int) $this->getPropelConnection()->query(\sprintf('SELECT COUNT(*) FROM cms_page_i18n WHERE id > %d', $this->lastPageBefore))->fetchColumn());
    }

    public function testTheLogComesAtTheOutermostCommitAndNeverForAUnitThatFails(): void
    {
        $this->getService(RequestStack::class)->push(Request::create('/admin/cms/pages'));
        AdminLogQuery::create()->filterByResource(CmsResources::PAGE)->delete();
        $contents = $this->getService(KindContents::class);
        $page = $this->createPage('Page à adopter', published: false);
        $logged = static fn (string $start): int => AdminLogQuery::create()->filterByResource(CmsResources::PAGE)->filterByMessage($start.'%', \Propel\Runtime\ActiveQuery\Criteria::LIKE)->count();
        $seen = [];

        $id = $this->getService(Transactions::class)->run(function () use ($contents, $page, $logged, &$seen): int {
            $id = $contents->create('test_guide', [$this->locale() => 'Guide du journal'])->id;
            $contents->moveToBin('test_guide', $id);
            $contents->restore('test_guide', $id);
            $contents->adopt((int) $page->getId(), 'test_guide');
            $seen = [$logged('Test guide created'), $logged('Test guide moved'), $logged('Test guide restored'), $logged('CMS page #'.$page->getId().' adopted')];

            return $id;
        });

        self::assertSame([0, 0, 0, 0], $seen, 'Inside the outer unit, nothing is logged yet.');
        self::assertSame([1, 1, 1, 1], [$logged('Test guide created'), $logged('Test guide moved'), $logged('Test guide restored'), $logged('CMS page #'.$page->getId().' adopted')], 'At its commit, each gesture is.');

        AdminLogQuery::create()->filterByResource(CmsResources::PAGE)->delete();

        try {
            $this->getService(Transactions::class)->run(static function () use ($contents, $id): void {
                $contents->moveToBin('test_guide', $id);

                throw new \RuntimeException('the outer unit fails');
            });
        } catch (\RuntimeException) {
            self::addToAssertionCount(1);
        }

        self::assertSame(0, $logged('Test guide moved'), 'A unit that fails logs nothing.');
    }

    public function testACreationThatFailsOnItsSecondLanguageLeavesNoPageNorText(): void
    {
        $this->getPropelConnection()->exec(\sprintf(
            "CREATE TRIGGER %s BEFORE INSERT ON cms_page_i18n FOR EACH ROW BEGIN IF NEW.title = 'Refusedtitle' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refused by the test'; END IF; END",
            self::TRIGGER,
        ));

        try {
            $this->getService(KindContents::class)->create('test_guide', ['fr_FR' => 'Guide accepté', 'en_US' => 'Refusedtitle']);
            self::fail('The text of the second language is refused, so the creation fails.');
        } catch (\Throwable $throwable) {
            self::assertStringContainsString('refused by the test', $throwable->getMessage().$throwable->getPrevious()?->getMessage());
        }

        self::assertSame(0, (int) $this->getPropelConnection()->query(\sprintf('SELECT COUNT(*) FROM cms_page WHERE id > %d', $this->lastPageBefore))->fetchColumn(), 'The page went back with its first text.');
        self::assertSame(0, (int) $this->getPropelConnection()->query(\sprintf('SELECT COUNT(*) FROM cms_page_i18n WHERE id > %d', $this->lastPageBefore))->fetchColumn());
    }

    private function depth(): int
    {
        $connection = Propel::getConnection('TheliaMain');

        return $connection instanceof ConnectionWrapper ? $connection->getNestedTransactionCount() : -1;
    }
}

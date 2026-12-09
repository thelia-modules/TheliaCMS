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
use OpenStudio\CmsBundle\Http\CachePurgerInterface;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Storage\Transactions;
use Propel\Runtime\Connection\ConnectionWrapper;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Thelia\Domain\Webhook\WebhookStatus;
use Thelia\Model\AdminLogQuery;
use Thelia\Model\WebhookSubscription;
use Thelia\Model\WebhookSubscriptionQuery;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Model\CmsPageRevisionQuery;
use TheliaCMS\Model\CmsPageSearchQuery;
use TheliaCMS\Page\PropelPageContentRows;
use TheliaCMS\Page\PropelPageSearchRows;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The publication of a page is the heaviest unit of work of the module: the content row, the row of the search, the
 * revision and the address of the language commit together or not at all, and the cache, the log and the webhook come
 * after the outermost commit (lot J2b1). Played outside the transaction of the suite, so that a commit is one.
 */
final class PageContentUnitOfWorkTest extends CmsIntegrationTestCase
{
    use ClockSensitiveTrait;

    private const string TRIGGER = 'cms_test_refuse_content_write';

    protected bool $useTransaction = false;

    /** @var list<int> */
    private array $pages = [];

    /** @var list<string> */
    private array $webhooks = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->webhooks = [];
        WebhookSubscriptionQuery::create()->deleteAll($this->getPropelConnection());
        static::getContainer()->set('thelia.webhook.http_client', new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $body = json_decode((string) $options['body'], true, 512, \JSON_THROW_ON_ERROR);
            $this->webhooks[] = (string) $body['type'];

            return new MockResponse('ok', ['http_code' => 200]);
        }));
        (new WebhookSubscription())
            ->setTitle('Unit of work')
            ->setUrl('https://hooks.example.com/in')
            ->setSecret('whsec_unit')
            ->setEvents(json_encode(['cms_page.published', 'cms_page.unpublished'], \JSON_THROW_ON_ERROR))
            ->setPayloadMode(WebhookStatus::PAYLOAD_FULL)
            ->setStatus(WebhookStatus::SUBSCRIPTION_ACTIVE)
            ->save($this->getPropelConnection());
    }

    protected function tearDown(): void
    {
        foreach (['cms_page_revision', 'cms_page_search'] as $table) {
            $this->getPropelConnection()->exec('DROP TRIGGER IF EXISTS '.self::TRIGGER.'_'.$table);
        }

        WebhookSubscriptionQuery::create()->deleteAll($this->getPropelConnection());

        if ([] !== $this->pages) {
            $this->getPropelConnection()->prepare('DELETE FROM rewriting_url WHERE view = ? AND view_id IN ('.implode(',', $this->pages).')')->execute(['cms-page']);
            CmsPageQuery::create()->filterById($this->pages)->delete();
        }

        $this->pages = [];

        parent::tearDown();
    }

    public function testAFailureAfterTheContentRowAndTheSearchRowRollsBothBack(): void
    {
        $spy = $this->spy();
        $page = $this->aDraftPage('Late failure');
        $this->refuseInsertsInto('cms_page_revision');

        try {
            $this->writerPurgingWith($spy)->publish((int) $page->getId(), $this->locale());
            self::fail('The revision is refused, so the publication fails.');
        } catch (\Throwable $throwable) {
            self::assertStringContainsString('refused by the test', $throwable->getMessage().$throwable->getPrevious()?->getMessage());
        }

        $id = (int) $page->getId();
        $content = (new PropelPageContentRows())->find($id, $this->locale());

        self::assertNotNull($content?->draftDocument, 'The draft is there.');
        self::assertNull($content->publishedAt, 'The content row went back to unpublished.');
        self::assertNull($content->publishedHtml);
        self::assertSame(0, CmsPageSearchQuery::create()->filterByPageId($id)->count(), 'No row of the search was left.');
        self::assertSame(0, CmsPageRevisionQuery::create()->filterByPageId($id)->count());
        self::assertSame([], $spy->purged, 'Nothing reaches the cache.');
        self::assertSame([], $this->webhooks, 'No webhook is sent for a publication that failed.');
    }

    public function testAFailureOfTheSearchRowTakesTheContentRowBack(): void
    {
        $page = $this->aDraftPage('Refused search');
        $this->refuseInsertsInto('cms_page_search');

        try {
            $this->writer()->publish((int) $page->getId(), $this->locale());
            self::fail('The search row is refused, so the publication fails.');
        } catch (\Throwable $throwable) {
            self::assertStringContainsString('refused by the test', $throwable->getMessage().$throwable->getPrevious()?->getMessage());
        }

        $content = (new PropelPageContentRows())->find((int) $page->getId(), $this->locale());

        self::assertNull($content?->publishedAt);
        self::assertNull($content->publishedHtml);
        self::assertSame(0, CmsPageRevisionQuery::create()->filterByPageId((int) $page->getId())->count());
    }

    public function testThePurgeTheLogAndTheWebhookWaitForTheOutermostCommit(): void
    {
        $spy = $this->spy();
        $page = $this->aDraftPage('Outer unit');
        $writer = $this->writerPurgingWith($spy);
        $depth = $this->depth();

        try {
            $this->getService(Transactions::class)->run(function () use ($writer, $page, $spy): void {
                $writer->publish((int) $page->getId(), $this->locale());

                self::assertSame([], $spy->purged, 'The unit that joined has not committed: nothing is purged yet.');
                self::assertSame([], $this->webhooks, 'Nor is the webhook sent.');

                throw new \RuntimeException('The outer unit fails after the publication.');
            });
        } catch (\RuntimeException $failure) {
            self::assertSame('The outer unit fails after the publication.', $failure->getMessage());
        }

        self::assertNull((new PropelPageContentRows())->find((int) $page->getId(), $this->locale())?->publishedAt, 'The publication went back with its unit.');
        self::assertSame([], $spy->purged);
        self::assertSame([], $this->webhooks);

        $this->getService(Transactions::class)->run(function () use ($writer, $page, $spy): void {
            $writer->publish((int) $page->getId(), $this->locale());

            self::assertSame([], $spy->purged);
            self::assertSame([], $this->webhooks);
        });

        self::assertSame(['cms_page.published'], $this->webhooks, 'Sent once the unit has committed.');
        self::assertNotSame([], $spy->purged);
        self::assertSame(array_fill(0, \count($spy->depths), $depth), $spy->depths, 'Purged once the connection is back at its depth.');
        self::assertNotNull((new PropelPageContentRows())->find((int) $page->getId(), $this->locale())?->publishedAt);

        $this->webhooks = [];
        $this->getService(Transactions::class)->run(function () use ($writer, $page): void {
            $writer->unpublish((int) $page->getId(), $this->locale());

            self::assertSame([], $this->webhooks);
        });

        self::assertSame(['cms_page.unpublished'], $this->webhooks);
    }

    public function testTheLogOfASaveWaitsForTheOutermostCommit(): void
    {
        $page = $this->aDraftPage('Journal différé');
        $id = (int) $page->getId();
        $start = \sprintf('CMS page #%d content edited', $id);
        $before = \count($this->logEntriesStartingWith($start));

        $this->getService(Transactions::class)->run(function () use ($page, $start, $before): void {
            $this->writer()->saveContent((int) $page->getId(), $this->locale(), Document::richText('<h2>Journal</h2><p>Nouveau brouillon.</p>'));

            self::assertCount($before, $this->logEntriesStartingWith($start), 'The unit that joined has not committed: nothing is logged yet.');
        });

        self::assertCount($before + 1, $this->logEntriesStartingWith($start), 'Logged once the unit has committed.');

        try {
            $this->getService(Transactions::class)->run(function () use ($page): void {
                $this->writer()->saveContent((int) $page->getId(), $this->locale(), Document::richText('<h2>Journal</h2><p>Brouillon annulé.</p>'));

                throw new \RuntimeException('The unit fails after the save.');
            });
        } catch (\RuntimeException) {
        }

        self::assertCount($before + 1, $this->logEntriesStartingWith($start), 'A save rolled back is not logged.');
        self::assertStringNotContainsString('annulé', (string) (new PropelPageContentRows())->find($id, $this->locale())?->draftDocument);
    }

    public function testUnpublishingKeepsTheRowOfTheSearchAndPublishingAgainReplacesIt(): void
    {
        $page = $this->aDraftPage('Kept in the index', '<h2>Kept</h2><p>Unmotclefix une fois.</p>');
        $id = (int) $page->getId();
        $this->writer()->publish((int) $page->getId(), $this->locale());

        self::assertStringContainsStringIgnoringCase('unmotclefix', (string) (new PropelPageSearchRows())->textOf($id, $this->locale()));
        self::assertSame(1, (new PropelPageSearchRows())->search('+unmotclefix', $this->locale(), new \DateTimeImmutable(), 10, 0)->total);

        $this->writer()->unpublish((int) $page->getId(), $this->locale());

        self::assertStringContainsStringIgnoringCase('unmotclefix', (string) (new PropelPageSearchRows())->textOf($id, $this->locale()), 'The row stays.');
        self::assertSame(0, (new PropelPageSearchRows())->search('+unmotclefix', $this->locale(), new \DateTimeImmutable(), 10, 0)->total, 'A page that is not published is not found.');

        $this->writer()->saveContent((int) $page->getId(), $this->locale(), Document::richText('<h2>Kept</h2><p>Autremotix désormais.</p>'));
        $this->writer()->publish((int) $page->getId(), $this->locale());

        self::assertSame(1, CmsPageSearchQuery::create()->filterByPageId($id)->count(), 'One row per page and language.');
        self::assertStringContainsStringIgnoringCase('autremotix', (string) (new PropelPageSearchRows())->textOf($id, $this->locale()));
        self::assertStringNotContainsStringIgnoringCase('unmotclefix', (string) (new PropelPageSearchRows())->textOf($id, $this->locale()));
        self::assertStringStartsWith('Kept in the index ', (string) (new PropelPageSearchRows())->textOf($id, $this->locale()), 'The title of the page leads the text.');
    }

    public function testAPageIsModifiedSincePublicationOnlyByAnEditAfterIt(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $page = $this->aDraftPage('Dated');
        $id = (int) $page->getId();
        self::mockTime('2026-06-01 11:00:00');

        $this->writer()->publish((int) $page->getId(), $this->locale());

        $content = (new PropelPageContentRows())->find($id, $this->locale());
        self::assertSame('2026-06-01 11:00:00', $content?->publishedAt?->format('Y-m-d H:i:s'));
        self::assertEquals($content->publishedAt, $content->updatedAt, 'One reading of the clock for both: not modified since the publication.');

        self::mockTime('2026-06-01 12:00:00');
        $this->getPropelConnection()->prepare('UPDATE cms_page_content SET published_html = ? WHERE page_id = ?')->execute(['<p>old rendering</p>', $id]);
        $this->writer()->renderPublishedAgain((int) $page->getId(), $this->locale());

        $content = (new PropelPageContentRows())->find($id, $this->locale());
        self::assertNotSame('<p>old rendering</p>', $content?->publishedHtml, 'The rendering was written again.');
        self::assertEquals($content->publishedAt, $content->updatedAt, 'A rendering done again is not an edit.');

        self::mockTime('2026-06-01 13:00:00');
        $this->writer()->saveContent((int) $page->getId(), $this->locale(), Document::richText('<h2>Dated</h2><p>Edited.</p>'));

        $content = (new PropelPageContentRows())->find($id, $this->locale());
        self::assertSame('2026-06-01 13:00:00', $content?->updatedAt?->format('Y-m-d H:i:s'));
        self::assertSame('2026-06-01 11:00:00', $content->publishedAt?->format('Y-m-d H:i:s'));
    }

    /**
     * @return list<array{string, int}> action and resource id of the entries of the pages whose message starts so
     */
    private function logEntriesStartingWith(string $start): array
    {
        $entries = [];

        foreach (AdminLogQuery::create()->filterByResource(CmsResources::PAGE)->orderById()->find() as $entry) {
            if (str_starts_with((string) $entry->getMessage(), $start)) {
                $entries[] = [(string) $entry->getAction(), (int) $entry->getResourceId()];
            }
        }

        return $entries;
    }

    private function aDraftPage(string $title, ?string $html = null): \TheliaCMS\Model\CmsPage
    {
        $page = $this->createPage($title, published: false, html: $html);
        $this->pages[] = (int) $page->getId();

        return $page;
    }

    private function refuseInsertsInto(string $table): void
    {
        $this->getPropelConnection()->exec(\sprintf("CREATE TRIGGER %s_%s BEFORE INSERT ON %s FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refused by the test'", self::TRIGGER, $table, $table));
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

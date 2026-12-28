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

use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Tests\Contract\ImportExport\SiteTransferScreenContract;
use Propel\Runtime\Propel;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Thelia\Core\Event\Maintenance\MaintenancePurgeEvent;
use Thelia\Core\Event\TheliaEvents;
use Thelia\Core\Security\AccessManager;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * The import / export screen in the back office of Thelia. Outside the transaction of the suite, as ImportSimulationTest:
 * what the test wrote is deleted afterwards, its administrators included.
 */
final class SiteTransferScreenTest extends AdminScreenTestCase
{
    use SiteTransferScreenContract;
    use TransfersATheliaSite;

    private const array TABLES = ['cms_page', 'admin_log', 'admin', 'profile', 'resource'];

    protected bool $useTransaction = false;

    /** @var array<string, int> */
    private array $last = [];

    protected function setUp(): void
    {
        // Before the administrator the parent creates.
        self::bootKernel();
        $connection = Propel::getConnection('TheliaMain');

        foreach (self::TABLES as $table) {
            $this->last[$table] = (int) $connection->query('SELECT COALESCE(MAX(id), 0) FROM '.$table)->fetchColumn();
        }

        self::ensureKernelShutdown();

        parent::setUp();
    }

    protected function tearDown(): void
    {
        $this->writeOnTheSite(\sprintf("DELETE FROM rewriting_url WHERE view = 'cmspage' AND view_id > %d", $this->last['cms_page']));

        foreach ($this->last as $table => $id) {
            $this->writeOnTheSite(\sprintf('DELETE FROM %s WHERE id > %d', $table, $id));
        }

        $this->forgetWhatIsInMemory();

        parent::tearDown();
    }

    public function testTheMaintenanceOfTheShopDropsTheFilesNobodyCameBackFor(): void
    {
        $this->check($this->jsonFile(['pages' => []]));

        foreach ($this->waitingFiles() as $path) {
            touch($path, time() - 3601);
        }

        foreach ([[true, 2], [false, 0]] as [$dryRun, $left]) {
            $event = new MaintenancePurgeEvent($dryRun);
            $this->getService(EventDispatcherInterface::class)->dispatch($event, TheliaEvents::MAINTENANCE_PURGE);
            self::assertCount(1, array_filter($event->getResults(), static fn (string $line): bool => str_contains($line, 'import or an export') && str_contains($line, '2')));
            self::assertCount($left, $this->waitingFiles());
        }
    }

    protected function openScreen(string $url): Crawler
    {
        return $this->screen($url);
    }

    protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int
    {
        return $this->send($method, $url, $parameters, [] === $server ? self::SAME_SITE : $server);
    }

    protected function sendFiles(string $url, array $parameters, array $files): int
    {
        $this->client->request('POST', $url, $parameters, $files, self::SAME_SITE);

        return $this->client->getResponse()->getStatusCode();
    }

    protected function followTheRedirect(): Crawler
    {
        return $this->client->followRedirect();
    }

    protected function lastLocation(): string
    {
        return $this->lastHeader('Location');
    }

    protected function lastHeader(string $name): string
    {
        return (string) $this->client->getResponse()->headers->get($name);
    }

    protected function lastBody(): string
    {
        return (string) $this->client->getInternalResponse()->getContent();
    }

    protected function signInWithRights(array $rights): void
    {
        $grants = array_map(static fn (array $levels): array => array_map(static fn (AccessLevel $level): string => match ($level) {
            AccessLevel::View => AccessManager::VIEW,
            AccessLevel::Create => AccessManager::CREATE,
            AccessLevel::Update => AccessManager::UPDATE,
            AccessLevel::Delete => AccessManager::DELETE,
        }, $levels), $rights);

        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin($grants));
    }

    protected function readInFrench(): void
    {
        $this->screen('/admin/cms/transfer?lang=fr_FR');
    }

    protected function beginActivityLog(): void
    {
        $this->writeOnTheSite('DELETE FROM admin_log WHERE id > '.$this->last['admin_log']);
    }

    protected function activityLogged(): array
    {
        return $this->rowsOfTheSite('SELECT action, message, resource FROM admin_log WHERE id > '.$this->last['admin_log'].' ORDER BY id');
    }

    protected function transferDirectory(): string
    {
        return THELIA_ROOT.'var/theliacms/transfers';
    }
}

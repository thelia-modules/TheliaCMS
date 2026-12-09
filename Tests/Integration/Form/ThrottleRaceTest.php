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

namespace TheliaCMS\Tests\Integration\Form;

use OpenStudio\CmsBundle\Form\ThrottleScope;
use Propel\Runtime\Connection\ConnectionManagerSingle;
use Propel\Runtime\Propel;
use Propel\Runtime\ServiceContainer\StandardServiceContainer;
use TheliaCMS\Form\PropelThrottleCounter;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * Twenty hits on one fresh counter at the same instant, from twenty processes each on its own connection:
 * the count every one of them gets back is its own, so no two pass the limit on the same count. A read
 * followed by a write gives most of them the same count; only real processes show it. Where `SenderBurstTest`
 * proves what gets through the limit, this proves the count itself, one by one. Runs outside a transaction,
 * which would hide the rows of one connection from the others, and cleans up by hand.
 */
final class ThrottleRaceTest extends CmsIntegrationTestCase
{
    private const int PROCESSES = 20;

    private const string SUBJECT = 'race-subject';

    protected bool $useTransaction = false;

    private string $results = '';

    protected function setUp(): void
    {
        parent::setUp();

        if (!\function_exists('pcntl_fork') || !\function_exists('posix_kill')) {
            self::markTestSkipped('Needs pcntl and posix to hit from several processes at once.');
        }

        $this->forgetTheCounter();
        $this->results = sys_get_temp_dir().'/cms-throttle-race-'.bin2hex(random_bytes(6));
        mkdir($this->results);
    }

    protected function tearDown(): void
    {
        $this->forgetTheCounter();

        // A test skipped in setUp() made no directory (the empty path would glob the root).
        if ('' !== $this->results) {
            foreach (glob($this->results.'/*') ?: [] as $file) {
                unlink($file);
            }

            if (is_dir($this->results)) {
                rmdir($this->results);
            }
        }

        parent::tearDown();
    }

    public function testTwentyConcurrentHitsEachGetTheirOwnCount(): void
    {
        $configuration = $this->connectionConfiguration();
        // Every process waits for the same instant, so the hits reach the database together.
        $start = microtime(true) + 1.0;
        $children = [];

        for ($process = 0; $process < self::PROCESSES; ++$process) {
            $pid = pcntl_fork();
            self::assertNotSame(-1, $pid, 'Could not fork.');

            if (0 === $pid) {
                $this->hitFromAChild($configuration, $start, $process);
            }

            $children[] = $pid;
        }

        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
        }

        $answers = array_map(static fn (string $file): string => (string) file_get_contents($file), glob($this->results.'/*') ?: []);

        self::assertCount(self::PROCESSES, $answers, 'A process died before answering: '.implode(', ', $answers));
        $counts = array_map(intval(...), $answers);
        sort($counts);
        self::assertSame(range(1, self::PROCESSES), $counts, 'Two hits read the same count: '.implode(',', $answers));
    }

    /**
     * Runs in the forked process and never returns: it opens its own connection, keeps the inherited one
     * referenced (dropped, its destructor would close the socket the parent uses) and ends with SIGKILL.
     *
     * @param array<string, mixed> $configuration
     */
    private function hitFromAChild(array $configuration, float $start, int $process): never
    {
        $inherited = Propel::getServiceContainer()->getWriteConnection('TheliaMain');

        try {
            $container = Propel::getServiceContainer();
            self::assertInstanceOf(StandardServiceContainer::class, $container);
            $manager = new ConnectionManagerSingle('TheliaMain');
            $manager->setConfiguration($configuration);
            $container->setConnectionManager($manager);

            $counter = new PropelThrottleCounter();
            time_nanosleep(0, max(0, (int) (($start - microtime(true)) * 1e9)));

            $answer = (string) $counter->hit(ThrottleScope::Sender, self::SUBJECT, new \DateTimeImmutable('2026-06-01 10:00:00'), 3600);
        } catch (\Throwable $throwable) {
            $answer = $throwable::class.': '.$throwable->getMessage();
        }

        file_put_contents($this->results.'/'.$process, $answer);

        posix_kill(getmypid(), \SIGKILL);

        exit(1);
    }

    /**
     * @return array<string, mixed>
     */
    private function connectionConfiguration(): array
    {
        $manager = Propel::getServiceContainer()->getConnectionManager('TheliaMain');
        $configuration = $manager instanceof ConnectionManagerSingle ? $manager->getConfiguration() : [];

        if ([] === $configuration) {
            self::markTestSkipped('The connection of the suite was not built from a configuration a child could reuse.');
        }

        return $configuration;
    }

    private function forgetTheCounter(): void
    {
        $this->getPropelConnection()->exec("DELETE FROM cms_form_throttle WHERE scope = 'sender' AND subject = '".self::SUBJECT."'");
    }
}

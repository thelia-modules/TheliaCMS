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

namespace TheliaCMS\Tests\Integration\Module;

use Propel\Runtime\Connection\ConnectionInterface;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\TheliaCMS;

/**
 * Updating to 3.1.0 gives the ledger the two columns of the thread of a page
 * (ADR 23), as a new install has them: `reply`, a nullable TEXT right after
 * `running_claim`, then `changed_sections`, a nullable LONGTEXT. The rows
 * written before keep every value and have neither.
 *
 * Where `running_claim` stands depends on the site: before the dates on a new
 * install, after them on a site updated to 2.42.3 (and in the test database
 * once GenerationClaimTest has run). The case reads it, never a number, and
 * puts it before the dates first: a forgotten AFTER would leave a column
 * after the dates and be seen.
 *
 * An ALTER TABLE commits on its own: no transaction, and tearDown() cleans by
 * hand and puts the columns back.
 *
 * Sabotage: empty 3.1.0.sql, or drop one of its AFTER.
 */
final class ThreadColumnsMigrationTest extends CmsIntegrationTestCase
{
    protected bool $useTransaction = false;

    private const int SEEDED_PAGE = 987654321;

    private int $lastRowBefore = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lastRowBefore = $this->scalar('SELECT COALESCE(MAX(id), 0) FROM cms_page_generation');
    }

    protected function tearDown(): void
    {
        $this->getPropelConnection()->exec('DELETE FROM cms_page_generation WHERE id > '.$this->lastRowBefore);
        // Put back what a case took away (nothing to do when the columns are there).
        $this->migrate();

        parent::tearDown();
    }

    public function testTheUpdateAddsTheReplyAndTheChangedSectionsRightAfterTheHold(): void
    {
        $this->getPropelConnection()->exec('ALTER TABLE cms_page_generation MODIFY COLUMN running_claim TINYINT NULL AFTER created_by');
        $this->getPropelConnection()->exec('ALTER TABLE cms_page_generation DROP COLUMN changed_sections, DROP COLUMN reply');
        $this->getPropelConnection()->exec(\sprintf("INSERT INTO cms_page_generation (target_type, target_id, locale, kind, status, document, created_at, updated_at) VALUES ('page', %d, 'fr_FR', 'brief', 'done', '{\"sections\":[]}', NOW(), NOW())", self::SEEDED_PAGE));
        $seeded = (int) $this->getPropelConnection()->lastInsertId();

        $this->migrate();

        self::assertSame(['text', 'YES', $this->positionOf('running_claim') + 1], $this->column('reply'));
        self::assertSame(['longtext', 'YES', $this->positionOf('running_claim') + 2], $this->column('changed_sections'));
        self::assertSame(
            ['{"sections":[]}', null, null],
            $this->getPropelConnection()->query('SELECT document, reply, changed_sections FROM cms_page_generation WHERE id = '.$seeded)->fetch(\PDO::FETCH_NUM),
            'A row written before keeps its values and has neither.',
        );
    }

    public function testASecondPlayChangesNothing(): void
    {
        $before = $this->createTable();

        $this->migrate();

        self::assertSame($before, $this->createTable());
    }

    /**
     * @return array{string, string, int}|null type, nullable, position; null when the column is absent
     */
    private function column(string $name): ?array
    {
        $row = $this->getPropelConnection()->query("SELECT COLUMN_TYPE, IS_NULLABLE, ORDINAL_POSITION FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'cms_page_generation' AND column_name = '".$name."'")->fetch(\PDO::FETCH_NUM);

        return false === $row ? null : [(string) $row[0], (string) $row[1], (int) $row[2]];
    }

    private function positionOf(string $column): int
    {
        return $this->scalar("SELECT ORDINAL_POSITION FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'cms_page_generation' AND column_name = '".$column."'");
    }

    private function createTable(): string
    {
        $create = (string) $this->getPropelConnection()->query('SHOW CREATE TABLE cms_page_generation')->fetchColumn(1);

        return (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', $create);
    }

    private function scalar(string $sql): int
    {
        return (int) $this->getPropelConnection()->query($sql)->fetchColumn();
    }

    private function migrate(): void
    {
        $connection = $this->getPropelConnection();
        self::assertInstanceOf(ConnectionInterface::class, $connection);
        (new TheliaCMS())->update('3.0.0', '3.1.0', $connection);
    }
}

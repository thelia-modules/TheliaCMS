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

use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\TheliaCMS;

/**
 * Updating to 3.5.0 gives a site the table of the images received by an import, as a new install has it.
 *
 * A CREATE TABLE commits on its own: no transaction, and tearDown() puts the table back.
 *
 * Sabotage: empty 3.5.0.sql.
 */
final class ImportedMediaMigrationTest extends CmsIntegrationTestCase
{
    protected bool $useTransaction = false;

    protected function tearDown(): void
    {
        $this->migrate();

        parent::tearDown();
    }

    public function testTheUpdateGivesTheTableOfANewInstallAndASecondPlayChangesNothing(): void
    {
        $connection = $this->getPropelConnection();
        $connection->exec('DROP TABLE cms_imported_media');
        $this->migrate();
        $migrated = $this->createTable();
        $this->migrate();
        self::assertSame($migrated, $this->createTable());

        $sql = (string) file_get_contents(\dirname(__DIR__, 3).'/Config/TheliaMain.sql');
        self::assertSame(1, preg_match('/CREATE TABLE `cms_imported_media`.*?;/s', $sql, $create));
        $connection->exec('DROP TABLE cms_imported_media');
        $connection->exec($create[0]);
        self::assertSame($this->createTable(), $migrated);
    }

    private function createTable(): string
    {
        $create = (string) $this->getPropelConnection()->query('SHOW CREATE TABLE cms_imported_media')->fetchColumn(1);

        return (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', $create);
    }

    private function migrate(): void
    {
        (new TheliaCMS())->update('3.4.1', '3.5.0', $this->getPropelConnection());
    }
}

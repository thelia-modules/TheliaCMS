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
 * Updating to 3.3.0 gives a site the two tables of the templates of catalogue items and `cms_page_type.applies_to`, as a
 * new install has them, and leaves every template it holds applying to pages only.
 *
 * An ALTER TABLE commits on its own: no transaction, and tearDown() puts back by hand what a case took away. A column is
 * dropped with ALGORITHM=COPY, as in PageTypeMigrationTest.
 *
 * Sabotage: empty 3.3.0.sql, or drop its AFTER.
 */
final class ItemTemplateMigrationTest extends CmsIntegrationTestCase
{
    protected bool $useTransaction = false;

    private const string CODE = 'migration-330';

    protected function tearDown(): void
    {
        $this->getPropelConnection()->exec("DELETE FROM cms_page_type WHERE code = '".self::CODE."'");
        $this->migrate();

        parent::tearDown();
    }

    public function testTheUpdateGivesTheTablesAndTheColumnOfANewInstall(): void
    {
        $connection = $this->getPropelConnection();
        $connection->exec('DROP TABLE cms_item_template_i18n');
        $connection->exec('DROP TABLE cms_item_template');
        $connection->exec('ALTER TABLE cms_page_type DROP COLUMN applies_to, ALGORITHM=COPY');
        $connection->exec("INSERT INTO cms_page_type (code, fields, created_at, updated_at) VALUES ('".self::CODE."', '[]', NOW(), NOW())");

        $this->migrate();

        foreach (['cms_item_template', 'cms_item_template_i18n'] as $table) {
            $migrated = $this->createTable($table);
            self::assertSame($this->installed($table), $migrated, $table);
        }

        self::assertSame(
            ['longtext', 'YES', $this->position('fields') + 1],
            [strtolower((string) $this->appliesTo()['COLUMN_TYPE']), $this->appliesTo()['IS_NULLABLE'], $this->position('applies_to')],
        );
        self::assertSame(
            ['[]', null],
            $connection->query("SELECT fields, applies_to FROM cms_page_type WHERE code = '".self::CODE."'")->fetch(\PDO::FETCH_NUM),
            'A template written before keeps its values and applies to pages only.',
        );
    }

    public function testASecondPlayChangesNothing(): void
    {
        $tables = ['cms_page_type', 'cms_item_template', 'cms_item_template_i18n'];
        $before = array_map($this->createTable(...), $tables);

        $this->migrate();

        self::assertSame($before, array_map($this->createTable(...), $tables));
    }

    /** The table as `TheliaMain.sql` makes it, on the same server, put in the place of the migrated one. */
    private function installed(string $table): string
    {
        $connection = $this->getPropelConnection();
        $sql = (string) file_get_contents(\dirname(__DIR__, 3).'/Config/TheliaMain.sql');
        self::assertSame(1, preg_match('/CREATE TABLE `'.$table.'`.*?;/s', $sql, $create));
        $connection->exec('SET FOREIGN_KEY_CHECKS = 0');
        $connection->exec('DROP TABLE '.$table);
        $connection->exec($create[0]);
        $connection->exec('SET FOREIGN_KEY_CHECKS = 1');

        return $this->createTable($table);
    }

    private function createTable(string $table): string
    {
        $create = (string) $this->getPropelConnection()->query('SHOW CREATE TABLE '.$table)->fetchColumn(1);

        return (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', $create);
    }

    /**
     * @return array<string, mixed>
     */
    private function appliesTo(): array
    {
        $row = $this->getPropelConnection()->query("SELECT COLUMN_TYPE, IS_NULLABLE FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'cms_page_type' AND column_name = 'applies_to'")->fetch(\PDO::FETCH_ASSOC);
        self::assertIsArray($row);

        return $row;
    }

    private function position(string $column): int
    {
        return (int) $this->getPropelConnection()->query("SELECT ORDINAL_POSITION FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'cms_page_type' AND column_name = '".$column."'")->fetchColumn();
    }

    private function migrate(): void
    {
        (new TheliaCMS())->update('3.2.0', '3.3.0', $this->getPropelConnection());
    }
}

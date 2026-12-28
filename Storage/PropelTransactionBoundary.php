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

namespace TheliaCMS\Storage;

use OpenStudio\CmsBundle\Storage\TransactionBoundary;
use Propel\Runtime\Connection\ConnectionInterface;
use Propel\Runtime\Propel;
use Thelia\Model\ConfigQuery;
use Thelia\Model\ModuleConfigQuery;

/**
 * The transactions of the Propel connection of Thelia, the one its own tables
 * (`rewriting_url`, the settings) are written through: a unit of work of the
 * core holds them with the tables of the module.
 *
 * Propel nests by counting, with no savepoint: a rollback inside a transaction
 * marks the outermost one to be rolled back, and its commit then fails.
 */
final readonly class PropelTransactionBoundary implements TransactionBoundary
{
    public function begin(): void
    {
        $this->connection()->beginTransaction();
    }

    public function commit(): void
    {
        $this->connection()->commit();
    }

    public function rollBack(): void
    {
        $this->connection()->rollBack();
        $this->forgetWhatWasRead();
    }

    /**
     * Thelia keeps in memory the settings and the rows it has read or written: those of the unit that was taken back
     * would be read again until the end of the request.
     */
    private function forgetWhatWasRead(): void
    {
        ConfigQuery::resetCache();
        ModuleConfigQuery::resetConfigCache();

        foreach (Propel::getDatabaseMap('TheliaMain')->getTables() as $table) {
            // On every class Propel generates, not on the one they extend.
            $clear = [$table::class, 'clearInstancePool'];

            if (\is_callable($clear)) {
                $clear();
            }
        }
    }

    private function connection(): ConnectionInterface
    {
        return Propel::getConnection('TheliaMain');
    }
}

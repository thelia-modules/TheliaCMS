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

namespace TheliaCMS\Form;

use OpenStudio\CmsBundle\Form\Storage\ThrottleCounter;
use OpenStudio\CmsBundle\Form\ThrottleScope;
use OpenStudio\CmsBundle\Storage\StoredTime;
use Propel\Runtime\Connection\ConnectionInterface;
use Propel\Runtime\Propel;
use TheliaCMS\Model\Map\CmsFormThrottleTableMap;

/**
 * The counters of the rate limit in `cms_form_throttle`, in raw SQL on the Propel connection: the
 * statement is an upsert that a model cannot express, and the count is read back from
 * `LAST_INSERT_ID(expr)`, which belongs to the connection that ran it.
 */
final readonly class PropelThrottleCounter implements ThrottleCounter
{
    public function hit(ThrottleScope $scope, string $subject, \DateTimeImmutable $now, int $windowSeconds): int
    {
        $connection = $this->connection();

        // Both assignments read the old `expires_at`: MySQL assigns from left
        // to right and MariaDB may assign at once, and `hits` comes first.
        $statement = $connection->prepare(
            'INSERT INTO `cms_form_throttle` (`scope`, `subject`, `hits`, `expires_at`) '
            .'VALUES (:scope, :subject, LAST_INSERT_ID(1), :expires_at) '
            .'ON DUPLICATE KEY UPDATE '
            .'`hits` = LAST_INSERT_ID(IF(`expires_at` <= :now_for_hits, 1, `hits` + 1)), '
            .'`expires_at` = IF(`expires_at` <= :now_for_window, :renewed_expires_at, `expires_at`)',
        );

        $expiresAt = StoredTime::of($now->modify(\sprintf('+%d seconds', $windowSeconds)));
        $statement->execute([
            'scope' => $scope->value,
            'subject' => $subject,
            'expires_at' => $expiresAt,
            'now_for_hits' => StoredTime::of($now),
            'now_for_window' => StoredTime::of($now),
            'renewed_expires_at' => $expiresAt,
        ]);

        return (int) $connection->query('SELECT LAST_INSERT_ID()')->fetchColumn();
    }

    public function countClosed(\DateTimeImmutable $now): int
    {
        $statement = $this->connection()->prepare('SELECT COUNT(*) FROM `cms_form_throttle` WHERE `expires_at` <= :now');
        $statement->execute(['now' => StoredTime::of($now)]);

        return (int) $statement->fetchColumn();
    }

    public function removeClosed(\DateTimeImmutable $now): int
    {
        $statement = $this->connection()->prepare('DELETE FROM `cms_form_throttle` WHERE `expires_at` <= :now');
        $statement->execute(['now' => StoredTime::of($now)]);

        return $statement->rowCount();
    }

    private function connection(): ConnectionInterface
    {
        return Propel::getWriteConnection(CmsFormThrottleTableMap::DATABASE_NAME);
    }
}

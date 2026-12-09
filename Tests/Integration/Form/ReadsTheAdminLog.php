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

use Propel\Runtime\ActiveQuery\Criteria;
use Thelia\Model\AdminLogQuery;

/**
 * What the activity log of Thelia (the system log of the back office) was given since a test began to record.
 */
trait ReadsTheAdminLog
{
    private int $lastLogId = 0;

    protected function beginActivityLog(): void
    {
        $this->lastLogId = (int) AdminLogQuery::create()->orderById('desc')->findOne()?->getId();
    }

    protected function activityLogged(): array
    {
        $entries = [];

        foreach (AdminLogQuery::create()->filterById($this->lastLogId, Criteria::GREATER_THAN)->orderById()->find() as $entry) {
            $entries[] = ['action' => (string) $entry->getAction(), 'message' => (string) $entry->getMessage(), 'resource' => (string) $entry->getResource()];
        }

        return $entries;
    }
}

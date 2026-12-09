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

use OpenStudio\CmsBundle\Form\Storage\ThrottleCounter;
use OpenStudio\CmsBundle\Form\ThrottleScope;
use OpenStudio\CmsBundle\Tests\Contract\Form\ThrottleCounterContract;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Form\PropelThrottleCounter;

final class PropelThrottleCounterTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use ThrottleCounterContract;

    protected function setUp(): void
    {
        parent::setUp();

        // Inside the transaction of the test: put back with it.
        Propel::getConnection('TheliaMain')->exec('DELETE FROM cms_form_throttle');
    }

    protected function counter(): ThrottleCounter
    {
        return new PropelThrottleCounter();
    }

    protected function storedCounter(ThrottleScope $scope, string $subject): ?array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT hits, expires_at FROM cms_form_throttle WHERE scope = ? AND subject = ?');
        $statement->execute([$scope->value, $subject]);
        $row = $statement->fetch(\PDO::FETCH_NUM);

        return \is_array($row) ? [(int) $row[0], (string) $row[1]] : null;
    }

    protected function storedCounters(): int
    {
        return (int) Propel::getConnection('TheliaMain')->query('SELECT COUNT(*) FROM cms_form_throttle')->fetchColumn();
    }
}

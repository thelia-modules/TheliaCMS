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

namespace TheliaCMS\Tests\Integration\Generation\Ai;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\CallCosts;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\Gateway;
use TheliaCMS\Generation\Ai\TheliaCallCosts;
use TheliaCMS\Generation\Ai\TheliaGateway;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The port of the core and the cost of a call are answered by the Thelia adapter in the container of the host. The
 * aliases are public for this test: nothing asks for them before the callers move to the port.
 */
final class GatewayWiringTest extends CmsIntegrationTestCase
{
    public function testTheContainerGivesTheTheliaGatewayForThePort(): void
    {
        self::assertInstanceOf(TheliaGateway::class, $this->getService(Gateway::class));
    }

    public function testTheContainerGivesTheTheliaCostsForTheCostsPort(): void
    {
        self::assertInstanceOf(TheliaCallCosts::class, $this->getService(CallCosts::class));
    }
}

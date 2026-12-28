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

use OpenStudio\CmsBundle\Tests\Contract\ImportExport\HeaderZoneTransferContract;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The header zone travels in the export file and comes back as the zone: hidden,
 * published as it was, with no address, found by its kind and not by an address.
 */
final class HeaderZoneRoundTripTest extends CmsIntegrationTestCase
{
    use HeaderZoneTransferContract;
    use TransfersATheliaSite;
}

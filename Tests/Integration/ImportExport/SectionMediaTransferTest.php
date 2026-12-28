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

use OpenStudio\CmsBundle\Tests\Contract\ImportExport\SectionMediaTransferContract;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * An image chosen in a section is in its document by its id, not by its
 * address: it leaves with the file, and comes in as the one of this site.
 */
final class SectionMediaTransferTest extends CmsIntegrationTestCase
{
    use SectionMediaTransferContract;
    use TransfersATheliaSite;
}

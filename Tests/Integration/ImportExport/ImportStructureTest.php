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

use OpenStudio\CmsBundle\Tests\Contract\ImportExport\ImportStructureContract;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The shape an import gives the tree of pages and the entries of a menu.
 */
final class ImportStructureTest extends CmsIntegrationTestCase
{
    use ImportStructureContract;
    use TransfersATheliaSite;
}

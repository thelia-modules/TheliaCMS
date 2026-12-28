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

use OpenStudio\CmsBundle\Tests\Contract\ImportExport\TransferCommandsContract;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

final class TransferCommandsTest extends CmsIntegrationTestCase
{
    use TransferCommandsContract;
    use TransfersATheliaSite;

    protected function setUp(): void
    {
        parent::setUp();
        $this->emptyTheSite();
    }

    public function testTheNamesTheScriptsOfTheShopsUseStillAnswer(): void
    {
        self::assertSame($this->command('openstudio_cms:export')::class, $this->command('thelia_cms:export')::class);
        self::assertSame($this->command('openstudio_cms:import')::class, $this->command('thelia_cms:import')::class);
    }
}

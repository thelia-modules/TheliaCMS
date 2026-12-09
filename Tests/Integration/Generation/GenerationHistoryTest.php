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

namespace TheliaCMS\Tests\Integration\Generation;

use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Tests\Contract\Generation\GenerationHistoryContract;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Generation\PropelGenerationLedger;

/**
 * The history of the generations over the ledger of Thelia: rows of `cms_page_generation` through the Propel models of
 * the module, read without the instance pool so that a read reads the table.
 */
final class GenerationHistoryTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use GenerationHistoryContract;

    protected function setUp(): void
    {
        parent::setUp();

        Propel::disableInstancePooling();
    }

    protected function tearDown(): void
    {
        Propel::enableInstancePooling();

        parent::tearDown();
    }

    protected function ledger(): GenerationLedger
    {
        return new PropelGenerationLedger();
    }
}

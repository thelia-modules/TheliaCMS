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
use OpenStudio\CmsBundle\Generation\Ledger\LedgerValues;
use OpenStudio\CmsBundle\Tests\Contract\Generation\GenerationLedgerContract;
use Propel\Runtime\Exception\PropelException;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Generation\PropelGenerationLedger;
use TheliaCMS\Model\CmsPageGeneration;
use TheliaCMS\Model\CmsPageGenerationQuery;

/**
 * The ledger on Thelia: rows of `cms_page_generation` through the Propel
 * models of the module. Without the instance pool, so that a read reads the
 * table.
 */
final class PropelGenerationLedgerTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use GenerationLedgerContract;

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

    /**
     * The pool of instances ON: a refused claim leaves nothing in it, and a
     * hold given back by a query is read as given back by a model read before.
     */
    public function testThePoolHoldsNeitherARefusedClaimNorAHoldGivenBack(): void
    {
        Propel::enableInstancePooling();
        $target = random_int(1000000, 1900000000);
        $values = new LedgerValues('page', $target, 'fr_FR', 'brief', 'running', costUsd: '0.000000');
        $held = $this->ledger()->claim($values);
        self::assertNotNull($held);
        $read = CmsPageGenerationQuery::create()->findPk($held);
        self::assertInstanceOf(CmsPageGeneration::class, $read);
        self::assertSame(1, $read->getRunningClaim());

        self::assertNull($this->ledger()->claim($values));
        self::assertNull($this->ledger()->claim($values), 'The same refusal twice.');
        self::assertSame(1, CmsPageGenerationQuery::create()->filterByTargetId($target)->count(), 'The table holds the first row only.');
        self::assertSame(1, $read->getRunningClaim(), 'The row read before is still the first, held.');

        self::mockTime('2026-06-01 10:00:00');
        $this->ledger()->interruptSilentSince(new \DateTimeImmutable('2030-01-01 00:00:00'), 'page', $target, 'fr_FR');

        $model = CmsPageGenerationQuery::create()->findPk($held);
        self::assertInstanceOf(CmsPageGeneration::class, $model);
        self::assertNull($model->getRunningClaim(), 'The model read before follows the table.');
        self::assertSame('interrupted', $model->getStatus());
        self::assertNotNull($this->ledger()->claim($values));
    }

    /**
     * Only the refusal of the index is read as "already held": any other
     * failure of the write is a fault and reaches the caller.
     */
    public function testAWriteRefusedForAnotherReasonIsNotReadAsAHeldTarget(): void
    {
        $this->expectException(PropelException::class);

        $this->ledger()->claim(new LedgerValues('page', random_int(1000000, 1900000000), 'a-locale-too-long', 'brief', 'running', costUsd: '0.000000'));
    }
}

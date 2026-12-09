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
use OpenStudio\CmsBundle\Tests\Contract\Generation\CallCostsContract;
use Thelia\Model\AiUsageLog;
use Thelia\Model\AiUsageLogQuery;
use TheliaCMS\Generation\Ai\TheliaCallCosts;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The cost of a call read in the usage log of the AI layer of Thelia, on the database of the tests.
 */
final class TheliaCallCostsTest extends CmsIntegrationTestCase
{
    use CallCostsContract;

    protected function callCosts(): CallCosts
    {
        return new TheliaCallCosts();
    }

    protected function hostLogged(string $cost): int
    {
        $row = (new AiUsageLog())
            ->setUsageId('theliacms.page_generation')
            ->setModule('theliacms')
            ->setKind('stream')
            ->setConnectionCode('fake')
            ->setProvider('fake')
            ->setModel('fake-model')
            ->setCost($cost)
            ->setCurrency('USD')
            ->setActorType('admin')
            ->setActorHash(str_repeat('0', 64))
            ->setStatus('aborted');
        $row->save();

        return (int) $row->getId();
    }

    protected function missingLogId(): int
    {
        return (int) (AiUsageLogQuery::create()->orderById('desc')->findOne()?->getId() ?? 0) + 1000000;
    }
}

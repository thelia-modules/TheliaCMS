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

namespace TheliaCMS\Generation\Ai;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\CallCosts;
use Thelia\Model\AiUsageLogQuery;

/**
 * The cost of a call as the usage log of the AI layer of Thelia holds it, by the id of the line.
 */
final readonly class TheliaCallCosts implements CallCosts
{
    public function of(int $logId): ?string
    {
        $cost = AiUsageLogQuery::create()->findPk($logId)?->getCost();

        return null === $cost ? null : (string) $cost;
    }

    public function known(): bool
    {
        return true;
    }
}

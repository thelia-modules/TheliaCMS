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

namespace TheliaCMS\Generation;

use OpenStudio\CmsBundle\Generation\ShopCurrency;
use Thelia\Model\CurrencyQuery;

/**
 * The default currency of the shop, read at every call.
 */
final readonly class TheliaShopCurrency implements ShopCurrency
{
    public function code(): string
    {
        $currency = CurrencyQuery::create()->findOneByByDefault(1);

        return (string) ($currency?->getCode() ?? '');
    }
}

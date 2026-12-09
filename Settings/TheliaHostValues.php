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

namespace TheliaCMS\Settings;

use OpenStudio\CmsBundle\Settings\HostValues;
use OpenStudio\CmsBundle\Settings\SenderRateLimit;
use Thelia\Model\ConfigQuery;

/**
 * The values of the shop the product reads, from the configuration of
 * Thelia: `store_name`, `store_description`, `store_email`, `url_site`,
 * and the `form_firewall_*` settings, which keep one place to set the rate
 * limit of every form of the site.
 */
final readonly class TheliaHostValues implements HostValues
{
    public function siteName(): string
    {
        return (string) ConfigQuery::getStoreName();
    }

    public function siteDescription(): string
    {
        return (string) ConfigQuery::read('store_description', '');
    }

    public function senderAddress(): string
    {
        return (string) ConfigQuery::getStoreEmail();
    }

    public function siteUrl(): string
    {
        return (string) ConfigQuery::getConfiguredShopUrl();
    }

    public function senderRateLimit(): SenderRateLimit
    {
        return new SenderRateLimit(
            (bool) ConfigQuery::read('form_firewall_active', '1'),
            (int) ConfigQuery::read('form_firewall_attempts', (string) SenderRateLimit::DEFAULT_ATTEMPTS),
            (int) ConfigQuery::read('form_firewall_time_to_wait', (string) SenderRateLimit::DEFAULT_MINUTES),
        );
    }
}

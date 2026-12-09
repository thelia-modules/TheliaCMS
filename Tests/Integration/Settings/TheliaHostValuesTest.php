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

namespace TheliaCMS\Tests\Integration\Settings;

use OpenStudio\CmsBundle\Settings\HostValues;
use OpenStudio\CmsBundle\Tests\Contract\Settings\HostValuesContract;
use Thelia\Model\ConfigQuery;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Settings\TheliaHostValues;

/**
 * The values of the shop on Thelia: its configuration, where a value the shop
 * never set has no row.
 */
final class TheliaHostValuesTest extends IntegrationTestCase
{
    use HostValuesContract;

    private const array NAMES = [
        'siteName' => 'store_name',
        'siteDescription' => 'store_description',
        'senderAddress' => 'store_email',
        'siteUrl' => 'url_site',
        'senderRateLimitActive' => 'form_firewall_active',
        'senderAttempts' => 'form_firewall_attempts',
        'senderMinutes' => 'form_firewall_time_to_wait',
    ];

    protected function tearDown(): void
    {
        // The rows come back with the transaction; what was read of them goes now.
        ConfigQuery::resetCache();

        parent::tearDown();
    }

    protected function hostWith(array $values): HostValues
    {
        foreach (self::NAMES as $key => $name) {
            if (!\array_key_exists($key, $values)) {
                ConfigQuery::create()->filterByName($name)->delete();

                continue;
            }

            $value = $values[$key];
            ConfigQuery::write($name, \is_bool($value) ? ($value ? '1' : '0') : (string) $value);
        }

        ConfigQuery::resetCache();

        /** @var HostValues $host */
        $host = $this->getService(TheliaHostValues::class);

        return $host;
    }
}

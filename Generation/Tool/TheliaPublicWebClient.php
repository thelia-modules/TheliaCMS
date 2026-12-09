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

namespace TheliaCMS\Generation\Tool;

use OpenStudio\CmsBundle\Generation\Tool\PublicWebClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Thelia\Domain\Webhook\WebhookHttpClientFactory;

/**
 * The client of the webhooks of the core of Thelia: it refuses the private, loopback and link-local addresses when
 * the name is resolved, follows no redirect and bounds the time, as the core sets it.
 */
final readonly class TheliaPublicWebClient implements PublicWebClient
{
    public function client(): HttpClientInterface
    {
        return WebhookHttpClientFactory::create();
    }
}

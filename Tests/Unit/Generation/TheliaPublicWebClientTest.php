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

namespace TheliaCMS\Tests\Unit\Generation;

use OpenStudio\CmsBundle\Generation\Tool\PublicWebClient;
use OpenStudio\CmsBundle\Tests\Contract\Generation\PublicWebClientContract;
use PHPUnit\Framework\TestCase;
use TheliaCMS\Generation\Tool\TheliaPublicWebClient;

/**
 * The client of Thelia the generator reads the web with: the guarded client of the core.
 */
final class TheliaPublicWebClientTest extends TestCase
{
    use PublicWebClientContract;

    protected function webClient(): PublicWebClient
    {
        return new TheliaPublicWebClient();
    }
}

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

namespace TheliaCMS\Tests\Support;

use OpenStudio\CmsBundle\Http\CachePurgerInterface;
use Propel\Runtime\Connection\ConnectionWrapper;
use Propel\Runtime\Propel;

/**
 * A shared cache that remembers the tags it was told to drop and the depth of the transaction of the Propel connection
 * at each call: a purge that waits for the commit sees the depth it had before the gesture.
 */
final class DepthRecordingPurger implements CachePurgerInterface
{
    /** @var list<string> */
    public array $purged = [];

    /** @var list<int> */
    public array $depths = [];

    public function purge(array $tags): void
    {
        $connection = Propel::getConnection('TheliaMain');
        $this->depths[] = $connection instanceof ConnectionWrapper ? $connection->getNestedTransactionCount() : -1;
        array_push($this->purged, ...$tags);
    }
}

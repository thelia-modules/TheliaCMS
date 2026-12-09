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

namespace TheliaCMS\Tests\Fixtures\Legacy2x;

use OpenStudio\CmsBundle\Http\CachePurgerInterface;

/**
 * A purger registered by the old tag `thelia_cms.cache_purger`: it keeps what it was asked to purge.
 */
final class TaggedCachePurger implements CachePurgerInterface
{
    /** @var list<string> */
    public array $purged = [];

    public function purge(array $tags): void
    {
        $this->purged = [...$this->purged, ...$tags];
    }
}

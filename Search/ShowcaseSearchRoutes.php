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

namespace TheliaCMS\Search;

use OpenStudio\CmsBundle\Settings\CmsSettings;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Config\Loader\LoaderResolverInterface;
use Symfony\Component\Routing\RouteCollection;

/**
 * Gives the search route of the core the condition of a Thelia shop.
 *
 * A shop keeps the product search of its theme on `/search`, where its search bar sends visitors; only a showcase site,
 * with no catalogue to search, hands the path to its pages. The core declares the route with no condition (a Symfony host
 * has no shop, and a condition needs `symfony/expression-language`); this decorator of the route loader puts it back on the
 * collection the router reads. The condition is read when the path is matched, so switching the mode needs no cache clear.
 */
final class ShowcaseSearchRoutes implements LoaderInterface
{
    public const string ROUTE = 'cms.search';

    public function __construct(private readonly LoaderInterface $inner)
    {
    }

    public function load(mixed $resource, ?string $type = null): mixed
    {
        $loaded = $this->inner->load($resource, $type);

        if ($loaded instanceof RouteCollection) {
            $loaded->get(self::ROUTE)?->setCondition(\sprintf("service('%s').isShowcase()", CmsSettings::ROUTING_ALIAS));
        }

        return $loaded;
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return $this->inner->supports($resource, $type);
    }

    public function getResolver(): LoaderResolverInterface
    {
        return $this->inner->getResolver();
    }

    public function setResolver(LoaderResolverInterface $resolver): void
    {
        $this->inner->setResolver($resolver);
    }
}

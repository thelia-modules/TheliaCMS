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

namespace TheliaCMS\Compat;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Thelia\Core\Event\TheliaEvents;

/**
 * Loads, at every boot, the alias files of the old class names the wired services mention (`LegacyClassesCompiler` found them
 * when the container was compiled): the container is cached, and a type alone never makes PHP load an alias. Nothing is loaded
 * on a host whose services mention none.
 */
final readonly class LegacyClassesBoot
{
    /**
     * @param list<string> $classes
     */
    public function __construct(
        #[Autowire('%'.Legacy2x::PARAMETER.'%')]
        private array $classes,
    ) {
    }

    #[AsEventListener(event: TheliaEvents::BOOT)]
    public function __invoke(): void
    {
        foreach ($this->classes as $class) {
            class_exists($class) || interface_exists($class);
        }
    }
}

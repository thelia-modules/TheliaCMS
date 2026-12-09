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

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * Finds the old class names a wired service mentions in a type (constructor, called methods, and every public method of a
 * listener or a subscriber), loads their alias file now, and lists them in the parameter `thelia_cms.legacy_classes`.
 *
 * Why: PHP never autoloads a class to check a parameter type, so `__invoke(\TheliaCMS\Form\SubmissionCheckEvent $event)` called with
 * the event of the bundle is a TypeError unless something loaded the alias before. A file that names the old class in an
 * `extends`, an `implements` or a `new` loads it by itself; a type alone does not. A host that mentions none of the old names
 * loads nothing here (the list is empty). The container is compiled once and kept: `LegacyClassesBoot` loads the listed
 * names at every boot, since the compilation is not the process that runs the services.
 */
final readonly class LegacyClassesCompiler implements CompilerPassInterface
{
    /**
     * @param list<string> $classes the old names to look for
     */
    public function __construct(private array $classes = [])
    {
    }

    public function process(ContainerBuilder $container): void
    {
        $watched = [] === $this->classes ? array_keys(Legacy2x::CLASSES) : $this->classes;
        $found = [];

        foreach ($container->getDefinitions() as $definition) {
            $class = $definition->getClass();

            if ($definition->isAbstract() || !\is_string($class)) {
                continue;
            }

            $reflection = $container->getReflectionClass($container->getParameterBag()->resolveValue($class), false);

            if (null === $reflection) {
                continue;
            }

            foreach ($this->methodsOf($reflection, $definition) as $method) {
                foreach ($method->getParameters() as $parameter) {
                    foreach ($this->namesOf($parameter->getType()) as $name) {
                        if (\in_array($name, $watched, true)) {
                            $found[$name] = $name;
                        }
                    }
                }
            }
        }

        foreach ($found as $name) {
            class_exists($name) || interface_exists($name);
        }

        $container->setParameter(Legacy2x::PARAMETER, array_values($found));
    }

    /**
     * @return list<\ReflectionMethod>
     */
    private function methodsOf(\ReflectionClass $reflection, Definition $definition): array
    {
        $methods = [];

        if (null !== $reflection->getConstructor()) {
            $methods[] = $reflection->getConstructor();
        }

        foreach ($definition->getMethodCalls() as [$name]) {
            if ($reflection->hasMethod($name)) {
                $methods[] = $reflection->getMethod($name);
            }
        }

        if ($definition->hasTag('kernel.event_listener') || $definition->hasTag('kernel.event_subscriber')) {
            $methods = [...$methods, ...$reflection->getMethods(\ReflectionMethod::IS_PUBLIC)];
        }

        return $methods;
    }

    /**
     * @return list<string>
     */
    private function namesOf(?\ReflectionType $type): array
    {
        if ($type instanceof \ReflectionNamedType) {
            return [$type->getName()];
        }

        if ($type instanceof \ReflectionUnionType || $type instanceof \ReflectionIntersectionType) {
            return array_merge(...array_map($this->namesOf(...), $type->getTypes()));
        }

        return [];
    }
}

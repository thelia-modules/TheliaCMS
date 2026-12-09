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

namespace TheliaCMS\Locale;

use OpenStudio\CmsBundle\OpenStudioCmsBundle;
use Symfony\Component\DependencyInjection\Argument\ArgumentInterface;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Gives the services of the core (the definitions of a class under `OpenStudio\CmsBundle\`) the translator of the adapter
 * (`ShopOverridingTranslator`) where they would receive the translator of Thelia: a text of the core a shop overrode in
 * `local/I18n` reaches the `trans()` of the PHP of the core.
 *
 * Two cases, so that the pass does not depend on the moment it runs: a reference already resolved to the translator of Thelia
 * (or to the alias of the interface) is replaced, in the arguments, the calls and the properties; a constructor parameter typed
 * `TranslatorInterface` with no argument given yet is given the adapter by name (the autowiring would have given it Thelia's).
 * A parameter that names a translator itself (`#[Autowire(service: 'translator')]`, `#[Target]`) keeps it, and so does a service
 * defined with another translator written in its arguments.
 *
 * Two parameters report what was done, for the tests: `thelia_cms.shop_translator.rewired` (the ids of the services given the
 * adapter) and `thelia_cms.shop_translator.left` (the ids of the services of the core that still hold the translator of Thelia:
 * a case that needs it written here, with its reason; none today).
 */
final class ShopTranslationsCompiler implements CompilerPassInterface
{
    public const string REWIRED = 'thelia_cms.shop_translator.rewired';

    public const string LEFT = 'thelia_cms.shop_translator.left';

    /** The identifiers the services of the core reach the translator of Thelia by. */
    private const array THELIA_TRANSLATOR = [CoreTranslationsCompiler::TRANSLATOR, TranslatorInterface::class];

    /**
     * @param string|null $core the namespace of the services to rewire, with its trailing backslash (the namespace of the bundle by default)
     */
    public function __construct(private readonly ?string $core = null)
    {
    }

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(CoreTranslationsCompiler::TRANSLATOR) || !$container->has('translator')) {
            return;
        }

        $container->setDefinition(ShopOverridingTranslator::class, new Definition(ShopOverridingTranslator::class, [
            new Reference(CoreTranslationsCompiler::TRANSLATOR),
            new Reference('translator'),
        ]));

        $core = $this->core ?? $this->namespaceOfTheCore();
        $rewired = [];
        $left = [];

        foreach ($container->getDefinitions() as $id => $definition) {
            $class = $definition->getClass() ?? (string) $id;

            if ($definition->isAbstract() || !str_starts_with($class, $core)) {
                continue;
            }

            if ($this->rewire($container, $definition, $class)) {
                $rewired[] = (string) $id;
            }

            if ($this->holdsTheliaTranslator($definition)) {
                $left[] = (string) $id;
            }
        }

        $container->setParameter(self::REWIRED, $rewired);
        $container->setParameter(self::LEFT, $left);
    }

    private function namespaceOfTheCore(): string
    {
        $bundle = OpenStudioCmsBundle::class;

        return substr($bundle, 0, (int) strrpos($bundle, '\\') + 1);
    }

    private function rewire(ContainerBuilder $container, Definition $definition, string $class): bool
    {
        $changed = false;

        $arguments = $definition->getArguments();
        $definition->setArguments($this->replaced($arguments, $changed));

        $calls = [];

        foreach ($definition->getMethodCalls() as [$method, $callArguments]) {
            $calls[] = [$method, $this->replaced($callArguments, $changed)];
        }

        $definition->setMethodCalls($calls);
        $definition->setProperties($this->replaced($definition->getProperties(), $changed));

        // A parameter the autowiring has not filled yet: the adapter goes in by name, as the autowiring would have put Thelia's.
        $reflection = null === $definition->getFactory() ? $container->getReflectionClass($class, false) : null;
        $constructor = $reflection?->getConstructor();

        foreach ($constructor?->getParameters() ?? [] as $parameter) {
            if (!$this->asksForTheInterface($parameter)) {
                continue;
            }

            $arguments = $definition->getArguments();

            if (\array_key_exists($parameter->getPosition(), $arguments) || \array_key_exists('index_'.$parameter->getPosition(), $arguments) || \array_key_exists('$'.$parameter->getName(), $arguments)) {
                continue;
            }

            $definition->setArgument('$'.$parameter->getName(), new Reference(ShopOverridingTranslator::class));
            $changed = true;
        }

        return $changed;
    }

    private function asksForTheInterface(\ReflectionParameter $parameter): bool
    {
        $type = $parameter->getType();

        if (!$type instanceof \ReflectionNamedType || TranslatorInterface::class !== $type->getName()) {
            return false;
        }

        // A parameter that names the translator it wants keeps it.
        return [] === $parameter->getAttributes(Autowire::class) && [] === $parameter->getAttributes(Target::class);
    }

    /**
     * @param array<mixed> $values
     *
     * @return array<mixed>
     */
    private function replaced(array $values, bool &$changed): array
    {
        foreach ($values as $key => $value) {
            if ($value instanceof Reference && \in_array((string) $value, self::THELIA_TRANSLATOR, true)) {
                $values[$key] = new Reference(ShopOverridingTranslator::class, $value->getInvalidBehavior());
                $changed = true;
            } elseif ($value instanceof ServiceClosureArgument) {
                $values[$key] = new ServiceClosureArgument(...$this->replaced($value->getValues(), $changed));
            } elseif (\is_array($value)) {
                $values[$key] = $this->replaced($value, $changed);
            }
        }

        return $values;
    }

    private function holdsTheliaTranslator(Definition $definition): bool
    {
        $calls = array_map(static fn (array $call): array => $call[1], $definition->getMethodCalls());

        return $this->mentions([$definition->getArguments(), $calls, $definition->getProperties()]);
    }

    /**
     * @param array<mixed> $values
     */
    private function mentions(array $values): bool
    {
        foreach ($values as $value) {
            if ($value instanceof Reference && \in_array((string) $value, self::THELIA_TRANSLATOR, true)) {
                return true;
            }

            if ($value instanceof ArgumentInterface && $this->mentions($value->getValues())) {
                return true;
            }

            if (\is_array($value) && $this->mentions($value)) {
                return true;
            }
        }

        return false;
    }
}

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

namespace TheliaCMS\Tests\Integration\Generation\Ai;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsage;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsages;
use Thelia\Domain\Ai\AiUsageRegistryInterface;
use Thelia\Domain\Ai\AsAiUsage;
use Thelia\Domain\Ai\Exception\UnknownAiUsageException;
use TheliaCMS\Generation\Component\ComponentGeneratorUsage;
use TheliaCMS\Generation\Guardrail\ReferenceFileGuardrail;
use TheliaCMS\Generation\PageGeneratorUsage;
use TheliaCMS\Generation\Text\TextGeneratorUsage;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The five usages the Thelia adapter declares to the AI layer by attribute are the five of the catalogue of the core,
 * field by field, and the registry of the host knows them all.
 */
final class GeneratorUsagesTest extends CmsIntegrationTestCase
{
    public function testTheAttributesOfTheClassesAreTheCatalogueFieldByField(): void
    {
        $declared = $this->declared();

        self::assertEqualsCanonicalizing(array_map(static fn (GeneratorUsage $usage): string => $usage->id, GeneratorUsages::all()), array_keys($declared), 'The same five ids on both sides.');

        foreach (GeneratorUsages::all() as $usage) {
            $attribute = $declared[$usage->id];

            self::assertSame($usage->purpose, $attribute->purpose, $usage->id.' purpose');
            self::assertSame($usage->audience->name, $attribute->audience->name, $usage->id.' audience');
            self::assertSame($usage->tier->name, $attribute->tier->name, $usage->id.' tier');
            self::assertSame(array_map(static fn ($capability): string => $capability->name, $usage->capabilities), array_map(static fn ($capability): string => $capability->name, $attribute->capabilities), $usage->id.' capabilities');
            self::assertSame($usage->generative, 'Generative' === $attribute->transparency->name, $usage->id.' mark');
            self::assertSame($usage->guardrails, array_map(static fn ($mode): string => $mode->value, $attribute->guardrails), $usage->id.' guardrails and their mode');
        }
    }

    public function testTheRegistryOfTheHostKnowsTheFiveUsagesTheJudgeIncluded(): void
    {
        $registry = $this->getService(AiUsageRegistryInterface::class);

        foreach (GeneratorUsages::all() as $usage) {
            try {
                $registry->get($usage->id);
            } catch (UnknownAiUsageException) {
                self::fail(\sprintf('The usage "%s" of the catalogue is not declared to the AI layer.', $usage->id));
            }
        }

        self::addToAssertionCount(1);
    }

    /**
     * @return array<string, AsAiUsage>
     */
    private function declared(): array
    {
        $declared = [];

        foreach ([PageGeneratorUsage::class, ComponentGeneratorUsage::class, TextGeneratorUsage::class, ReferenceFileGuardrail::class] as $class) {
            foreach ((new \ReflectionClass($class))->getAttributes(AsAiUsage::class) as $attribute) {
                $usage = $attribute->newInstance();
                $declared[$usage->id] = $usage;
            }
        }

        return $declared;
    }
}

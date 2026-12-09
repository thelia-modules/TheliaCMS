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

namespace TheliaCMS\Tests\Integration\Generation;

use OpenStudio\CmsBundle\Generation\Component\ComponentGenerator;
use OpenStudio\CmsBundle\Generation\GeneratorAvailability;
use OpenStudio\CmsBundle\Generation\PageGenerator;
use OpenStudio\CmsBundle\Generation\Text\TextGenerator;
use OpenStudio\CmsBundle\Tests\Contract\Generation\GeneratorAvailabilityContract;
use Thelia\Domain\Ai\AiJurisdiction;
use Thelia\Domain\Ai\AiUsageRegistryInterface;
use Thelia\Domain\Ai\Exception\InactiveAiUsageException;
use Thelia\Domain\Ai\Provider\AiTargetResolver;
use Thelia\Domain\Ai\Service\AiSettings;
use Thelia\Model\AiUsageSetting;
use Thelia\Model\AiUsageSettingQuery;
use Thelia\Model\ConfigQuery;
use TheliaCMS\Generation\Ai\AiAvailability;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Support\ScriptedAiAvailability;
use Twig\Environment;

/**
 * The availability of the generator on Thelia: the service of the module answers through the port of the core, as it
 * answers the screens today. A usage is available when a model serves it, not when it is turned off in its settings or
 * has no model; the database of the tests having no connection, the model is scripted through the one method that
 * reads it (the rest of the layer is the real one).
 */
final class GeneratorAvailabilityTest extends CmsIntegrationTestCase
{
    use GeneratorAvailabilityContract;

    protected function setUp(): void
    {
        parent::setUp();

        ConfigQuery::write('ai_enabled', '1');
        ConfigQuery::resetCache();
        AiUsageSettingQuery::create()->filterByUsageId(PageGenerator::TRANSLATION_USAGE)->delete();
        (new AiUsageSetting())->setUsageId(PageGenerator::TRANSLATION_USAGE)->setEnabled(false)->save();

        // The page generation and the text have a model; the component has none; the translation is turned off.
        static::getContainer()->set(AiAvailability::class, new ScriptedAiAvailability(
            $this->getService(AiUsageRegistryInterface::class),
            $this->getService(AiTargetResolver::class),
            $this->getService(AiSettings::class),
            AiJurisdiction::EuropeanUnion,
            [ComponentGenerator::USAGE => new InactiveAiUsageException(ComponentGenerator::USAGE)],
        ));
    }

    protected function tearDown(): void
    {
        ConfigQuery::resetCache();

        parent::tearDown();
    }

    protected function availability(): GeneratorAvailability
    {
        return $this->getService(AiAvailability::class);
    }

    protected function drawn(string $usage): string
    {
        return $this->getService(Environment::class)->createTemplate(\sprintf("{{ cms_ai_available('%s') ? 'yes' : 'no' }}", $usage))->render();
    }

    protected function expected(): array
    {
        return [
            PageGenerator::USAGE => true,
            PageGenerator::TRANSLATION_USAGE => false,
            ComponentGenerator::USAGE => false,
            TextGenerator::USAGE => true,
        ];
    }

    public function testTheServiceOfTheModuleIsTheOneThePortAnswersWith(): void
    {
        self::assertInstanceOf(GeneratorAvailability::class, $this->availability());
    }
}

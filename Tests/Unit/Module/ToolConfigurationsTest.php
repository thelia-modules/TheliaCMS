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

namespace TheliaCMS\Tests\Unit\Module;

use PHPUnit\Framework\TestCase;

/**
 * The tools of the module run what the module holds: the unit tests of the bundle run from its own vendor, and the
 * rules of its architecture are read by both analyses.
 */
final class ToolConfigurationsTest extends TestCase
{
    public function testTheUnitSuiteOfTheModulePlaysTheTestsOfTheModuleAlone(): void
    {
        $configuration = (string) file_get_contents(\dirname(__DIR__, 3).'/phpunit.xml.dist');

        self::assertSame(1, preg_match_all('#<directory>([^<]+)</directory>#', $configuration, $directories));
        self::assertSame(['Tests/Unit'], $directories[1], 'The tests of the bundle (../Tests/Unit) run from the vendor of the bundle.');
    }

    public function testTheAnalysisOfTheModuleKeepsTheRuleThatSpansTheAdapter(): void
    {
        $configuration = (string) file_get_contents(\dirname(__DIR__, 3).'/phpstan.dist.neon');

        self::assertStringContainsString('TheliaCMS\Tests\PHPStan\ContentDoesNotDependOnGenerationRule', $configuration);
        self::assertStringNotContainsString('CoreNamesNoHostClassRule', $configuration, 'The adapter may name Thelia: the rule of the core is run by the analysis of the bundle.');
    }
}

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

use OpenStudio\CmsBundle\Tests\Support\BundleFiles;
use PHPUnit\Framework\TestCase;

/**
 * The two Composer packages of the repository: the bundle at the root (no package of Thelia) and the Thelia module in
 * `thelia-module/`, which gets the bundle by its requirement.
 */
final class PackageManifestsTest extends TestCase
{
    public function testTheModuleRequiresTheBundleThatHoldsTheCore(): void
    {
        $module = $this->manifest(\dirname(__DIR__, 3).'/composer.json');

        self::assertSame('thelia/cms-module', $module['name']);
        self::assertSame('thelia-module', $module['type']);
        self::assertSame('TheliaCMS', $module['extra']['installer-name']);
        self::assertArrayHasKey('openstudio/cms-bundle', $module['require']);
        self::assertSame(['TheliaCMS\\' => ''], $module['autoload']['psr-4'], 'The module maps itself only: the core is the autoload of the bundle.');
    }

    public function testTheModuleRequiresTheBundleWithoutAStabilityFlag(): void
    {
        $module = $this->manifest(\dirname(__DIR__, 3).'/composer.json');

        // Composer ignores the flag of a dependency: `^1.0@dev` says nothing `^1.0` does not. 1.5.1 holds the variants of the components of the theme, whose screens and texts the tests of the module read; 1.5.0 on Packagist is an old module of Thelia.
        self::assertSame('^1.5.1', $module['require']['openstudio/cms-bundle']);
    }

    public function testTheBundleIsASymfonyBundleThatRequiresNoPackageOfThelia(): void
    {
        $bundle = $this->manifest(BundleFiles::path('composer.json'));

        self::assertSame('openstudio/cms-bundle', $bundle['name']);
        self::assertSame('library', $bundle['type']);
        $mappings = $bundle['autoload']['psr-4'];
        ksort($mappings);
        self::assertSame(
            [
                'OpenStudio\\CmsBundle\\' => 'src/',
                'OpenStudio\\CmsBundle\\Tests\\Contract\\' => 'Tests/Contract/',
                'OpenStudio\\CmsBundle\\Tests\\Support\\' => 'Tests/Support/',
            ],
            $mappings,
        );
        self::assertSame('1.5.x-dev', $bundle['extra']['branch-alias']['dev-main']);

        // The modules before 3.3.0 lack `PageTypeRows::writeAppliesTo()`: with this bundle their class would not load.
        self::assertSame('<3.3.0', $bundle['conflict']['thelia/cms-module']);

        foreach (['require', 'suggest'] as $section) {
            foreach (array_keys($bundle[$section]) as $package) {
                self::assertStringStartsNotWith('thelia/', (string) $package, \sprintf('`%s` of the bundle names no package of Thelia.', $section));
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function manifest(string $file): array
    {
        $manifest = json_decode((string) file_get_contents($file), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);

        return $manifest;
    }
}

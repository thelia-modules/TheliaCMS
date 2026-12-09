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
use TheliaCMS\Tests\Support\RepositoryFiles;

/**
 * What an archive of the module ships: the module is mirrored alone at the root of TheliaCMS, whose `.gitattributes` is
 * the file of the module. What develops and checks the module stays out of the archive Composer installs.
 */
final class ModuleArchiveTest extends TestCase
{
    public function testTheArchiveShipsTheModuleAndNothingThatTestsOrDevelopsIt(): void
    {
        $ignored = self::ignored(\dirname(__DIR__, 3).'/.gitattributes');

        foreach (['/.claude', '/.github', '/.gitattributes', '/.gitignore', '/.php-cs-fixer.dist.php', '/REVIEW.md', '/Tests', '/phpstan-baseline.neon', '/phpstan-bootstrap.php', '/phpstan.dist.neon', '/phpunit.integration.xml.dist', '/phpunit.xml.dist'] as $path) {
            self::assertContains($path, $ignored, $path.' is not shipped.');
        }

        foreach (['/Config', '/templates', '/composer.json', '/TheliaCMS.php', '/README.md', '/CHANGELOG.md', '/UPGRADE-3.0.md'] as $path) {
            self::assertNotContains($path, $ignored, $path.' is shipped: it runs the module or says how to.');
        }
    }

    public function testEveryFileOfTheModuleThatOnlyDevelopsItIsLeftOutOfTheArchive(): void
    {
        $ignored = self::ignored(\dirname(__DIR__, 3).'/.gitattributes');
        $tooling = array_merge(glob(\dirname(__DIR__, 3).'/phpstan*') ?: [], glob(\dirname(__DIR__, 3).'/phpunit*') ?: [], glob(\dirname(__DIR__, 3).'/.php-cs-fixer*.php') ?: []);

        self::assertNotEmpty($tooling);

        foreach ($tooling as $file) {
            self::assertContains('/'.basename($file), $ignored, basename($file).' develops the module: it is not shipped.');
        }
    }

    public function testTheArchiveOfTheBundleLeavesOutTheSameFilesOfTheModule(): void
    {
        if (!RepositoryFiles::available()) {
            self::markTestSkipped('The attributes of the repository openstudio-fr/cms-bundle are not around the module.');
        }

        $own = self::ignored(\dirname(__DIR__, 3).'/.gitattributes');
        $repository = array_values(array_map(
            static fn (string $path): string => substr($path, \strlen('/thelia-module')),
            array_filter(self::ignored(RepositoryFiles::path('.gitattributes')), static fn (string $path): bool => str_starts_with($path, '/thelia-module/')),
        ));

        self::assertNotEmpty($repository);
        self::assertSame([], array_values(array_diff($repository, $own)), 'A line /thelia-module/… of the .gitattributes at the root of the repository is not in the file of the module.');

        // The module adds what TheliaCMS keeps at its root and the files that make it a repository of its own.
        $extra = array_values(array_diff($own, $repository));
        sort($extra);
        self::assertSame(['/.claude', '/.gitattributes', '/.github', '/.gitignore', '/REVIEW.md'], $extra);
    }

    /**
     * @return list<string>
     */
    private static function ignored(string $file): array
    {
        $lines = array_filter(array_map('trim', explode("\n", (string) file_get_contents($file))), static fn (string $line): bool => '' !== $line && !str_starts_with($line, '#'));

        return array_values(array_map(static fn (string $line): string => explode(' ', $line)[0], array_filter($lines, static fn (string $line): bool => str_ends_with($line, ' export-ignore'))));
    }
}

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
 * A test of the module that reads a folder only the repository `openstudio-fr/cms-bundle` holds skips itself where the
 * module is mirrored alone (at the root of TheliaCMS): `RepositoryFiles::available()` says which place this is. A
 * skip that always happened would leave those tests green and unplayed in the repository: this one plays only there.
 */
final class RepositoryFilesTest extends TestCase
{
    public function testInTheRepositoryOfTheBundleTheRepositoryIsFound(): void
    {
        $module = \dirname(__DIR__, 3);

        if ('thelia-module' !== basename($module)) {
            self::markTestSkipped('The module is mirrored alone: there is no repository around it.');
        }

        self::assertSame(\dirname($module), RepositoryFiles::root());
        self::assertTrue(RepositoryFiles::available(), 'The folder above the module holds the bundle (src/OpenStudioCmsBundle.php).');
        self::assertFileExists(RepositoryFiles::path('docs/evaluation/components/seed.json'));
    }
}

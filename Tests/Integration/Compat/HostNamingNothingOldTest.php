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

namespace TheliaCMS\Tests\Integration\Compat;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunClassInSeparateProcess;
use TheliaCMS\Compat\Legacy2x;

/**
 * A host that names nothing 2.x called its own pays nothing for the layer: the real container of Thelia is compiled from
 * scratch (a folder of its own), its routes are read from the folder of the module, and no deprecation of the module is
 * reported nor any alias file read.
 */
#[RunClassInSeparateProcess]
final class HostNamingNothingOldTest extends BootsItsOwnKernel
{
    protected static function kernelClass(): string
    {
        return CompatKernel::class;
    }

    public function testNoDeprecationIsReportedWhileTheContainerIsCompiledAndTheRoutesAreRead(): void
    {
        self::assertSame([], self::$deprecations);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function oldNames(): iterable
    {
        foreach (array_keys(Legacy2x::CLASSES) as $old) {
            yield $old => [$old];
        }
    }

    #[DataProvider('oldNames')]
    public function testNoAliasFileIsRead(string $old): void
    {
        self::assertFalse(class_exists($old, false) || interface_exists($old, false), $old.' is declared: its alias file was read.');
    }

    /**
     * The registry, the export and the import keep a deprecated alias of their old identifier (a module asks for them by that
     * name); the other old names are no services at all: loaded as services their files would be read at the compilation.
     */
    public function testTheOldNamesAreNotServicesOfTheContainerExceptTheAliasesOfTheOnesAModuleAsksFor(): void
    {
        $aliased = ['TheliaCMS\Page\Kind\KindContents', 'TheliaCMS\ImportExport\SiteExporter', 'TheliaCMS\ImportExport\SiteImporter'];
        $container = static::getContainer();

        foreach (array_keys(Legacy2x::CLASSES) as $old) {
            self::assertSame(\in_array($old, $aliased, true), $container->has($old), $old);
        }
    }
}

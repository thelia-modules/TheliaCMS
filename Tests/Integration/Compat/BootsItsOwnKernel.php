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

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * A test case of the module that boots a kernel of its own (`CompatKernel`), compiled for the case alone in a new folder of
 * `var/cache/` that is removed after it, once for the class (the container is reused by its cases).
 *
 * The deprecations the compilation and the boot report are kept by `$deprecations`: the kernel is the thing under test, so the
 * handler is set before it is built. Used with `#[RunClassInSeparateProcess]`: the alias files of the module are read once per
 * process, and the other suites must not see them.
 */
abstract class BootsItsOwnKernel extends KernelTestCase
{
    /** @var list<string> */
    protected static array $deprecations = [];

    /** @return class-string<CompatKernel> */
    abstract protected static function kernelClass(): string;

    protected static function getKernelClass(): string
    {
        return static::kernelClass();
    }

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        CompatKernel::$cacheFolder = 'compat-2x-'.bin2hex(random_bytes(4));
        self::$deprecations = [];

        $previous = set_error_handler(static function (int $type, string $message): bool {
            if (\E_USER_DEPRECATED === $type && str_contains($message, 'thelia/cms-module')) {
                self::$deprecations[] = $message;

                return true;
            }

            return false;
        });

        try {
            static::bootKernel();
            // The routes of the module are read from its folder, the way Thelia does at the first request.
            static::getContainer()->get('router')->getRouteCollection();
        } finally {
            set_error_handler($previous);
        }
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();

        (new Filesystem())->remove(\dirname(__DIR__, 6).'/var/cache/'.CompatKernel::$cacheFolder);
    }

    /** The kernel stays up for the cases of the class: the container is the thing they read. */
    protected function tearDown(): void
    {
    }
}

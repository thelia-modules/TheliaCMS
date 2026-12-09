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

namespace TheliaCMS\Tests\Support;

/**
 * Where a file of the repository is (`Tests/Fixtures/`, `docs/`, `demo/`...), for a test of the module that reads a file
 * the archive of the bundle leaves out: the clone this test sits in, found from this file, never the installed bundle
 * (`BundleFiles`), which on an installation from Packagist has none of these folders.
 */
final class RepositoryFiles
{
    public static function root(): string
    {
        return \dirname(__DIR__, 3);
    }

    /**
     * Whether the module sits in the repository `openstudio-fr/cms-bundle` (the folder above it is the bundle): the
     * module is also a repository of its own, mirrored at the root of TheliaCMS, where the folders the repository
     * holds (`Tests/Fixtures/`, `docs/`, `demo/`) are not. A test that reads one of them skips itself there.
     */
    public static function available(): bool
    {
        return is_file(self::root().'/src/OpenStudioCmsBundle.php') && is_dir(self::root().'/thelia-module');
    }

    public static function path(string $relative): string
    {
        return self::root().'/'.ltrim($relative, '/');
    }
}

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

namespace TheliaCMS\Http\Admin;

use OpenStudio\CmsBundle\Http\Admin\AdminAssets;
use OpenStudio\CmsBundle\Http\Admin\AdminAssetSource;
use Symfony\Component\Filesystem\Exception\IOExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;
use Thelia\Model\ConfigQuery;
use TheliaCMS\Http\CoreUrls;
use TheliaCMS\TheliaCMS;

/**
 * A script or a stylesheet of the back office of the module, served as the
 * installed module holds it.
 *
 * `module_asset()` of the core copies an asset to the public directory the
 * first time a page asks for it and, outside debug mode, never again: after
 * an update of the module, the screens kept the scripts of the version
 * before. The copy is replaced here when it no longer matches its source,
 * by size or by date: the core's copy keeps the date of its source, so a
 * copy that is up to date costs two reads of the disk and nothing more.
 *
 * The scripts live in the folder of the bundle, not in the module: `module_asset()`, which only reads the folder of the
 * module, no longer finds them. This adapter copies them itself, under the folder the core used
 * (`<web>/<assets>/backOffice/default-twig/TheliaCMS/<path>`), and gives the address `module_asset()` gave.
 */
final readonly class TheliaAdminAssets implements AdminAssets
{
    private const SERVED_FOLDER = 'backOffice/default-twig';

    public function url(string $path): string
    {
        $relative = '/'.trim((string) ConfigQuery::read('asset_dir_from_web_root', 'assets'), '/').'/'
            .self::SERVED_FOLDER.'/'.TheliaCMS::getModuleCode().'/'.ltrim($path, '/');

        if (\defined('THELIA_WEB_DIR')) {
            $served = rtrim((string) \constant('THELIA_WEB_DIR'), '/').$relative;
            $source = AdminAssetSource::directory().'/'.$path;

            if (!self::refresh($source, $served)) {
                self::install($source, $served);
            }
        }

        $urls = CoreUrls::instance();

        return null === $urls ? $relative : $urls->absoluteUrl($relative);
    }

    public function version(string $path): string
    {
        return AdminAssetSource::versionOf($path);
    }

    /**
     * Replaces the served copy by its source when they differ, through a
     * file renamed into place, so a page asked for at the same moment reads
     * the old file or the new one, never half of one. A copy that cannot be
     * written is left as it is: the page still loads, with the old asset.
     *
     * @return bool whether the copy was replaced
     */
    public static function refresh(string $source, string $served): bool
    {
        if (!is_file($source) || !is_file($served)) {
            return false;
        }

        clearstatcache(true, $served);

        if (filesize($source) === filesize($served) && filemtime($source) === filemtime($served)) {
            return false;
        }

        $filesystem = new Filesystem();
        $next = $served.'.'.bin2hex(random_bytes(4)).'.tmp';

        try {
            // The copy takes the date of its source, which the next page compares.
            $filesystem->copy($source, $next, true);
            $filesystem->rename($next, $served, true);
        } catch (IOExceptionInterface) {
            $filesystem->remove($next);

            return false;
        }

        return true;
    }

    /**
     * The first copy of a source, when nothing is served yet. A source that is not there, or a folder that cannot be
     * written, leaves the address without a file: the page loads without the script.
     */
    private static function install(string $source, string $served): void
    {
        if (!is_file($source) || is_file($served)) {
            return;
        }

        $filesystem = new Filesystem();

        try {
            $filesystem->mkdir(\dirname($served));
            $filesystem->copy($source, $served, true);
        } catch (IOExceptionInterface) {
        }
    }
}

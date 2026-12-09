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

namespace TheliaCMS\Tests\Integration\Http;

use OpenStudio\CmsBundle\Http\Admin\AdminAssets;
use OpenStudio\CmsBundle\Tests\Contract\Http\AdminAssetsContract;
use OpenStudio\CmsBundle\Tests\Support\BundleFiles;
use TheliaCMS\Http\Admin\TheliaAdminAssets;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * The assets of the screens on Thelia: the adapter copies the script of the bundle under the public folder of the shop, at the address `module_asset()` gave.
 */
final class TheliaAdminAssetsTest extends AdminScreenTestCase
{
    use AdminAssetsContract;

    public function testTheAddressIsThePublicCopyOfTheFile(): void
    {
        $assets = $this->adminAssets();
        $served = rtrim(THELIA_WEB_DIR, '/').'/assets/backOffice/default-twig/TheliaCMS/assets/linked-pages.js';

        // The copy of an earlier run would hide an adapter that no longer copies.
        if (is_file($served)) {
            unlink($served);
        }

        self::assertFileDoesNotExist($served);

        $url = $assets->url('assets/linked-pages.js');

        self::assertStringContainsString('/assets/backOffice/default-twig/TheliaCMS/assets/linked-pages.js', $url);
        self::assertFileEquals(BundleFiles::path('templates/backOffice/default-twig/assets/linked-pages.js'), $served);
    }

    protected function adminAssets(): AdminAssets
    {
        // The core resolves the address of an asset for the template of the page being drawn: one has to be.
        $this->screen('/admin/cms/tags');

        // The adapter itself: the alias of the port is inlined into the services that ask for it.
        /** @var AdminAssets $assets */
        $assets = $this->getService(TheliaAdminAssets::class);

        return $assets;
    }
}

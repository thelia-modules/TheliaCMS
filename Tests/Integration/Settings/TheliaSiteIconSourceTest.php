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

namespace TheliaCMS\Tests\Integration\Settings;

use OpenStudio\CmsBundle\Settings\SiteIcon;
use OpenStudio\CmsBundle\Tests\Contract\Settings\SiteIconContract;
use Thelia\Model\ConfigQuery;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Settings\TheliaSiteIconSource;

/**
 * The icon of the site on Thelia: the name the store form writes to `favicon_file`, in the `store` folder
 * of the image library of the shop.
 */
final class TheliaSiteIconSourceTest extends IntegrationTestCase
{
    use SiteIconContract;

    private const string LIBRARY = 'var/cache/test/cms-site-icon-source';

    private string $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = THELIA_ROOT.self::LIBRARY.\DIRECTORY_SEPARATOR.'store';

        if (!is_dir($this->store)) {
            mkdir($this->store, 0o777, true);
        }

        ConfigQuery::write('images_library_path', self::LIBRARY);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->store.'/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->store);
        rmdir(\dirname($this->store));
        ConfigQuery::resetCache();

        parent::tearDown();
    }

    public function testWithoutALibraryFolderTheIconsAreInTheLocalMediaImagesStoreFolder(): void
    {
        ConfigQuery::write('images_library_path', '');

        self::assertSame(THELIA_LOCAL_DIR.'media'.\DIRECTORY_SEPARATOR.'images'.\DIRECTORY_SEPARATOR.'store', (new TheliaSiteIconSource())->directory());
    }

    protected function iconDirectory(): string
    {
        return $this->store;
    }

    protected function iconWith(?string $name): SiteIcon
    {
        ConfigQuery::write('favicon_file', $name ?? '');

        return new SiteIcon(new TheliaSiteIconSource());
    }
}

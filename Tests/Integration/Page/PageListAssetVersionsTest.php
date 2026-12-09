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

namespace TheliaCMS\Tests\Integration\Page;

use OpenStudio\CmsBundle\Http\Admin\AdminAssetSource;
use OpenStudio\CmsBundle\Page\Admin\PageFilters;
use OpenStudio\CmsBundle\Page\Admin\PageListPresenter;
use Thelia\Model\Lang;
use TheliaCMS\Http\Admin\TheliaAdminAssets;
use TheliaCMS\Locale\TheliaLanguages;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The scripts of the list are fetched again when they change: the version the presenter prints is the one the host reads
 * of the file itself. A version computed from a path that is one level short (the file moved under `src/`) is the hash
 * of a missing file, the same for every script, and no browser ever drops its copy.
 */
final class PageListAssetVersionsTest extends CmsIntegrationTestCase
{
    public function testEachScriptOfTheListPrintsTheVersionOfItsOwnFile(): void
    {
        $assets = $this->getService(TheliaAdminAssets::class);
        $context = $this->getService(PageListPresenter::class)->present(new PageFilters(search: 'anything'), TheliaLanguages::from(Lang::getDefaultLanguage()));

        $printed = [
            'assets/page-tree.js' => $context['tree_script_version'],
            'assets/page-drag.js' => $context['drag_script_version'],
            'assets/page-bulk.js' => $context['bulk']['script_version'],
            'assets/page-filters.js' => $context['filters']['script_version'],
        ];

        foreach ($printed as $path => $version) {
            self::assertSame($assets->version($path), $version, $path);
            self::assertMatchesRegularExpression('/^[0-9a-f]{12}$/', $version, $path);
            self::assertNotSame(substr(hash('xxh3', ''), 0, 12), $version, $path.': the hash of a file that is not there.');
        }
    }

    public function testTheVersionPrintedChangesWhenTheFileDoes(): void
    {
        $file = AdminAssetSource::directory().'/assets/page-tree.js';
        $modified = filemtime($file);
        self::assertNotFalse($modified);
        $before = $this->present()['tree_script_version'];

        try {
            touch($file, $modified + 10);
            clearstatcache(true, $file);

            self::assertNotSame($before, $this->present()['tree_script_version']);
        } finally {
            touch($file, $modified);
        }

        self::assertSame($before, $this->present()['tree_script_version'], 'Back to the date of the file: back to its version.');
    }

    /**
     * @return array<string, mixed>
     */
    private function present(): array
    {
        return $this->getService(PageListPresenter::class)->present(new PageFilters(), TheliaLanguages::from(Lang::getDefaultLanguage()));
    }
}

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

use OpenStudio\CmsBundle\Page\Document\PageDocumentStorage;
use OpenStudio\CmsBundle\Settings\SiteFonts;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The files the site keeps outside the database go under the local directory
 * of the Thelia host, where the module always put them: the services of the
 * container are given those directories by `TheliaCMS::configureServices()`.
 */
final class SiteLocalDirectoriesTest extends CmsIntegrationTestCase
{
    public function testThePageDocumentsAreKeptUnderTheLocalDirectoryOfTheHost(): void
    {
        $storage = $this->getService(PageDocumentStorage::class);

        self::assertSame(THELIA_LOCAL_DIR.'media/documents/cms-page/', $storage->directory());
        self::assertSame(THELIA_LOCAL_DIR.'media/documents/cms-page/fiche-0123abcd.pdf', $storage->path('fiche-0123abcd.pdf'));
    }

    public function testTheFontsAreKeptUnderTheLocalDirectoryOfTheHost(): void
    {
        $fonts = $this->getService(SiteFonts::class);
        $directory = THELIA_LOCAL_DIR.'media/cms-fonts';
        $name = 'directory-test-'.bin2hex(random_bytes(4)).'.woff2';
        $source = tempnam(sys_get_temp_dir(), 'cms-font-');
        file_put_contents($source, 'wOF2'.str_repeat("\0", 32));

        try {
            $stored = $fonts->store(new UploadedFile($source, $name, null, \UPLOAD_ERR_OK, true));

            self::assertFileExists($directory.'/'.$stored);
            self::assertSame($directory.'/'.$stored, $fonts->path($stored));
        } finally {
            if (isset($stored)) {
                $fonts->delete($stored);
            }

            @unlink($source);
        }
    }
}

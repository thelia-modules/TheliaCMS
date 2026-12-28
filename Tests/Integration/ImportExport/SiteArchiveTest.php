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

namespace TheliaCMS\Tests\Integration\ImportExport;

use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Tests\Contract\ImportExport\SiteArchiveContract;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaLibrary\TheliaLibrary;

/**
 * Outside the transaction of the suite, as ImportSimulationTest: what the test wrote is deleted afterwards.
 */
final class SiteArchiveTest extends CmsIntegrationTestCase
{
    use SiteArchiveContract;
    use TransfersATheliaSite;

    private const array TABLES = ['cms_page', 'library_image', 'cms_imported_media'];

    protected bool $useTransaction = false;

    /** @var array<string, int> */
    private array $last = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::TABLES as $table) {
            $this->last[$table] = (int) $this->rowsOfTheSite('SELECT COALESCE(MAX(id), 0) AS last FROM '.$table)[0]['last'];
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->rowsOfTheSite('SELECT id FROM library_image WHERE id > '.$this->last['library_image']) as $image) {
            $this->serviceOfTheSite(MediaLibrary::class)->delete((int) $image['id']);
        }

        $this->writeOnTheSite(\sprintf("DELETE FROM rewriting_url WHERE view = 'cmspage' AND view_id > %d", $this->last['cms_page']));
        $this->writeOnTheSite('DELETE FROM cms_imported_media WHERE id > '.$this->last['cms_imported_media']);
        $this->writeOnTheSite('DELETE FROM cms_page WHERE id > '.$this->last['cms_page']);
        $this->forgetWhatIsInMemory();

        parent::tearDown();
    }

    protected function mediaDirectory(): string
    {
        return TheliaLibrary::getImageDirectory();
    }

    protected function forgetTheAddressesOf(int $pageId): void
    {
        $this->writeOnTheSite("DELETE FROM rewriting_url WHERE view = 'cmspage' AND view_id = ".$pageId);
    }
}

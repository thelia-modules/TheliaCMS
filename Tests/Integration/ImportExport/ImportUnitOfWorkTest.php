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

use OpenStudio\CmsBundle\Tests\Contract\ImportExport\ImportUnitOfWorkContract;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The import is one unit of work: the pages, their texts, their contents, their search rows and their addresses go
 * through the storage on the connection of the transaction the importer opens, so a file that fails halfway leaves the
 * site as it was (lot J2b2). Played outside the transaction of the suite, so that the commit and the rollback are real;
 * what the import made is deleted afterwards.
 */
final class ImportUnitOfWorkTest extends CmsIntegrationTestCase
{
    use ImportUnitOfWorkContract;
    use TransfersATheliaSite;

    protected bool $useTransaction = false;

    private int $lastPageBefore = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lastPageBefore = (int) $this->getPropelConnection()->query('SELECT COALESCE(MAX(id), 0) FROM cms_page')->fetchColumn();
    }

    protected function tearDown(): void
    {
        $connection = $this->getPropelConnection();
        $connection->exec(\sprintf("DELETE FROM rewriting_url WHERE view IN ('cmspage', 'cms-page') AND view_id > %d", $this->lastPageBefore));
        $connection->exec(\sprintf('DELETE FROM cms_page WHERE id > %d', $this->lastPageBefore));

        parent::tearDown();
    }

    protected function isAnAddress(string $address): bool
    {
        return [] !== $this->rowsOfTheSite(\sprintf("SELECT id FROM rewriting_url WHERE url = '%s'", $address));
    }
}

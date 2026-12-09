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

use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\PageTagWriter;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Tests\Contract\Page\PublishedPagesContract;
use TheliaCMS\Model\Map\CmsPageContentTableMap;
use TheliaCMS\Model\Map\CmsPageTableMap;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * What the theme reads of the pages online, on Thelia: the contract of the core, played on the Propel storage.
 * `PageTemplateTest` and `PageTagTest` keep the cases of the same names that read the models.
 */
final class PublishedPagesContractTest extends CmsIntegrationTestCase
{
    use PublishedPagesContract;

    protected function pageTypeWriter(): PageTypeWriter
    {
        return $this->getService(PageTypeWriter::class);
    }

    protected function pageWriter(): CmsPageWriter
    {
        return $this->writer();
    }

    protected function pageTags(): PageTagWriter
    {
        return $this->getService(PageTagWriter::class);
    }

    protected function publishedPages(): PublishedPageRepository
    {
        return $this->getService(PublishedPageRepository::class);
    }

    protected function datePagePublication(int $page, string $at): void
    {
        $this->getPropelConnection()->exec(\sprintf("UPDATE cms_page_content SET published_at = '%s' WHERE page_id = %d", $at, $page));
        CmsPageTableMap::clearInstancePool();
        CmsPageContentTableMap::clearInstancePool();
    }
}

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

namespace TheliaCMS\Tests\Integration\Page\Document;

use OpenStudio\CmsBundle\Page\Document\PageDocuments;
use OpenStudio\CmsBundle\Page\Document\PageDocumentText;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageDocumentsContract;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Page\Document\PropelPageDocuments;

/**
 * The files of the pages on Thelia: rows of `cms_page_document` and of its
 * translations through the Propel models of the module, on a connection that
 * spells out four-byte characters.
 *
 * Without the instance pool of Propel: a read would otherwise give back the
 * object written, whatever the table holds.
 */
final class PropelPageDocumentsTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use PageDocumentsContract;

    protected function setUp(): void
    {
        parent::setUp();

        Propel::disableInstancePooling();
    }

    protected function tearDown(): void
    {
        Propel::enableInstancePooling();

        parent::tearDown();
    }

    public function testFourByteCharactersAreSpelledOutInTheTable(): void
    {
        $id = $this->documents()->add($this->aPage(), $this->storedName('spelled'), 'spelled.pdf', 'application/pdf', 1, 1, ['fr_FR' => new PageDocumentText('Plan 📷')]);

        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT title FROM cms_page_document_i18n WHERE id = ?');
        $statement->execute([$id]);

        self::assertSame('Plan &#128247;', $statement->fetchColumn());
    }

    protected function documents(): PageDocuments
    {
        return new PropelPageDocuments();
    }

    protected function aPage(): int
    {
        $page = (new CmsPage())->setParent(0)->setPosition(0)->setVisible(1)->setPageType('default');
        $page->save();

        return (int) $page->getId();
    }

    protected function storedDates(int $documentId): array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT created_at, updated_at FROM cms_page_document WHERE id = ?');
        $statement->execute([$documentId]);
        $row = $statement->fetch(\PDO::FETCH_NUM);
        self::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }

    protected function storedTextRows(int $documentId): int
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT COUNT(*) FROM cms_page_document_i18n WHERE id = ?');
        $statement->execute([$documentId]);

        return (int) $statement->fetchColumn();
    }
}

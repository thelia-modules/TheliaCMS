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

use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Page\Storage\PageRevisionRows;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageRevisionRowsContract;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Page\PropelPageRevisionRows;

/**
 * The versions of the pages on Thelia, through the Propel model of `cms_page_revision`.
 *
 * Without the instance pool of Propel: a read would otherwise give back the object written, whatever the
 * table holds.
 */
final class PropelPageRevisionRowsTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use PageRevisionRowsContract;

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
        $page = $this->aPage();
        $this->revisionRows()->add($page, 'fr_FR', new ContentSnapshot("{\"t\":\"\u{1F4F7}\"}", null, null), null, null);

        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT document FROM cms_page_revision WHERE page_id = ?');
        $statement->execute([$page]);

        self::assertSame('{"t":"&#128247;"}', $statement->fetchColumn());
    }

    /**
     * A Thelia site stores the revisions of an `utf8mb3` connection as numeric references: every reading gives
     * the characters back. The row is written as such a site stores it.
     */
    public function testAStoredReferenceReadsAsTheCharacterItStandsFor(): void
    {
        $page = $this->aPage();
        $this->revisionRows()->add($page, 'fr_FR', new ContentSnapshot('{}', '<p></p>', '{}'), 'draft', null);
        Propel::getConnection('TheliaMain')->prepare('UPDATE cms_page_revision SET document = ?, html = ?, provenance = ? WHERE page_id = ?')
            ->execute(['{"t":"Hi &#128512;"}', '<p>&#128512;</p>', '{"m":"&#128247;"}', $page]);

        $revision = $this->revisionRows()->revisions($page, 'fr_FR', 'draft')[0];

        self::assertSame("{\"t\":\"Hi \u{1F600}\"}", $revision->snapshot->document);
        self::assertSame("<p>\u{1F600}</p>", $revision->snapshot->html);
        self::assertSame("{\"m\":\"\u{1F4F7}\"}", $revision->snapshot->provenance);
        self::assertSame("<p>\u{1F600}</p>", $this->revisionRows()->find($page, 'fr_FR', 'draft', $revision->id)?->snapshot->html);
    }

    /** The key of the table, not the code: the revisions of a page go with it. */
    public function testTheRevisionsGoWithTheirPage(): void
    {
        $page = $this->aPage();
        $other = $this->aPage();
        $this->revisionRows()->add($page, 'fr_FR', new ContentSnapshot('a', null, null), null, null);
        $this->revisionRows()->add($page, 'en_US', new ContentSnapshot('b', null, null), 'draft', null);
        $this->revisionRows()->add($other, 'fr_FR', new ContentSnapshot('c', null, null), null, null);

        Propel::getConnection('TheliaMain')->prepare('DELETE FROM cms_page WHERE id = ?')->execute([$page]);

        self::assertSame([], $this->revisionRows()->revisions($page, 'fr_FR', null));
        self::assertSame([], $this->revisionRows()->revisions($page, 'en_US', 'draft'));
        self::assertCount(1, $this->revisionRows()->revisions($other, 'fr_FR', null));
    }

    protected function revisionRows(): PageRevisionRows
    {
        return new PropelPageRevisionRows();
    }

    protected function aPage(): int
    {
        $page = (new CmsPage())->setParent(0)->setPosition(0)->setVisible(1)->setPageType('default');
        $page->save();

        return (int) $page->getId();
    }

    protected function storedRevisionDates(int $id): array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT created_at, updated_at FROM cms_page_revision WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch(\PDO::FETCH_NUM);
        self::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }

    protected function storedRevisionAuthor(int $id): ?int
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT created_by FROM cms_page_revision WHERE id = ?');
        $statement->execute([$id]);
        $value = $statement->fetchColumn();

        return null === $value || false === $value ? null : (int) $value;
    }
}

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

use OpenStudio\CmsBundle\Page\PageTagExistsException;
use OpenStudio\CmsBundle\Page\Storage\PageTagRows;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageTagRowsContract;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Model\Map\CmsPageTableMap;
use TheliaCMS\Page\PropelPageTagRows;

/**
 * The tags on Thelia, through the Propel model of `cms_tag`.
 *
 * Without the instance pool of Propel: a read would otherwise give back the object written, whatever the table
 * holds.
 */
final class PropelPageTagRowsTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use PageTagRowsContract;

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

    /** The model of the tag carries no guard of four-byte characters: the connection of the test carries them. */
    public function testFourByteCharactersAreStoredAsTheyAre(): void
    {
        $tag = $this->pageTagRows()->add('Étiquette 📷', null, null);

        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT name FROM cms_tag WHERE id = ?');
        $statement->execute([$tag->id]);

        self::assertSame('Étiquette 📷', $statement->fetchColumn());
    }

    /** The instance pool of a site is on: a refused rename leaves no other name in it for the rest of the request. */
    public function testARefusedRenameLeavesTheNameInTheInstancePoolAsItWas(): void
    {
        $tag = $this->pageTagRows()->add('Étiquette restée', null, null);
        $other = $this->pageTagRows()->add('Étiquette prise', null, null);
        Propel::enableInstancePooling();

        try {
            $this->pageTagRows()->rename($tag->id, $other->name);
            self::fail('The name of another tag was taken.');
        } catch (PageTagExistsException) {
        }

        self::assertSame('Étiquette restée', $this->pageTagRows()->find($tag->id)?->name);
    }

    /** The key of `cms_page`, not the port: the pages that carried a deleted tag carry none. */
    public function testDeletingATagDetachesItsPagesByTheKeyOfTheColumn(): void
    {
        $tag = $this->pageTagRows()->add('Étiquette détachée', null, null);
        $other = $this->pageTagRows()->add('Étiquette gardée', null, null);
        $page = (new CmsPage())->setParent(0)->setPosition(0)->setVisible(1)->setPageType('default')->setTagId($tag->id);
        $page->save();
        $kept = (new CmsPage())->setParent(0)->setPosition(0)->setVisible(1)->setPageType('default')->setTagId($other->id);
        $kept->save();

        $this->pageTagRows()->delete($tag->id);
        CmsPageTableMap::clearInstancePool();

        self::assertNull(CmsPageQuery::create()->findPk($page->getId())?->getTagId());
        self::assertSame($other->id, CmsPageQuery::create()->findPk($kept->getId())?->getTagId());
    }

    /** The instance pool of a site is on: a page read before the deletion no longer carries the tag the key detached. */
    public function testAPageReadBeforeTheDeletionOfItsTagCarriesNoneAfterIt(): void
    {
        $tag = $this->pageTagRows()->add('Étiquette lue avant', null, null);
        $page = (new CmsPage())->setParent(0)->setPosition(0)->setVisible(1)->setPageType('default')->setTagId($tag->id);
        $page->save();
        Propel::enableInstancePooling();

        $before = CmsPageQuery::create()->findPk($page->getId());
        self::assertNotNull($before);
        self::assertSame($tag->id, $before->getTagId());

        $this->pageTagRows()->delete($tag->id);

        $after = CmsPageQuery::create()->findPk($page->getId());
        self::assertNotNull($after);
        self::assertNull($after->getTagId());
    }

    /** The index of the table, not a check of the adapter: only it refuses the second tag. */
    public function testTheIndexOfTheNameIsWhatRefusesASecondTag(): void
    {
        $this->pageTagRows()->add('Étiquette unique', null, null);

        $this->expectException(PageTagExistsException::class);

        $this->pageTagRows()->add('ETIQUETTE UNIQUE', null, null);
    }

    /** A name too long for its column is an error of the database, never told as a name already taken. */
    public function testANameTooLongForTheColumnIsAnErrorNotATakenName(): void
    {
        $thrown = null;

        try {
            $this->pageTagRows()->add(str_repeat('é', 101), null, null);
        } catch (\Throwable $throwable) {
            $thrown = $throwable;
        }

        self::assertNotNull($thrown, 'A name longer than the column was stored.');
        self::assertNotInstanceOf(PageTagExistsException::class, $thrown, 'A name too long was told as taken.');
    }

    protected function pageTagRows(): PageTagRows
    {
        return new PropelPageTagRows();
    }

    protected function storedTagDates(int $id): array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT created_at, updated_at FROM cms_tag WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch(\PDO::FETCH_NUM);
        self::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }
}

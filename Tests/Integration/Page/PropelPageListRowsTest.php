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

use OpenStudio\CmsBundle\Page\Admin\PageSort;
use OpenStudio\CmsBundle\Page\Admin\PageStatus;
use OpenStudio\CmsBundle\Page\Storage\PageListCriteria;
use OpenStudio\CmsBundle\Page\Storage\PageListRows;
use OpenStudio\CmsBundle\Page\Storage\PageListSql;
use OpenStudio\CmsBundle\Page\Storage\PagePlace;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageListRowsContract;
use Propel\Runtime\Map\TableMap;
use Propel\Runtime\Propel;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageContent;
use TheliaCMS\Model\CmsPageI18n;
use TheliaCMS\Page\PropelPageListRows;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Page\PropelPageTagRows;
use TheliaCMS\Tests\Integration\CountsStatements;

/**
 * The list of the back office on Thelia: the statements of the port run on the connection of the models, the rows of
 * the cases written by the models (which spell four-byte characters out) and by SQL for the stored form.
 *
 * Without the instance pool of Propel for the contract: the list reads by SQL and never gives an object back, and the
 * pool would give back the object a case wrote.
 */
final class PropelPageListRowsTest extends IntegrationTestCase
{
    use CountsStatements;
    use PageListRowsContract;

    private int $lastTag = 0;

    private int $lastAuthor = 0;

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

    /** The models spell four-byte characters out: the list decodes what it reads, and spells the search out to find it. */
    public function testFourByteCharactersAreStoredAsReferencesAndReadAsCharacters(): void
    {
        $parent = $this->storePage(['page_type' => 'bytes-list-contract']);
        $id = $this->storePage(['page_type' => 'bytes-list-contract', 'parent' => $parent]);
        $this->storeTexts($id, 'fr_FR', ['title' => "T\u{1F600}"]);
        $this->storeTexts($parent, 'fr_FR', ['title' => "P\u{1F600}"]);
        $this->storeContent($id, 'fr_FR', ['draft_html' => "<p>\u{1F600}</p>", 'published_html' => "<p>\u{1F600}</p>", 'published_at' => '2026-03-04 10:20:30']);
        $other = $this->storePage(['page_type' => 'bytes-list-contract']);
        $this->storeTexts($other, 'en_US', ['title' => "Other \u{1F600}"]);
        $titles = Propel::getConnection('TheliaMain')->prepare('SELECT title FROM cms_page_i18n WHERE id = ? AND locale = ?');
        $titles->execute([$id, 'fr_FR']);
        $criteria = new PageListCriteria(now: new \DateTimeImmutable(), search: "T\u{1F600}", pageType: 'bytes-list-contract');

        self::assertSame('T&#128512;', $titles->fetchColumn(), 'The raw table holds the reference.');
        self::assertSame("T\u{1F600}", $this->pageListRows()->matching('fr_FR', $criteria, 0, 10)[0]->texts->title);
        self::assertSame(1, $this->pageListRows()->countMatching('fr_FR', $criteria));
        self::assertSame("T\u{1F600}", $this->pageListRows()->tree('fr_FR', [$parent])[$parent][0]->texts->title);
        self::assertSame("<p>\u{1F600}</p>", $this->pageListRows()->contentsOf([$id], 'fr_FR')[$id]->draftHtml);
        self::assertSame("Other \u{1F600}", $this->pageListRows()->titlesInOtherLanguages([$other], 'fr_FR')[$other]);
        $binned = $this->storePage(['page_type' => 'bytes-list-contract', 'deleted_at' => '2026-01-01 00:00:00']);
        $this->storeTexts($binned, 'fr_FR', ['title' => "B\u{1F600}"]);
        $titleInTheBin = $this->pageListRows()->binned('fr_FR', "\u{1F600}");
        self::assertSame($binned, $titleInTheBin[array_key_last($titleInTheBin)]->page->id, 'The bin finds a four-byte character as the list does.');
        self::assertSame("B\u{1F600}", $titleInTheBin[array_key_last($titleInTheBin)]->texts->title);
        self::assertSame("P\u{1F600}", $this->pageListRows()->ancestorTitles([$id], 'fr_FR')[$parent]['title']);
    }

    /** Every gesture is one read whatever the number of pages it names, and none reads when it is given nothing. */
    public function testEveryGestureCostsOneStatementWhateverTheNumberOfPages(): void
    {
        $parent = $this->storePage(['page_type' => self::LIST_TYPE]);
        $ids = [];

        foreach (range(1, 6) as $position) {
            $ids[] = $id = $this->storePage(['page_type' => self::LIST_TYPE, 'parent' => $parent, 'position' => $position]);
            $this->storeTexts($id, 'en_US', ['title' => 'Page '.$position]);
            $this->storeContent($id, 'fr_FR', ['published_at' => '2026-01-01 00:00:00']);
        }

        $every = new PageListCriteria(now: new \DateTimeImmutable(), search: 'Page', sort: PageSort::Modified, pageType: self::LIST_TYPE, statuses: [PageStatus::Draft]);

        self::assertSame(1, $this->statementsFor(fn () => $this->pageListRows()->tree('fr_FR', [0, $parent])));
        self::assertSame(1, $this->statementsFor(fn () => $this->pageListRows()->matching('fr_FR', $every, 0, 50)));
        self::assertSame(1, $this->statementsFor(fn () => $this->pageListRows()->countMatching('fr_FR', $every)));
        self::assertSame(1, $this->statementsFor(fn () => $this->pageListRows()->contentsOf($ids, 'fr_FR')));
        self::assertSame(1, $this->statementsFor(fn () => $this->pageListRows()->titlesInOtherLanguages($ids, 'fr_FR')));
        self::assertSame(2, $this->statementsFor(fn () => $this->pageListRows()->ancestorTitles($ids, 'fr_FR')), 'One per level: the pages, then their parent, which is under the root of the site.');
        self::assertSame(1, $this->statementsFor(fn () => $this->pageListRows()->ancestorTitles([$parent, ...$ids], 'fr_FR')), 'A page above that is given too is read once: one level.');
        self::assertSame(0, $this->statementsFor(fn () => $this->pageListRows()->ancestorTitles([0], 'fr_FR')), 'The root of the site is no page: nothing to read.');
        self::assertSame(
            array_fill(0, 11, 1),
            [
                $this->statementsFor(fn () => $this->pageListRows()->binned('fr_FR', 'Page')),
                $this->statementsFor(fn () => $this->pageListRows()->countInTrash()),
                $this->statementsFor(fn () => $this->pageListRows()->countLive()),
                $this->statementsFor(fn () => $this->pageListRows()->statusCounts('fr_FR', new \DateTimeImmutable())),
                $this->statementsFor(fn () => $this->pageListRows()->childCounts()),
                $this->statementsFor(fn () => $this->pageListRows()->authors()),
                $this->statementsFor(fn () => $this->pageListRows()->idsOfTag(1)),
                $this->statementsFor(fn () => $this->pageListRows()->idsOfType(self::LIST_TYPE)),
                $this->statementsFor(fn () => $this->pageListRows()->countsByTag()),
                $this->statementsFor(fn () => $this->pageListRows()->countsByType()),
                $this->statementsFor(fn () => $this->pageListRows()->modelIdsByType()),
            ],
            'The counters, the bin, the authors and the pages of a tag or of a type are one statement each, whatever the number of pages.',
        );
        self::assertSame(0, $this->statementsFor(fn () => $this->pageListRows()->tree('fr_FR', [])));
        self::assertSame(0, $this->statementsFor(fn () => $this->pageListRows()->contentsOf([], 'fr_FR')));
        self::assertSame(0, $this->statementsFor(fn () => $this->pageListRows()->titlesInOtherLanguages([], 'fr_FR')));
        self::assertSame(0, $this->statementsFor(fn () => $this->pageListRows()->ancestorTitles([], 'fr_FR')));
    }

    /** The name of an account of Thelia is its first and last names, trimmed; its login when it has neither; none when the account is gone. */
    public function testTheNameOfAnAuthorIsHisFirstAndLastNamesOrHisLogin(): void
    {
        $both = $this->anAdministrator('Jean', 'Dupont', 'jean-list-'.uniqid());
        $first = $this->anAdministrator('Léa', '', 'lea-list-'.uniqid());
        $last = $this->anAdministrator('', 'Martin', 'martin-list-'.uniqid());
        $loginName = 'login-list-'.uniqid();
        $login = $this->anAdministrator('', '', $loginName);

        foreach ([$both, $first, $last, $login, $login + 100000] as $author) {
            $this->storePage(['page_type' => 'author-list-contract', 'updated_by' => $author]);
        }

        $authors = $this->pageListRows()->authors();

        self::assertSame(['Jean Dupont', 'Léa', 'Martin', $loginName, null], [$authors[$both], $authors[$first], $authors[$last], $authors[$login], $authors[$login + 100000]]);
    }

    /**
     * A site come from Thelia 2 can keep its table of accounts in utf8mb3, where `COLLATE utf8mb4_general_ci` alone
     * is refused (error 1253): the authors are still read, in the order of the collation, not of the bytes.
     */
    public function testTheAuthorsAreReadFromATableOfAccountsKeptInUtf8mb3(): void
    {
        $connection = Propel::getConnection();
        $connection->exec('CREATE TEMPORARY TABLE `cms_test_accounts_mb3` (`id` INT NOT NULL PRIMARY KEY, `login` VARCHAR(64) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL)');

        try {
            $zoe = 2147480001;
            $albert = 2147480002;
            $connection->exec("INSERT INTO `cms_test_accounts_mb3` (`id`, `login`) VALUES ({$zoe}, 'Zoe'), ({$albert}, 'albert')");
            $this->storePage(['page_type' => 'author-mb3', 'updated_by' => $zoe]);
            $this->storePage(['page_type' => 'author-mb3', 'updated_by' => $albert]);

            [$sql, $bindings] = PageListSql::authors('cms_test_accounts_mb3', '`author`.`login`');
            $statement = $connection->prepare($sql);
            $statement->execute($bindings);

            $names = [];

            foreach ($statement->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                if (\in_array((int) $row['id'], [$zoe, $albert], true)) {
                    $names[] = $row['name'];
                }
            }

            self::assertSame(['albert', 'Zoe'], $names, 'The names come in the order of utf8mb4_general_ci, the lowercase "albert" before "Zoe".');
        } finally {
            $connection->exec('DROP TEMPORARY TABLE IF EXISTS `cms_test_accounts_mb3`');
        }
    }

    protected function pageListRows(): PageListRows
    {
        return new PropelPageListRows();
    }

    protected function storePage(array $columns = []): int
    {
        $page = new CmsPage();
        $page->fromArray($columns, TableMap::TYPE_FIELDNAME);
        $page->save();
        $this->clearDates('cms_page', 'id', (int) $page->getId(), $columns);

        return (int) $page->getId();
    }

    protected function storeTexts(int $pageId, string $locale, array $columns): void
    {
        $texts = new CmsPageI18n();
        $texts->fromArray(['id' => $pageId, 'locale' => $locale] + $columns, TableMap::TYPE_FIELDNAME);
        $texts->save();
    }

    protected function storeContent(int $pageId, string $locale, array $columns): void
    {
        $content = new CmsPageContent();
        $content->fromArray(['page_id' => $pageId, 'locale' => $locale] + $columns, TableMap::TYPE_FIELDNAME);
        $content->save();
        $this->clearDates('cms_page_content', 'id', (int) $content->getId(), $columns);
    }

    /**
     * The timestampable behaviour of the models gives a date back to a column set to null: a case that wants none
     * clears it by SQL after the save.
     *
     * @param array<string, int|string|null> $columns
     */
    private function clearDates(string $table, string $key, int $id, array $columns): void
    {
        foreach (['created_at', 'updated_at'] as $column) {
            if (\array_key_exists($column, $columns) && null === $columns[$column]) {
                Propel::getConnection('TheliaMain')->prepare('UPDATE '.$table.' SET '.$column.' = NULL WHERE '.$key.' = ?')->execute([$id]);
            }
        }
    }

    protected function aTag(): int
    {
        return (new PropelPageTagRows())->add('Étiquette de liste '.++$this->lastTag.uniqid(), null, null)->id;
    }

    protected function anAuthor(string $name): int
    {
        return $this->anAdministrator($name, '', 'contract-'.++$this->lastAuthor.uniqid());
    }

    /** An account of Thelia: the name is its first and last names, or its login when it has neither. */
    private function anAdministrator(string $firstname, string $lastname, string $login): int
    {
        $connection = Propel::getConnection('TheliaMain');
        $connection->prepare('INSERT INTO admin (firstname, lastname, login, password, locale, email, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())')
            ->execute([$firstname, $lastname, $login, 'x', 'fr_FR', $login.'@example.test']);

        return (int) $connection->lastInsertId();
    }

    protected function moveUnder(int $pageId, int $parent): void
    {
        (new PropelPageRows())->arrange([new PagePlace($pageId, $parent, 0)], null);
    }
}

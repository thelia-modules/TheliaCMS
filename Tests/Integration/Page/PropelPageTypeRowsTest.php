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

use OpenStudio\CmsBundle\Page\Storage\PageTypeDescription;
use OpenStudio\CmsBundle\Page\Storage\PageTypeRows;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageTypeRowsContract;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Page\PropelPageTypeRows;

/**
 * The page types on Thelia, through the Propel models of `cms_page_type` and `cms_page_type_i18n`.
 *
 * Without the instance pool of Propel: a read would otherwise give back the object written, whatever the table
 * holds.
 */
final class PropelPageTypeRowsTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use PageTypeRowsContract;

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
        $id = $this->pageTypeRows()->describe('contract-spelled', 'fr_FR', 'Titre 📷', 'Description 📷', new PageTypeDescription('Brief 📷', 'Ton 📷', 'Public 📷', 'Règle 📷', '[{"label":"📷"}]'));

        self::assertSame(
            ['Brief &#128247;', 'Ton &#128247;', 'Public &#128247;', 'Règle &#128247;', '[{"label":"&#128247;"}]'],
            $this->row('SELECT brief, brief_tone, brief_audience, instructions, fields FROM cms_page_type WHERE id = ?', $id),
        );
        self::assertSame(['Titre &#128247;', 'Description &#128247;'], $this->row('SELECT title, description FROM cms_page_type_i18n WHERE id = ?', $id));
    }

    /**
     * A Thelia site stores the page types of an `utf8mb3` connection as numeric references: every reading gives the
     * characters back, the ones that pass the model by (`fieldsOf()`) included. The row is written as such a site
     * stores it.
     */
    public function testAStoredReferenceReadsAsTheCharacterItStandsFor(): void
    {
        $id = $this->pageTypeRows()->describe('contract-stored', 'fr_FR', 'x', 'x', new PageTypeDescription('x', 'x', 'x', 'x', '[]'));
        $statement = Propel::getConnection('TheliaMain')->prepare('UPDATE cms_page_type SET brief = ?, brief_tone = ?, brief_audience = ?, instructions = ?, fields = ? WHERE id = ?');
        $statement->execute(['Brief &#128512;', 'ton &#128512;', 'public &#128512;', 'règle &#128512;', '[{"label":"&#128247;"}]', $id]);
        Propel::getConnection('TheliaMain')->prepare('UPDATE cms_page_type_i18n SET title = ?, description = ? WHERE id = ?')->execute(['Titre &#128512;', 'Description &#128512;', $id]);

        $type = $this->pageTypeRows()->type('contract-stored');

        self::assertNotNull($type);
        self::assertSame("Brief \u{1F600}", $type->brief);
        self::assertSame("ton \u{1F600}", $type->briefTone);
        self::assertSame("public \u{1F600}", $type->briefAudience);
        self::assertSame("règle \u{1F600}", $type->instructions);
        self::assertSame("[{\"label\":\"\u{1F4F7}\"}]", $type->fields);
        self::assertSame("Titre \u{1F600}", $type->titleIn('fr_FR'));
        self::assertSame("Description \u{1F600}", $type->descriptionIn('fr_FR'));
        self::assertSame("[{\"label\":\"\u{1F4F7}\"}]", $this->pageTypeRows()->fieldsOf('contract-stored'), 'Read alone, past the model: decoded all the same.');
    }

    public function testACodeStoredAsAReferenceIsNotADifferentCodeOnceRead(): void
    {
        $this->pageTypeRows()->add('contract-code');
        Propel::getConnection('TheliaMain')->prepare('UPDATE cms_page_type SET code = ? WHERE code = ?')->execute(['contract-&#128512;', 'contract-code']);

        self::assertContains("contract-\u{1F600}", $this->pageTypeRows()->codes(), 'The list of codes is read past the model too.');
    }

    /** The index of the table, not the code: the second type of a code is not stored. */
    public function testTheIndexOfTheCodeIsWhatRefusesASecondType(): void
    {
        $this->pageTypeRows()->add('contract-unique');

        self::assertNull($this->pageTypeRows()->add('CONTRACT-UNIQUE'));
        self::assertSame(1, $this->rowCount('SELECT COUNT(*) FROM cms_page_type WHERE code = ?', 'contract-unique'));
    }

    /** A code too long for its column is an error of the database, never told as a code already held. */
    public function testACodeTooLongForTheColumnIsAnErrorNotAHeldCode(): void
    {
        $this->expectException(\Throwable::class);

        $this->pageTypeRows()->add(str_repeat('a', 51));
    }

    protected function pageTypeRows(): PageTypeRows
    {
        return new PropelPageTypeRows();
    }

    protected function storedTypeDates(int $id): array
    {
        return $this->row('SELECT created_at, updated_at FROM cms_page_type WHERE id = ?', $id);
    }

    protected function storedTypeTextRows(int $id): int
    {
        return $this->rowCount('SELECT COUNT(*) FROM cms_page_type_i18n WHERE id = ?', $id);
    }

    /**
     * @return list<string>
     */
    private function row(string $sql, int $id): array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare($sql);
        $statement->execute([$id]);
        $row = $statement->fetch(\PDO::FETCH_NUM);
        self::assertIsArray($row);

        return array_map('strval', array_values($row));
    }

    private function rowCount(string $sql, int|string $value): int
    {
        $statement = Propel::getConnection('TheliaMain')->prepare($sql);
        $statement->execute([$value]);

        return (int) $statement->fetchColumn();
    }
}

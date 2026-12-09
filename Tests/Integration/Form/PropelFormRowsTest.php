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

namespace TheliaCMS\Tests\Integration\Form;

use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Form\Storage\FormValues;
use OpenStudio\CmsBundle\Tests\Contract\Form\FormRowsContract;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Form\PropelFormRows;
use TheliaCMS\Tests\Integration\CountsStatements;

final class PropelFormRowsTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use CountsStatements;
    use FormRowsContract;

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

    public function testNoIdAsksNoStatementAndSeveralAreOneStatement(): void
    {
        $form = $this->formRows()->addForm(new FormValues($this->aCode()));

        self::assertSame(0, $this->statementsFor(fn () => $this->formRows()->liveFormIds([])));
        self::assertSame(1, $this->statementsFor(fn () => $this->formRows()->liveFormIds([$form, 987654, $form + 1])));
    }

    protected function formRows(): FormRows
    {
        return new PropelFormRows();
    }

    protected function storedFormDates(int $formId): array
    {
        return $this->dates('cms_form', $formId);
    }

    protected function storedFieldDates(int $fieldId): array
    {
        return $this->dates('cms_form_field', $fieldId);
    }

    protected function storedFormTextRows(int $formId): int
    {
        return $this->rowCount('SELECT COUNT(*) FROM cms_form_i18n WHERE id = ?', $formId);
    }

    protected function storedFieldTextRows(int $fieldId): int
    {
        return $this->rowCount('SELECT COUNT(*) FROM cms_form_field_i18n WHERE id = ?', $fieldId);
    }

    protected function storedFieldRows(int $formId): int
    {
        return $this->rowCount('SELECT COUNT(*) FROM cms_form_field WHERE form_id = ?', $formId);
    }

    protected function storedTotals(): array
    {
        $connection = Propel::getConnection('TheliaMain');

        return [(int) $connection->query('SELECT COUNT(*) FROM cms_form')->fetchColumn(), (int) $connection->query('SELECT COUNT(*) FROM cms_form_field')->fetchColumn()];
    }

    protected function eraseFormRow(int $formId): void
    {
        Propel::getConnection('TheliaMain')->prepare('DELETE FROM cms_form WHERE id = ?')->execute([$formId]);
    }

    /**
     * @return array{string, string}
     */
    private function dates(string $table, int $id): array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT created_at, updated_at FROM '.$table.' WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch(\PDO::FETCH_NUM);
        self::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }

    private function rowCount(string $sql, int $id): int
    {
        $statement = Propel::getConnection('TheliaMain')->prepare($sql);
        $statement->execute([$id]);

        return (int) $statement->fetchColumn();
    }

    /** The instance pool of a site is on: a refused change leaves no other value nor text in it for the rest of the request. */
    public function testARefusedChangeLeavesTheInstancePoolAsTheTableIs(): void
    {
        Propel::enableInstancePooling();

        $this->testChangingAFormToTheCodeOfAnotherOneIsRefusedAndToItsOwnIsNot();
        $this->testChangingAFieldToTheNameOfAnotherOneIsRefusedAndToItsOwnIsNot();
    }
}

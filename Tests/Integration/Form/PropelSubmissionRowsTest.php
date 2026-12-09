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

use OpenStudio\CmsBundle\Form\Storage\FormValues;
use OpenStudio\CmsBundle\Form\Storage\SubmissionCriteria;
use OpenStudio\CmsBundle\Form\Storage\SubmissionRows;
use OpenStudio\CmsBundle\Form\Storage\SubmissionValues;
use OpenStudio\CmsBundle\Tests\Contract\Form\SubmissionRowsContract;
use Propel\Runtime\Propel;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Form\PropelFormRows;
use TheliaCMS\Form\PropelSubmissionRows;

final class PropelSubmissionRowsTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;
    use SubmissionRowsContract;

    private int $codes = 0;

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

    /**
     * A Thelia site stores the answers of an `utf8mb3` connection as numeric
     * references (`&#128512;`): every reading gives the characters back, also
     * the one that reads the answers in bulk for the list, the search and the
     * export. The row is written as such a site stores it.
     */
    public function testTheAnswersReadInBulkGiveTheCharactersAStoredReferenceStandsFor(): void
    {
        $formId = $this->aFormId();
        $id = $this->submissionRows()->add($formId, new SubmissionValues('fr_FR', null, '{"message":"x"}', null));
        Propel::getConnection('TheliaMain')->prepare('UPDATE cms_form_submission SET data = ? WHERE id = ?')->execute(['{"message":"Merci &#128512;"}', $id]);

        $read = iterator_to_array($this->submissionRows()->dataOf($formId, new SubmissionCriteria()));

        self::assertSame([$id => "{\"message\":\"Merci \u{1F600}\"}"], $read);
        self::assertSame("{\"message\":\"Merci \u{1F600}\"}", $this->submissionRows()->find($formId, $id)?->data);
    }

    protected function submissionRows(): SubmissionRows
    {
        return new PropelSubmissionRows();
    }

    protected function aFormId(): int
    {
        return (new PropelFormRows())->addForm(new FormValues('rows-'.bin2hex(random_bytes(4)).'-'.++$this->codes));
    }

    protected function eraseFormRow(int $formId): void
    {
        Propel::getConnection('TheliaMain')->prepare('DELETE FROM cms_form WHERE id = ?')->execute([$formId]);
    }

    protected function storedSubmissionDates(int $id): array
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT created_at, updated_at FROM cms_form_submission WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch(\PDO::FETCH_NUM);
        self::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }

    protected function storedSubmissionRows(int $formId): int
    {
        $statement = Propel::getConnection('TheliaMain')->prepare('SELECT COUNT(*) FROM cms_form_submission WHERE form_id = ?');
        $statement->execute([$formId]);

        return (int) $statement->fetchColumn();
    }
}

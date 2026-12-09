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

namespace TheliaCMS\Form;

use OpenStudio\CmsBundle\Form\Storage\StoredSubmission;
use OpenStudio\CmsBundle\Form\Storage\SubmissionCriteria;
use OpenStudio\CmsBundle\Form\Storage\SubmissionRows;
use OpenStudio\CmsBundle\Form\Storage\SubmissionValues;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Storage\SupplementaryCharacters;
use Propel\Runtime\ActiveQuery\Criteria;
use TheliaCMS\Model\CmsFormSubmission;
use TheliaCMS\Model\CmsFormSubmissionQuery;
use TheliaCMS\Model\Map\CmsFormSubmissionTableMap;

/**
 * The answers to the forms through the Propel model of `cms_form_submission`, the one that spells
 * four-byte characters out on the way in and reads them back on the way out (the guard of the model).
 */
final readonly class PropelSubmissionRows implements SubmissionRows
{
    public function add(int $formId, SubmissionValues $values): int
    {
        $now = StoredTime::now();
        $submission = (new CmsFormSubmission())
            ->setFormId($formId)
            ->setLocale($values->locale)
            ->setEmail($values->email)
            ->setData($values->data)
            ->setIpHash($values->ipHash)
            ->setStatus('new')
            ->setCreatedAt($now)
            ->setUpdatedAt($now);
        $submission->save();

        return (int) $submission->getId();
    }

    public function find(int $formId, int $id): ?StoredSubmission
    {
        $row = CmsFormSubmissionQuery::create()->filterByFormId($formId)->filterById($id)->findOne();

        return null === $row ? null : $this->stored($row);
    }

    public function selected(int $formId, array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        return array_map($this->stored(...), iterator_to_array(CmsFormSubmissionQuery::create()
            ->filterByFormId($formId)
            ->filterById(array_values(array_unique($ids)), Criteria::IN)
            ->orderById()
            ->find(), false));
    }

    public function page(int $formId, SubmissionCriteria $criteria, int $page, int $perPage): array
    {
        $query = $this->query($formId, $criteria)
            ->orderByCreatedAt(Criteria::DESC)
            ->orderById(Criteria::DESC)
            ->offset(max(0, $page - 1) * $perPage)
            ->limit($perPage);

        return array_map($this->stored(...), iterator_to_array($query->find(), false));
    }

    public function count(int $formId, SubmissionCriteria $criteria = new SubmissionCriteria()): int
    {
        return $this->query($formId, $criteria)->count();
    }

    public function each(int $formId, SubmissionCriteria $criteria): \Generator
    {
        $ids = array_map(intval(...), $this->query($formId, $criteria)
            ->orderByCreatedAt(Criteria::DESC)
            ->orderById(Criteria::DESC)
            ->select(['Id'])
            ->find()
            ->getData());

        foreach (array_chunk($ids, self::BATCH) as $batch) {
            $rows = [];

            foreach (CmsFormSubmissionQuery::create()->filterById($batch, Criteria::IN)->find() as $submission) {
                $rows[(int) $submission->getId()] = $this->stored($submission);
            }

            // Handed over, not kept: an export of thousands of answers holds one batch.
            CmsFormSubmissionTableMap::clearInstancePool();

            foreach ($batch as $id) {
                if (isset($rows[$id])) {
                    yield $rows[$id];
                }
            }
        }
    }

    public function countsByDay(int $formId, SubmissionCriteria $criteria): array
    {
        $rows = $this->query($formId, $criteria)
            ->withColumn('DATE('.CmsFormSubmissionTableMap::COL_CREATED_AT.')', 'day')
            ->withColumn('COUNT(*)', 'total')
            ->groupBy('day')
            ->orderBy('day')
            ->select(['day', 'total'])
            ->find()
            ->getData();

        $counts = [];

        foreach ($rows as $row) {
            $counts[(string) $row['day']] = (int) $row['total'];
        }

        return $counts;
    }

    public function dataOf(int $formId, SubmissionCriteria $criteria): \Generator
    {
        $after = 0;

        do {
            $rows = $this->query($formId, $criteria)
                ->filterById($after, Criteria::GREATER_THAN)
                ->orderById()
                ->limit(self::BATCH)
                ->select(['Id', 'Data'])
                ->find()
                ->getData();

            foreach ($rows as $row) {
                $after = (int) $row['Id'];

                // Read past the model, so past its guard: the references it wrote go back
                // to the characters, as `find()` and `each()` give them.
                yield $after => SupplementaryCharacters::fromNumericReferences(null === $row['Data'] ? null : (string) $row['Data']);
            }
        } while (self::BATCH === \count($rows));
    }

    public function changeStatus(int $formId, array $ids, string $status): int
    {
        if ([] === $ids) {
            return 0;
        }

        $changed = 0;
        $now = StoredTime::now();

        foreach (CmsFormSubmissionQuery::create()
            ->filterByFormId($formId)
            ->filterById(array_values(array_unique($ids)), Criteria::IN)
            ->filterByStatus($status, Criteria::NOT_EQUAL)
            ->find() as $submission) {
            $submission->setStatus($status)->setUpdatedAt($now)->save();
            ++$changed;
        }

        return $changed;
    }

    public function remove(int $formId, array $ids): int
    {
        if ([] === $ids) {
            return 0;
        }

        return (int) CmsFormSubmissionQuery::create()
            ->filterByFormId($formId)
            ->filterById(array_values(array_unique($ids)), Criteria::IN)
            ->delete();
    }

    public function countCreatedBefore(int $formId, \DateTimeImmutable $cutoff): int
    {
        return $this->createdBefore($formId, $cutoff)->count();
    }

    public function removeCreatedBefore(int $formId, \DateTimeImmutable $cutoff): int
    {
        return (int) $this->createdBefore($formId, $cutoff)->delete();
    }

    public function countAll(): int
    {
        return CmsFormSubmissionQuery::create()->count();
    }

    public function countSince(\DateTimeImmutable $since): int
    {
        return CmsFormSubmissionQuery::create()->filterByCreatedAt(StoredTime::of($since), Criteria::GREATER_EQUAL)->count();
    }

    private function createdBefore(int $formId, \DateTimeImmutable $cutoff): CmsFormSubmissionQuery
    {
        return CmsFormSubmissionQuery::create()
            ->filterByFormId($formId)
            ->filterByCreatedAt(StoredTime::of($cutoff), Criteria::LESS_THAN);
    }

    private function query(int $formId, SubmissionCriteria $criteria): CmsFormSubmissionQuery
    {
        $query = CmsFormSubmissionQuery::create()->filterByFormId($formId);

        if (null !== $criteria->statuses) {
            // An empty IN is not valid SQL everywhere, and no answer has the id 0.
            [] === $criteria->statuses ? $query->filterById(0) : $query->filterByStatus($criteria->statuses, Criteria::IN);
        }

        if ('' !== $criteria->email) {
            $query->filterByEmail('%'.$criteria->email.'%', Criteria::LIKE);
        }

        // Both days included: up to the midnight that follows the last one.
        if (null !== $criteria->from) {
            $query->filterByCreatedAt($criteria->from->format('Y-m-d 00:00:00'), Criteria::GREATER_EQUAL);
        }

        if (null !== $criteria->to) {
            $query->filterByCreatedAt($criteria->to->modify('+1 day')->format('Y-m-d 00:00:00'), Criteria::LESS_THAN);
        }

        if (null !== $criteria->ids) {
            [] === $criteria->ids ? $query->filterById(0) : $query->filterById($criteria->ids, Criteria::IN);
        }

        return $query;
    }

    private function stored(CmsFormSubmission $row): StoredSubmission
    {
        $createdAt = $row->getCreatedAt('Y-m-d H:i:s');
        $updatedAt = $row->getUpdatedAt('Y-m-d H:i:s');

        return new StoredSubmission(
            (int) $row->getId(),
            (int) $row->getFormId(),
            (string) $row->getLocale(),
            $row->getEmail(),
            $row->getData(),
            $row->getIpHash(),
            (string) $row->getStatus(),
            \is_string($createdAt) ? StoredTime::read($createdAt) : null,
            \is_string($updatedAt) ? StoredTime::read($updatedAt) : null,
        );
    }
}

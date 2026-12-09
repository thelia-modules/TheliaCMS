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

namespace TheliaCMS\Content\Editing;

use OpenStudio\CmsBundle\Content\Editing\ContentKey;
use OpenStudio\CmsBundle\Content\Editing\Storage\ContentStepRows;
use OpenStudio\CmsBundle\Content\Editing\Storage\StepValues;
use OpenStudio\CmsBundle\Content\Editing\Storage\StoredStep;
use OpenStudio\CmsBundle\Storage\StoredTime;
use Propel\Runtime\ActiveQuery\Criteria;
use TheliaCMS\Model\CmsContentStep;
use TheliaCMS\Model\CmsContentStepQuery;

/**
 * The steps of Undo through the Propel model of `cms_content_step`, which has no guard for four-byte characters.
 */
final readonly class PropelContentStepRows implements ContentStepRows
{
    public function add(ContentKey $key, StepValues $values): int
    {
        $now = StoredTime::now();
        $step = (new CmsContentStep())
            ->setContentKind($key->kind)
            ->setContentId($key->id)
            ->setLocale($key->locale)
            ->setAction($values->action)
            ->setSection($values->section)
            ->setDocumentBefore($values->documentBefore)
            ->setProvenanceBefore($values->provenanceBefore)
            ->setDocumentAfter($values->documentAfter)
            ->setProvenanceAfter($values->provenanceAfter)
            ->setCreatedBy($values->createdBy)
            ->setCreatedAt($now)
            ->setUpdatedAt($now);
        $step->save();

        return (int) $step->getId();
    }

    public function latestDone(ContentKey $key): ?StoredStep
    {
        $row = $this->query($key)->filterByUndone(0)->orderById(Criteria::DESC)->findOne();

        return null === $row ? null : $this->stored($row);
    }

    public function firstUndone(ContentKey $key): ?StoredStep
    {
        $row = $this->query($key)->filterByUndone(1)->orderById(Criteria::ASC)->findOne();

        return null === $row ? null : $this->stored($row);
    }

    public function markUndone(ContentKey $key, int $id, string $documentBefore): void
    {
        $this->query($key)->filterById($id)->findOne()?->setDocumentBefore($documentBefore)->setUndone(1)->setUpdatedAt(StoredTime::now())->save();
    }

    public function markRedone(ContentKey $key, int $id, string $documentAfter): void
    {
        $this->query($key)->filterById($id)->findOne()?->setDocumentAfter($documentAfter)->setUndone(0)->setUpdatedAt(StoredTime::now())->save();
    }

    public function removeUndone(ContentKey $key): int
    {
        return (int) $this->query($key)->filterByUndone(1)->delete();
    }

    public function keepLatest(ContentKey $key, int $kept): int
    {
        $ids = $this->query($key)->orderById(Criteria::DESC)->limit($kept)->select(['Id'])->find()->getData();

        if (\count($ids) < $kept || [] === $ids) {
            return 0;
        }

        return (int) $this->query($key)->filterById(min($ids), Criteria::LESS_THAN)->delete();
    }

    public function removeOfContent(string $kind, int $contentId): int
    {
        return (int) CmsContentStepQuery::create()->filterByContentKind($kind)->filterByContentId($contentId)->delete();
    }

    private function query(ContentKey $key): CmsContentStepQuery
    {
        return CmsContentStepQuery::create()
            ->filterByContentKind($key->kind)
            ->filterByContentId($key->id)
            ->filterByLocale($key->locale);
    }

    private function stored(CmsContentStep $row): StoredStep
    {
        $createdAt = $row->getCreatedAt('Y-m-d H:i:s');
        $updatedAt = $row->getUpdatedAt('Y-m-d H:i:s');

        return new StoredStep(
            (int) $row->getId(),
            (string) $row->getAction(),
            $row->getSection(),
            $row->getDocumentBefore(),
            $row->getProvenanceBefore(),
            $row->getDocumentAfter(),
            $row->getProvenanceAfter(),
            1 === (int) $row->getUndone(),
            null === $row->getCreatedBy() ? null : (int) $row->getCreatedBy(),
            \is_string($createdAt) ? StoredTime::read($createdAt) : null,
            \is_string($updatedAt) ? StoredTime::read($updatedAt) : null,
        );
    }
}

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

use OpenStudio\CmsBundle\Form\Storage\FieldNameTakenException;
use OpenStudio\CmsBundle\Form\Storage\FieldTexts;
use OpenStudio\CmsBundle\Form\Storage\FieldValues;
use OpenStudio\CmsBundle\Form\Storage\FormCodeTakenException;
use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Form\Storage\FormTexts;
use OpenStudio\CmsBundle\Form\Storage\FormValues;
use OpenStudio\CmsBundle\Form\Storage\StoredForm;
use OpenStudio\CmsBundle\Form\Storage\StoredFormField;
use OpenStudio\CmsBundle\Menu\Admin\UniqueViolation;
use OpenStudio\CmsBundle\Storage\StoredTime;
use Propel\Runtime\ActiveQuery\Criteria;
use TheliaCMS\Model\CmsForm;
use TheliaCMS\Model\CmsFormField;
use TheliaCMS\Model\CmsFormFieldI18nQuery;
use TheliaCMS\Model\CmsFormFieldQuery;
use TheliaCMS\Model\CmsFormI18nQuery;
use TheliaCMS\Model\CmsFormQuery;
use TheliaCMS\Model\Map\CmsFormFieldI18nTableMap;
use TheliaCMS\Model\Map\CmsFormFieldTableMap;
use TheliaCMS\Model\Map\CmsFormI18nTableMap;
use TheliaCMS\Model\Map\CmsFormTableMap;

/**
 * The forms and their fields in the tables of the module, through Propel: the four models spell
 * out four-byte characters on the way in and read them back on the way out
 * (EncodesSupplementaryCharacters), so the core never sees the stored form. Every write goes
 * through a model, which is what guards the texts.
 */
final readonly class PropelFormRows implements FormRows
{
    public function form(int $formId): ?StoredForm
    {
        $row = CmsFormQuery::create()->findPk($formId);

        return null === $row ? null : $this->stored([$row])[0];
    }

    public function liveForm(int $formId): ?StoredForm
    {
        $row = CmsFormQuery::create()->filterByDeletedAt(null, Criteria::ISNULL)->filterById($formId)->findOne();

        return null === $row ? null : $this->stored([$row])[0];
    }

    public function formByCode(string $code): ?StoredForm
    {
        $row = CmsFormQuery::create()->filterByCode($code)->findOne();

        return null === $row ? null : $this->stored([$row])[0];
    }

    public function liveFormByCode(string $code): ?StoredForm
    {
        $row = CmsFormQuery::create()->filterByDeletedAt(null, Criteria::ISNULL)->filterByCode($code)->findOne();

        return null === $row ? null : $this->stored([$row])[0];
    }

    public function liveForms(): array
    {
        return $this->stored(CmsFormQuery::create()->filterByDeletedAt(null, Criteria::ISNULL)->orderByCode()->find());
    }

    public function liveFormIds(array $formIds): array
    {
        if ([] === $formIds) {
            return [];
        }

        return array_map(intval(...), CmsFormQuery::create()->filterById($formIds, Criteria::IN)->filterByDeletedAt(null, Criteria::ISNULL)->orderById()->select('Id')->find()->toArray());
    }

    public function forms(): array
    {
        return $this->stored(CmsFormQuery::create()->orderByCode()->find());
    }

    public function privacyPolicyCites(int $pageId): bool
    {
        return CmsFormQuery::create()->filterByPrivacyPolicyPageId($pageId)->exists();
    }

    public function addForm(FormValues $values, array $texts = []): int
    {
        $now = StoredTime::now();
        $form = $this->fill(new CmsForm(), $values)->setCreatedAt($now)->setUpdatedAt($now);
        $this->writeFormTexts($form, $texts);
        $this->saveForm($form, $values->code);

        return (int) $form->getId();
    }

    public function changeForm(int $formId, FormValues $values, array $texts): void
    {
        $form = CmsFormQuery::create()->findPk($formId);

        if (null === $form) {
            return;
        }

        $this->fill($form, $values)->setUpdatedAt(StoredTime::now());
        $this->writeFormTexts($form, $texts);
        $this->saveForm($form, $values->code);
    }

    public function binForm(int $formId): void
    {
        $now = StoredTime::now();

        CmsFormQuery::create()->findPk($formId)?->setDeletedAt($now)->setUpdatedAt($now)->save();
    }

    public function restoreForm(int $formId): void
    {
        CmsFormQuery::create()->findPk($formId)?->setDeletedAt(null)->setUpdatedAt(StoredTime::now())->save();
    }

    public function fields(int $formId): array
    {
        return $this->fieldsOf(CmsFormFieldQuery::create()->filterByFormId($formId)->orderByPosition()->orderById()->find());
    }

    public function field(int $formId, int $fieldId): ?StoredFormField
    {
        $row = CmsFormFieldQuery::create()->filterByFormId($formId)->filterById($fieldId)->findOne();

        return null === $row ? null : $this->fieldsOf([$row])[0];
    }

    public function fieldCount(int $formId): int
    {
        return CmsFormFieldQuery::create()->filterByFormId($formId)->count();
    }

    public function fieldNameTaken(int $formId, string $name, ?int $exceptFieldId = null): bool
    {
        $query = CmsFormFieldQuery::create()->filterByFormId($formId)->filterByName($name);

        if (null !== $exceptFieldId) {
            $query->filterById($exceptFieldId, Criteria::NOT_EQUAL);
        }

        return $query->exists();
    }

    public function nextFieldPosition(int $formId): int
    {
        $last = CmsFormFieldQuery::create()->filterByFormId($formId)->orderByPosition(Criteria::DESC)->findOne();

        return null === $last ? 1 : (int) $last->getPosition() + 1;
    }

    public function addField(int $formId, int $position, FieldValues $values, array $texts = []): int
    {
        $now = StoredTime::now();
        $field = $this->fillField((new CmsFormField())->setFormId($formId)->setPosition($position), $values)->setCreatedAt($now)->setUpdatedAt($now);
        $this->writeFieldTexts($field, $texts);
        $this->saveField($field, $formId, $values->name, null);

        return (int) $field->getId();
    }

    public function changeField(int $fieldId, FieldValues $values, array $texts): void
    {
        $field = CmsFormFieldQuery::create()->findPk($fieldId);

        if (null === $field) {
            return;
        }

        $this->fillField($field, $values)->setUpdatedAt(StoredTime::now());
        $this->writeFieldTexts($field, $texts);
        $this->saveField($field, (int) $field->getFormId(), $values->name, $fieldId);
    }

    public function arrangeFields(int $formId, array $positions): void
    {
        if ([] === $positions) {
            return;
        }

        $now = StoredTime::now();

        foreach (CmsFormFieldQuery::create()->filterByFormId($formId)->filterById(array_keys($positions), Criteria::IN)->find() as $field) {
            $position = $positions[(int) $field->getId()];

            if ($position !== (int) $field->getPosition()) {
                $field->setPosition($position)->setUpdatedAt($now)->save();
            }
        }
    }

    public function removeField(int $formId, int $fieldId): void
    {
        // The texts go by the key of the database.
        CmsFormFieldQuery::create()->filterByFormId($formId)->filterById($fieldId)->delete();
        CmsFormFieldTableMap::clearInstancePool();
    }

    public function clearFields(int $formId): void
    {
        CmsFormFieldQuery::create()->filterByFormId($formId)->delete();
        CmsFormFieldTableMap::clearInstancePool();
    }

    private function fill(CmsForm $form, FormValues $values): CmsForm
    {
        return $form
            ->setCode($values->code)
            ->setActive($values->active ? 1 : 0)
            ->setRecipients($values->recipients)
            ->setStoreSubmissions($values->storeSubmissions ? 1 : 0)
            ->setRetentionDays($values->retentionDays)
            ->setSendReceipt($values->sendReceipt ? 1 : 0)
            ->setPrivacyPolicyPageId($values->privacyPolicyPageId)
            ->setLeadEvent($values->leadEvent ? 1 : 0);
    }

    private function fillField(CmsFormField $field, FieldValues $values): CmsFormField
    {
        return $field
            ->setType($values->type)
            ->setName($values->name)
            ->setRequired($values->required ? 1 : 0)
            ->setOptions($values->options);
    }

    /**
     * @param array<string, FormTexts> $texts
     */
    private function writeFormTexts(CmsForm $form, array $texts): void
    {
        foreach ($texts as $locale => $text) {
            $form->setLocale((string) $locale)
                ->setTitle($text->title)
                ->setDescription($text->description)
                ->setSubmitLabel($text->submitLabel)
                ->setSuccessMessage($text->successMessage)
                ->setLegalNotice($text->legalNotice)
                ->setReceiptSubject($text->receiptSubject)
                ->setReceiptBody($text->receiptBody);
        }
    }

    /**
     * @param array<string, FieldTexts> $texts
     */
    private function writeFieldTexts(CmsFormField $field, array $texts): void
    {
        foreach ($texts as $locale => $text) {
            $field->setLocale((string) $locale)
                ->setLabel($text->label)
                ->setPlaceholder($text->placeholder)
                ->setHelp($text->help)
                ->setChoices($text->choices);
        }
    }

    /**
     * @throws FormCodeTakenException
     */
    private function saveForm(CmsForm $form, string $code): void
    {
        try {
            $form->save();
        } catch (\Throwable $throwable) {
            // The pooled instances hold what was refused: a later read of the request must see the table.
            CmsFormTableMap::clearInstancePool();
            CmsFormI18nTableMap::clearInstancePool();
            if (UniqueViolation::caused($throwable)) {
                throw new FormCodeTakenException(\sprintf('A form already holds the code "%s".', $code), 0, $throwable);
            }

            throw $throwable;
        }
    }

    /**
     * The key of the form refuses with the same SQLSTATE as the unique index of the name (23000):
     * the refusal reads as a name taken only when the name is then found in the table.
     *
     * @throws FieldNameTakenException
     */
    private function saveField(CmsFormField $field, int $formId, string $name, ?int $exceptFieldId): void
    {
        try {
            $field->save();
        } catch (\Throwable $throwable) {
            // The pooled instances hold what was refused: a later read of the request must see the table.
            CmsFormFieldTableMap::clearInstancePool();
            CmsFormFieldI18nTableMap::clearInstancePool();
            if (UniqueViolation::caused($throwable) && $this->fieldNameTaken($formId, $name, $exceptFieldId)) {
                throw new FieldNameTakenException(\sprintf('A field of the form already holds the name "%s".', $name), 0, $throwable);
            }

            throw $throwable;
        }
    }

    /**
     * @param iterable<CmsForm> $rows
     *
     * @return list<StoredForm>
     */
    private function stored(iterable $rows): array
    {
        $rows = [...$rows];
        $texts = [];

        if ([] !== $rows) {
            $ids = array_map(static fn (CmsForm $row): int => (int) $row->getId(), $rows);

            foreach (CmsFormI18nQuery::create()->filterById($ids, Criteria::IN)->orderByLocale()->find() as $translation) {
                $texts[(int) $translation->getId()][(string) $translation->getLocale()] = new FormTexts(
                    $translation->getTitle(),
                    $translation->getDescription(),
                    $translation->getSubmitLabel(),
                    $translation->getSuccessMessage(),
                    $translation->getLegalNotice(),
                    $translation->getReceiptSubject(),
                    $translation->getReceiptBody(),
                );
            }
        }

        return array_map(static function (CmsForm $row) use ($texts): StoredForm {
            $deletedAt = $row->getDeletedAt(StoredTime::FORMAT);
            $createdAt = $row->getCreatedAt(StoredTime::FORMAT);
            $updatedAt = $row->getUpdatedAt(StoredTime::FORMAT);
            $page = $row->getPrivacyPolicyPageId();

            return new StoredForm(
                (int) $row->getId(),
                (string) $row->getCode(),
                1 === (int) $row->getActive(),
                $row->getRecipients(),
                1 === (int) $row->getStoreSubmissions(),
                (int) $row->getRetentionDays(),
                1 === (int) $row->getSendReceipt(),
                null === $page ? null : (int) $page,
                1 === (int) $row->getLeadEvent(),
                \is_string($deletedAt) ? StoredTime::read($deletedAt) : null,
                $texts[(int) $row->getId()] ?? [],
                \is_string($createdAt) ? StoredTime::read($createdAt) : null,
                \is_string($updatedAt) ? StoredTime::read($updatedAt) : null,
            );
        }, $rows);
    }

    /**
     * @param iterable<CmsFormField> $rows
     *
     * @return list<StoredFormField>
     */
    private function fieldsOf(iterable $rows): array
    {
        $rows = [...$rows];
        $texts = [];

        if ([] !== $rows) {
            $ids = array_map(static fn (CmsFormField $row): int => (int) $row->getId(), $rows);

            foreach (CmsFormFieldI18nQuery::create()->filterById($ids, Criteria::IN)->orderByLocale()->find() as $translation) {
                $texts[(int) $translation->getId()][(string) $translation->getLocale()] = new FieldTexts(
                    $translation->getLabel(),
                    $translation->getPlaceholder(),
                    $translation->getHelp(),
                    $translation->getChoices(),
                );
            }
        }

        return array_map(static function (CmsFormField $row) use ($texts): StoredFormField {
            $createdAt = $row->getCreatedAt(StoredTime::FORMAT);
            $updatedAt = $row->getUpdatedAt(StoredTime::FORMAT);

            return new StoredFormField(
                (int) $row->getId(),
                (int) $row->getFormId(),
                (int) $row->getPosition(),
                (string) $row->getType(),
                (string) $row->getName(),
                1 === (int) $row->getRequired(),
                $row->getOptions(),
                $texts[(int) $row->getId()] ?? [],
                \is_string($createdAt) ? StoredTime::read($createdAt) : null,
                \is_string($updatedAt) ? StoredTime::read($updatedAt) : null,
            );
        }, $rows);
    }
}

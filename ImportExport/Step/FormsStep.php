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

namespace TheliaCMS\ImportExport\Step;

use OpenStudio\CmsBundle\Form\FieldChoices;
use OpenStudio\CmsBundle\Form\FormCode;
use OpenStudio\CmsBundle\Form\Recipients;
use OpenStudio\CmsBundle\Form\RetentionPolicy;
use OpenStudio\CmsBundle\Form\Storage\FieldTexts;
use OpenStudio\CmsBundle\Form\Storage\FieldValues;
use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Form\Storage\FormTexts;
use OpenStudio\CmsBundle\Form\Storage\FormValues;
use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\ImportExport\ImportReport;
use OpenStudio\CmsBundle\ImportExport\SiteDocument;
use Propel\Runtime\Connection\ConnectionInterface;

/**
 * The forms of a file, with their fields.
 */
final readonly class FormsStep
{
    public function __construct(
        private FormRows $rows,
    ) {
    }

    /**
     * @param array<string, int> $pageIds
     */
    public function import(
        SiteDocument $document,
        ImportOptions $options,
        ImportReport $report,
        array $pageIds,
        ConnectionInterface $connection,
    ): void {
        foreach ($document->forms() as $form) {
            $code = trim((string) ($form['code'] ?? ''));

            if ('' === $code) {
                $report->skipped('forms');

                continue;
            }

            // A page prints the code in the script that reports a sent form.
            if (!FormCode::isValid($code)) {
                $report->warn(\sprintf('A form whose code "%s" is not lowercase letters, digits and dashes was left out.', mb_substr($code, 0, FormCode::MAX_LENGTH)));
                $report->skipped('forms');

                continue;
            }

            $existing = $this->rows->formByCode($code);

            if (null !== $existing && !$options->replace) {
                $report->skipped('forms');

                continue;
            }

            $privacyUid = $form['privacy_policy_page'] ?? null;
            $values = new FormValues(
                code: $code,
                active: (bool) ($form['active'] ?? true),
                recipients: self::recipients($code, $form['recipients'] ?? null, $report),
                storeSubmissions: (bool) ($form['store_submissions'] ?? true),
                retentionDays: self::retentionDays($code, $form['retention_days'] ?? null, $report),
                sendReceipt: (bool) ($form['send_receipt'] ?? false),
                privacyPolicyPageId: null !== $privacyUid ? ($pageIds[(string) $privacyUid] ?? null) : null,
                leadEvent: (bool) ($form['lead_event'] ?? true),
            );

            $texts = [];

            foreach ($form['translations'] ?? [] as $locale => $translation) {
                $texts[(string) $locale] = new FormTexts(
                    (string) ($translation['title'] ?? $code),
                    $translation['description'] ?? null,
                    $translation['submit_label'] ?? null,
                    $translation['success_message'] ?? null,
                    $translation['legal_notice'] ?? null,
                    $translation['receipt_subject'] ?? null,
                    $translation['receipt_body'] ?? null,
                );
            }

            if (null === $existing) {
                $formId = $this->rows->addForm($values, $texts);
            } else {
                $formId = $existing->id;
                $this->rows->changeForm($formId, $values, $texts);

                if ($existing->isBinned()) {
                    $this->rows->restoreForm($formId);
                }
            }

            // Same reasoning as the menu entries: the fields of a form are its
            // shape, and half of an old shape mixed with half of a new one is
            // not a form anyone designed.
            $this->rows->clearFields($formId);

            foreach ($form['fields'] ?? [] as $field) {
                $fieldTexts = [];

                foreach ($field['translations'] ?? [] as $locale => $translation) {
                    $fieldTexts[(string) $locale] = new FieldTexts(
                        $translation['label'] ?? null,
                        $translation['placeholder'] ?? null,
                        $translation['help'] ?? null,
                        FieldChoices::fromExport($translation['choices'] ?? null),
                    );
                }

                $this->rows->addField(
                    $formId,
                    (int) ($field['position'] ?? 0),
                    new FieldValues(
                        (string) ($field['type'] ?? 'text'),
                        (string) ($field['name'] ?? ''),
                        (bool) ($field['required'] ?? false),
                        $field['options'] ?? null,
                    ),
                    $fieldTexts,
                );
            }

            null !== $existing ? $report->replaced('forms') : $report->created('forms');
        }
    }

    /**
     * The addresses of the file that are addresses: the back office refuses
     * the others, and a form sending to them sends nowhere.
     */
    private static function recipients(string $code, mixed $stored, ImportReport $report): ?string
    {
        if (!\is_string($stored)) {
            return null;
        }

        $rejected = Recipients::rejected($stored);

        if ([] !== $rejected) {
            $report->warn(\sprintf('Form "%s" was imported without the recipients that are not an email address: %s', $code, implode(', ', $rejected)));
        }

        $addresses = Recipients::parse($stored);

        return [] === $addresses ? null : Recipients::toStorage($addresses);
    }

    /**
     * Read as the form screen reads it: a negative duration, or one that is
     * not a number at all, would keep the answers forever.
     */
    private static function retentionDays(string $code, mixed $stored, ImportReport $report): int
    {
        $days = \is_int($stored) || (\is_string($stored) && 1 === preg_match('/^-?\d+$/', $stored)) ? (int) $stored : null;
        $kept = RetentionPolicy::normalize($days);

        if (null !== $stored && $kept !== $days) {
            $report->warn(\sprintf('The answers of form "%s" are kept %d days: the duration of the file is not one the form screen accepts.', $code, $kept));
        }

        return $kept;
    }
}

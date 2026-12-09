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

namespace TheliaCMS\Webhook;

use OpenStudio\CmsBundle\Form\FormSubmitted;
use OpenStudio\CmsBundle\Form\Mail\SubmissionAnnouncer;
use Thelia\Domain\Webhook\WebhookPublisher;
use TheliaCMS\Model\CmsFormSubmissionQuery;

/**
 * Tells the webhooks of the core that a kept answer arrived. The payload of the core is built from the
 * Propel model of the answer, so this is where the model is read back by its id: the storage port of
 * the answers hands out ids, never models. The publisher never throws.
 */
final readonly class SubmissionWebhook implements SubmissionAnnouncer
{
    public function __construct(
        private WebhookPublisher $webhooks,
    ) {
    }

    public function announce(FormSubmitted $submitted): void
    {
        $submission = CmsFormSubmissionQuery::create()->findPk($submitted->submissionId);

        if (null !== $submission) {
            $this->webhooks->publish(WebhookEvents::FORM_SUBMITTED, $submission);
        }
    }
}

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

use OpenStudio\CmsBundle\Form\Mail\MailDelivery;
use Thelia\Mailer\MailerFactory;

/**
 * The mails of a form, sent by the mailer of the shop.
 */
final readonly class TheliaMailDelivery implements MailDelivery
{
    public function __construct(
        private MailerFactory $mailer,
    ) {
    }

    public function deliver(array $from, array $to, string $subject, string $htmlBody, string $textBody, array $replyTo): void
    {
        $this->mailer->sendSimpleEmailMessage($from, $to, $subject, $htmlBody, $textBody, replyTo: $replyTo);
    }
}

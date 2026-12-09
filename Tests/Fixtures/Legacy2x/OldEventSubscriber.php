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

namespace TheliaCMS\Tests\Fixtures\Legacy2x;

use OpenStudio\CmsBundle\Form\SubmissionCheckEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * A captcha as a subscriber of a module written for 2.x: it names the old event in `getSubscribedEvents()`.
 */
final class OldEventSubscriber implements EventSubscriberInterface
{
    public const string FORM = 'legacy-subscriber';

    public const string REFUSAL = 'Refused by the subscriber of 2.x.';

    public static function getSubscribedEvents(): array
    {
        return ['TheliaCMS\Form\SubmissionCheckEvent' => 'check'];
    }

    public function check(SubmissionCheckEvent $event): void
    {
        if (self::FORM === $event->formCode) {
            $event->refuse(self::REFUSAL);
        }
    }
}

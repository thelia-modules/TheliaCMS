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

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use TheliaCMS\Form\SubmissionCheckEvent;

/**
 * A captcha as a module written for 2.x declares it: a listener typed on the old name of the event.
 */
final class OldEventListener
{
    public const string FORM = 'legacy-listener';

    public const string REFUSAL = 'Refused by the listener of 2.x.';

    #[AsEventListener]
    public function __invoke(SubmissionCheckEvent $event): void
    {
        if (self::FORM === $event->formCode) {
            $event->refuse(self::REFUSAL);
        }
    }
}

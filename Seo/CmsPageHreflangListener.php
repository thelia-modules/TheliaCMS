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

namespace TheliaCMS\Seo;

use SEOne\Event\AlternateHreflangEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Points the hreflang tags of a CMS page at the page itself in each language, from the head the core
 * computed: the languages the page is advertised in, each with its address.
 *
 * Runs below the SEOne listener, which sets the alternate without checking whether anything else already
 * did. The hreflang codes and the x-default are still written by SEOne.
 */
final readonly class CmsPageHreflangListener
{
    public function __construct(
        private RequestPageHead $heads,
    ) {
    }

    #[AsEventListener(event: AlternateHreflangEvent::BASE_EVENT_NAME, priority: 64)]
    public function onAlternateHreflang(AlternateHreflangEvent $event): void
    {
        $head = $this->heads->of($event->getRequest());

        if (null === $head) {
            return;
        }

        // No version in that language: the tag has to be dropped, not left alone. SEOne fills it in first,
        // from the current URL and a `lang` parameter, which would advertise a page answering 404 and an
        // empty address is how SEOne is told to skip a language.
        $event->setUrl($head->alternateOf($event->getLang()->getLocale())->url ?? '');
    }
}

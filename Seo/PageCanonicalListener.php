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

use SEOne\Event\SEOneUrlEvent;
use SEOne\Event\SEOneUrlEvents;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Hands SEOne the canonical address of a CMS page, where the module has something to say: the page shown
 * on an address that does not exist (it names the page served, not the address asked for) and the address
 * an editor typed in the SEO tab, when SEOne accepts it. On any other page SEOne builds its own, from the
 * path of the request, as it always did: its base address may carry a subfolder, which is not ours to change.
 *
 * Runs above the SEOne listener, which leaves an address already set alone.
 */
final readonly class PageCanonicalListener
{
    public function __construct(
        private RequestStack $requestStack,
        private RequestPageHead $heads,
    ) {
    }

    #[AsEventListener(event: SEOneUrlEvents::GENERATE_CANONICAL, priority: 192)]
    public function onGenerateCanonical(SEOneUrlEvent $event): void
    {
        // The first listener to answer wins, and this one is no exception: it runs early rather than loudly.
        if (null !== $event->getUrl()) {
            return;
        }

        $request = $this->requestStack->getMainRequest();
        $head = null === $request ? null : $this->heads->of($request);

        if (null === $head || $head->canonicalIsDefault || '' === $head->canonical) {
            return;
        }

        $event->setUrl($head->canonical);
    }
}

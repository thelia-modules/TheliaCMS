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

namespace TheliaCMS\Page;

use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\PageResponder;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use TheliaCMS\TheliaCMS;

/**
 * Serves a rewritten CMS page URL.
 *
 * Priority 4 sits between the home swap (5) and the Page module (3), so a page
 * the CMS owns is never handed over to another view provider, and the core
 * renderer (0) is never reached because a response is set here.
 */
final readonly class CmsPageViewListener
{
    public function __construct(
        private Languages $languages,
        private PageResponder $responder,
    ) {
    }

    #[AsEventListener(event: KernelEvents::VIEW, priority: 4)]
    public function onKernelView(ViewEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        if (TheliaCMS::PAGE_VIEW !== $request->attributes->get('_view')) {
            return;
        }

        // RewritingRouter writes `<view>_id` into the QUERY bag, not into the
        // attributes — reading it from the attributes (as the core VIEW_CHECK
        // event does) always yields null on a rewritten URL.
        $pageId = $request->query->getInt(TheliaCMS::PAGE_VIEW.'_id');

        if ($pageId <= 0) {
            throw new NotFoundHttpException();
        }

        $event->setResponse($this->responder->respond($request, $pageId, $this->languages->visitor()->locale));
    }
}

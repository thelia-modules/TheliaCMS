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

namespace TheliaCMS\Hook;

use OpenStudio\CmsBundle\Documentation\DocumentationLink;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Thelia\Core\Event\Hook\HookRenderEvent;
use Thelia\Core\Hook\BaseHook;
use Thelia\Core\Template\Parser\ParserResolver;
use Twig\Environment;

/**
 * A link from each screen of the CMS to the section of the documentation that
 * explains it, above the content of the screen.
 *
 * One hook rather than a button in every page header: the screens draw their
 * headers several ways, and a screen added later gets its link from the table
 * of the core (DocumentationSections), or the link to the top of the documentation.
 */
class CmsDocumentationLinkHook extends BaseHook
{
    public function __construct(
        private readonly DocumentationLink $documentation,
        // Read on every rendering: BaseHook keeps the first request it is
        // given, and a worker serving several would link them all to its section.
        private readonly RequestStack $requests,
        private readonly Environment $twig,
        ?EventDispatcherInterface $dispatcher = null,
        ?ParserResolver $parserResolver = null,
    ) {
        parent::__construct($dispatcher, $parserResolver);
    }

    public static function getSubscribedHooks(): array
    {
        return [
            'main.before-content' => [
                ['type' => 'back', 'method' => 'onMainBeforeContent'],
            ],
        ];
    }

    public function onMainBeforeContent(HookRenderEvent $event): void
    {
        $request = $this->requests->getMainRequest();
        $url = $this->documentation->forRoute((string) $request?->attributes->get('_route'));

        if (null === $url) {
            return;
        }

        $event->add($this->twig->render('@TheliaCMSModule/backOffice/default-twig/documentation/_link.html.twig', [
            'url' => $url,
            'label' => $this->trans('Help on this screen', [], TranslationDomain::NAME),
            // A screen drawn in a frame (the preparation of an SVG over the
            // editor) opens the help outside it, not in its place: the browser
            // says so, and the address of a screen opened by a picker too, for
            // a browser that does not.
            'new_tab' => 'iframe' === $request?->headers->get('Sec-Fetch-Dest') || '1' === $request?->query->get('picker'),
        ]));
    }
}

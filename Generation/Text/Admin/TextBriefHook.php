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

namespace TheliaCMS\Generation\Text\Admin;

use OpenStudio\CmsBundle\Generation\Text\Admin\TextBriefScripts;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Thelia\Core\Event\Hook\HookRenderEvent;
use Thelia\Core\Hook\BaseHook;
use Thelia\Core\Template\Parser\ParserResolver;

/**
 * The button that writes a rich-text field from a brief, hooked where the rich-text editor is: the screens call
 * `wysiwyg.js` with their own location, which says which form holds the fields. What is drawn, and for whom, is the
 * core's (`TextBriefScripts`).
 */
class TextBriefHook extends BaseHook
{
    public function __construct(
        private readonly TextBriefScripts $scripts,
        // Read on every rendering: BaseHook keeps the first request it is given.
        private readonly RequestStack $requests,
        ?EventDispatcherInterface $dispatcher = null,
        ?ParserResolver $parserResolver = null,
    ) {
        parent::__construct($dispatcher, $parserResolver);
    }

    public static function getSubscribedHooks(): array
    {
        return [
            'wysiwyg.js' => [
                ['type' => 'back', 'method' => 'onWysiwygJs'],
            ],
        ];
    }

    public function onWysiwygJs(HookRenderEvent $event): void
    {
        $html = $this->scripts->render((string) $event->getArgument('location', ''), $this->requests->getMainRequest());

        if ('' !== $html) {
            $event->add($html);
        }
    }
}

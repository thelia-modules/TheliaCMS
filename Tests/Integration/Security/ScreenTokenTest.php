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

namespace TheliaCMS\Tests\Integration\Security;

use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The layout of the back office writes the token of the session into
 * `<meta name="bo-token">` for the scripts; the forms of a CMS screen print
 * `cms_admin_token()`. Both must be the token the session holds.
 */
final class ScreenTokenTest extends AdminScreenTestCase
{
    private const string TOKEN = 'token-already-in-the-session';

    public function testTheFormsOfAScreenCarryTheTokenOfTheSessionAndOfTheScripts(): void
    {
        $tokenName = (string) static::getContainer()->getParameter('thelia.token_id');
        $session = null;
        $listener = static function (RequestEvent $event) use ($tokenName, &$session): void {
            if ($event->isMainRequest() && $event->getRequest()->hasSession(true)) {
                $session = $event->getRequest()->getSession();
                $session->set($tokenName, self::TOKEN);
            }
        };
        $dispatcher = $this->getService(EventDispatcherInterface::class);
        // After the session is there and the administrator is in it.
        $dispatcher->addListener(KernelEvents::REQUEST, $listener, 190);

        try {
            $screen = $this->screen('/admin/cms/tags');
        } finally {
            $dispatcher->removeListener(KernelEvents::REQUEST, $listener);
        }

        self::assertNotNull($session);
        self::assertSame(self::TOKEN, $session->get($tokenName), 'The screen keeps the token of the session.');
        self::assertSame(self::TOKEN, $this->tokenOfTheScripts($screen));

        $forms = $screen->filter('form[action^="/admin/cms/"] input[name="_token"]')
            ->each(static fn (Crawler $input): string => (string) $input->attr('value'));

        self::assertNotEmpty($forms);
        self::assertSame([self::TOKEN], array_values(array_unique($forms)));
    }
}

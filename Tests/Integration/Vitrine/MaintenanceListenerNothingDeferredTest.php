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

namespace TheliaCMS\Tests\Integration\Vitrine;

use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Vitrine\MaintenanceListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\TheliaCMS;

/**
 * Thelia reads the administrator from the session at once: the closed site is decided at the first listener, even
 * for a request that carries a session, and nothing is left for the second one.
 */
final class MaintenanceListenerNothingDeferredTest extends CmsIntegrationTestCase
{
    public function testARequestWithASessionAndNobodySignedInIsAnsweredAtOnceAndNothingIsMarked(): void
    {
        $maintenance = TheliaCMS::getConfigValue(CmsSettings::MAINTENANCE_ACTIVE, '0');
        TheliaCMS::setConfigValue(CmsSettings::MAINTENANCE_ACTIVE, '1');

        try {
            $request = Request::create('/api/cms/menus/footer');
            $session = new Session(new MockArraySessionStorage());
            $request->setSession($session);
            $request->cookies->set($session->getName(), 'a-session');
            $event = new RequestEvent(self::getContainer()->get('kernel'), $request, HttpKernelInterface::MAIN_REQUEST);

            $this->getService(MaintenanceListener::class)->onKernelRequest($event);
        } finally {
            TheliaCMS::setConfigValue(CmsSettings::MAINTENANCE_ACTIVE, (string) $maintenance);
        }

        self::assertSame(503, $event->getResponse()?->getStatusCode());
        self::assertFalse($request->attributes->has(MaintenanceListener::DEFERRED));
    }
}

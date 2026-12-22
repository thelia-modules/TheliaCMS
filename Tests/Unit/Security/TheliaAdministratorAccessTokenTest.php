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

namespace TheliaCMS\Tests\Unit\Security;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Contracts\Translation\TranslatorInterface;
use Thelia\Core\Security\SecurityContext;
use Thelia\Tools\TokenProvider;
use TheliaCMS\Security\TheliaAdministratorAccess;

/**
 * The token a CMS screen prints, without a shop. The provider of Thelia is
 * built before the request, as in a running shop.
 */
final class TheliaAdministratorAccessTokenTest extends TestCase
{
    private const string SESSION_KEY = 'thelia.token_provider';

    private RequestStack $requests;

    private TheliaAdministratorAccess $access;

    private Session $session;

    protected function setUp(): void
    {
        $this->requests = new RequestStack();
        $tokens = new TokenProvider($this->requests, $this->createStub(TranslatorInterface::class), self::SESSION_KEY);
        $this->access = new TheliaAdministratorAccess(
            new SecurityContext($this->requests),
            $tokens,
            new UrlGenerator(new RouteCollection(), new RequestContext()),
            $this->requests,
            self::SESSION_KEY,
        );

        $this->session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($this->session);
        $this->requests->push($request);
    }

    public function testGivesTheTokenTheSessionAlreadyHolds(): void
    {
        // What the layout of the back office has written into its meta.
        $this->session->set(self::SESSION_KEY, 'token-of-the-layout');

        self::assertSame('token-of-the-layout', $this->access->writeToken());
        self::assertSame('token-of-the-layout', $this->session->get(self::SESSION_KEY));
    }

    public function testDrawsOneTokenForAllTheFormsOfASession(): void
    {
        $first = $this->access->writeToken();

        self::assertNotSame('', $first);
        self::assertSame($first, $this->access->writeToken());
        self::assertSame($first, $this->session->get(self::SESSION_KEY));
    }

    public function testRefusesAForgedOrMissingToken(): void
    {
        $this->session->set(self::SESSION_KEY, 'token-of-the-layout');
        $this->access->writeToken();

        self::assertTrue($this->access->isWriteGenuine($this->write(['_token' => 'token-of-the-layout'])));
        self::assertFalse($this->access->isWriteGenuine($this->write(['_token' => 'forged'])));
        self::assertFalse($this->access->isWriteGenuine($this->write([])));
    }

    /**
     * @param array<string, string> $body
     */
    private function write(array $body): Request
    {
        return new Request(request: $body);
    }
}

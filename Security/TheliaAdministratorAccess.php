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

namespace TheliaCMS\Security;

use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Thelia\Core\Security\AccessManager;
use Thelia\Core\Security\Exception\TokenAuthenticationException;
use Thelia\Core\Security\SecurityContext;
use Thelia\Tools\TokenProvider;

/**
 * The administrators of Thelia: the rights are resources granted to a
 * profile, level by level; the token is the one of the back office.
 */
final readonly class TheliaAdministratorAccess implements AdministratorAccess
{
    private const string SIGN_IN_ROUTE = 'admin.login';

    public function __construct(
        private SecurityContext $securityContext,
        private TokenProvider $tokens,
        private UrlGeneratorInterface $urls,
        private RequestStack $requests,
        #[Autowire(param: 'thelia.token_id')]
        private string $tokenName,
    ) {
    }

    public function isSignedIn(): bool
    {
        return null !== $this->securityContext->getAdminUser();
    }

    public function administratorId(): ?int
    {
        $id = $this->securityContext->getAdminUser()?->getId();

        return null === $id ? null : (int) $id;
    }

    public function isGranted(string $right, AccessLevel $level): bool
    {
        return $this->securityContext->isGranted(['ADMIN'], [$right], [], [self::theliaLevel($level)]);
    }

    public function isWriteGenuine(Request $request): bool
    {
        try {
            return $this->tokens->checkRequestToken($request);
        } catch (TokenAuthenticationException) {
            return false;
        }
    }

    public function writeToken(): string
    {
        // Up to Thelia 3.4, assignToken() draws a new token without reading
        // the one of the session, which revokes the one the layout has just
        // given to the scripts of the screen.
        $request = $this->requests->getMainRequest();
        $stored = true === $request?->hasSession() ? $request->getSession()->get($this->tokenName) : null;

        if (\is_string($stored) && '' !== $stored) {
            return $stored;
        }

        return $this->tokens->assignToken() ?? throw new \LogicException('The token provider of the back office gives a token.');
    }

    public function signInUrl(Request $request): string
    {
        return $this->urls->generate(self::SIGN_IN_ROUTE, ['_target_path' => $request->getRequestUri()]);
    }

    private static function theliaLevel(AccessLevel $level): string
    {
        return match ($level) {
            AccessLevel::View => AccessManager::VIEW,
            AccessLevel::Create => AccessManager::CREATE,
            AccessLevel::Update => AccessManager::UPDATE,
            AccessLevel::Delete => AccessManager::DELETE,
        };
    }
}

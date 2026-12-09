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

namespace TheliaCMS\Tests\Integration\Partial;

use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Tests\Contract\Partial\PageSourcesContract;
use Propel\Runtime\ActiveQuery\Criteria;
use Symfony\Contracts\Translation\TranslatorInterface;
use Thelia\Core\Security\AccessManager;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * The page source of the pickers on Thelia, through the whole kernel and the guard of the back office: the contract of the
 * source, which a Symfony application plays too.
 */
final class PageSourcesTest extends AdminScreenTestCase
{
    use PageSourcesContract;

    protected function writer(): CmsPageWriter
    {
        return $this->getService(CmsPageWriter::class);
    }

    protected function fetchPageSource(array $query): array
    {
        $this->client->request('GET', self::PAGE_SOURCE, $query, [], self::XHR);
        $response = $this->client->getResponse();

        return [
            'status' => $response->getStatusCode(),
            'body' => (string) $response->getContent(),
            'total' => $response->headers->get('X-Total-Count'),
            'type' => $response->headers->get('Content-Type'),
        ];
    }

    protected function signInHoldingNothing(): void
    {
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([]));
    }

    protected function signInHoldingOnlyTheView(string $resource): void
    {
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([$resource => [AccessManager::VIEW]]));
    }

    protected function translated(string $message, array $parameters, string $locale): string
    {
        return $this->getService(TranslatorInterface::class)->trans($message, $parameters, TranslationDomain::NAME, $locale);
    }

    protected function twoPageLocales(): array
    {
        $default = Lang::getDefaultLanguage()->getLocale();
        $other = LangQuery::create()->filterByLocale($default, Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($other);

        return [$default, $other->getLocale()];
    }
}

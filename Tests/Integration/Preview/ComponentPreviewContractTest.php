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

namespace TheliaCMS\Tests\Integration\Preview;

use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Http\ContentSecurityPolicyMode;
use OpenStudio\CmsBundle\Http\ContentSecurityPolicySettings;
use OpenStudio\CmsBundle\Preview\ComponentPreviewLink;
use OpenStudio\CmsBundle\Tests\Contract\Preview\ComponentPreviewContract;
use Propel\Runtime\ActiveQuery\Criteria;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * The signed frame of a component on Thelia: the contract of the frame, the same as on a Symfony application. What this
 * host adds to it (a post of props the component refuses, the scoped styles of its components) is in
 * `ComponentPreviewTest`.
 */
final class ComponentPreviewContractTest extends AdminScreenTestCase
{
    use ComponentPreviewContract;

    protected function fetchPreview(string $method, string $address, array $parameters = []): array
    {
        $this->client->request($method, (string) parse_url($address, \PHP_URL_PATH).(null === ($query = parse_url($address, \PHP_URL_QUERY)) ? '' : '?'.$query), $parameters, [], self::SAME_SITE);
        $response = $this->client->getResponse();
        $headers = [];

        foreach ($response->headers->all() as $name => $values) {
            $headers[strtolower($name)] = implode(', ', array_map('strval', $values));
        }

        return ['status' => $response->getStatusCode(), 'body' => (string) $response->getContent(), 'headers' => $headers];
    }

    protected function controlValues(string $component): array
    {
        $form = $this->screen('/admin/cms/components/'.$component)->filterXPath('//form[@id="cms-component-controls"]');
        self::assertSame(1, $form->count(), 'The page of '.$component.' has its controls.');

        return $form->form()->getPhpValues();
    }

    protected function componentPreviewLink(): ComponentPreviewLink
    {
        return $this->getService(ComponentPreviewLink::class);
    }

    protected function siteComponents(): SiteComponentRepository
    {
        return $this->getService(SiteComponentRepository::class);
    }

    protected function sectionCatalog(): SectionCatalog
    {
        return $this->getService(SectionCatalog::class);
    }

    protected function generationLedger(): GenerationLedger
    {
        return $this->getService(GenerationLedger::class);
    }

    protected function enforceTheContentSecurityPolicy(ContentSecurityPolicyMode $mode): void
    {
        $this->getService(ContentSecurityPolicySettings::class)->save($mode, '');
    }

    protected function browseAsAnonymous(): void
    {
        $this->logOut();
    }

    protected function twoPreviewLocales(): array
    {
        $default = Lang::getDefaultLanguage()->getLocale();
        $other = LangQuery::create()->filterByLocale($default, Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($other);

        return [$default, $other->getLocale()];
    }
}

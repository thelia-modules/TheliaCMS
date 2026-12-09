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

use OpenStudio\CmsBundle\Http\ContentSecurityPolicyMode;
use OpenStudio\CmsBundle\Http\ContentSecurityPolicySettings;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Preview\PreviewLink;
use OpenStudio\CmsBundle\Tests\Contract\Preview\PagePreviewContract;
use Propel\Runtime\ActiveQuery\Criteria;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * The signed preview of the draft of a page on Thelia: the link opens with no session, whatever the back office holds.
 */
final class PagePreviewTest extends AdminScreenTestCase
{
    use PagePreviewContract;

    protected function writer(): CmsPageWriter
    {
        return $this->getService(CmsPageWriter::class);
    }

    protected function previewLinks(): PreviewLink
    {
        return $this->getService(PreviewLink::class);
    }

    protected function fetchPreview(string $address): array
    {
        $this->client->request('GET', (string) parse_url($address, \PHP_URL_PATH).(null === ($query = parse_url($address, \PHP_URL_QUERY)) ? '' : '?'.$query));
        $response = $this->client->getResponse();
        $headers = [];

        foreach ($response->headers->all() as $name => $values) {
            $headers[strtolower($name)] = implode(', ', array_map('strval', $values));
        }

        return ['status' => $response->getStatusCode(), 'body' => (string) $response->getContent(), 'headers' => $headers];
    }

    protected function enforceTheContentSecurityPolicy(ContentSecurityPolicyMode $mode): void
    {
        $this->getService(ContentSecurityPolicySettings::class)->save($mode, '');
    }

    protected function browseAsAnonymous(): void
    {
        $this->logOut();
    }

    protected function twoPageLocales(): array
    {
        $default = Lang::getDefaultLanguage()->getLocale();
        $other = LangQuery::create()->filterByLocale($default, Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($other);

        return [$default, $other->getLocale()];
    }
}

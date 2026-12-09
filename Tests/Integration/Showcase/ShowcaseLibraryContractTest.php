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

namespace TheliaCMS\Tests\Integration\Showcase;

use OpenStudio\CmsBundle\Content\SectionAvailability;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Showcase\CmsComponentLibrary;
use OpenStudio\CmsBundle\Tests\Contract\Showcase\ShowcaseLibraryContract;
use OpenStudio\UxShowcaseBundle\Library\ComponentLibraryInterface;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;
use Twig\Environment;

/**
 * The library of the component showcase on Thelia, which installs the showcase 0.4 (a requirement of the shop for
 * development, no route of the showcase is imported here): the contract of the library, the same as on a Symfony
 * application.
 */
final class ShowcaseLibraryContractTest extends AdminScreenTestCase
{
    use ShowcaseLibraryContract;

    protected function setUp(): void
    {
        if (!interface_exists(ComponentLibraryInterface::class)) {
            self::markTestSkipped('The component showcase is not installed.');
        }

        parent::setUp();
    }

    protected function cmsLibrary(): CmsComponentLibrary
    {
        return $this->getService(CmsComponentLibrary::class);
    }

    protected function sectionCatalog(): SectionCatalog
    {
        return $this->getService(SectionCatalog::class);
    }

    protected function sectionAvailability(): SectionAvailability
    {
        return $this->getService(SectionAvailability::class);
    }

    protected function twig(): Environment
    {
        return $this->getService(Environment::class);
    }

    protected function fetchFrame(string $address): array
    {
        $this->client->request('GET', (string) parse_url($address, \PHP_URL_PATH).(null === ($query = parse_url($address, \PHP_URL_QUERY)) ? '' : '?'.$query));
        $response = $this->client->getResponse();

        return ['status' => $response->getStatusCode(), 'body' => (string) $response->getContent()];
    }
}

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

namespace TheliaCMS\Generation\Admin;

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Generation\Admin\ContentGenerationController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The content screen of a catalogue item of the shop asking the generator (`/admin/cms/catalogue/{type}/{id}/content`):
 * the routes of this host, each handed to the controller of the core with the type of the item, which the resolver of
 * the shop reads (`TheliaContentTargetResolver`). A page asks on the routes of the core.
 */
final readonly class ItemContentGenerationController
{
    private const string ITEM = '/admin/cms/catalogue/{type}/{id}/content';
    private const array REQUIREMENTS = ['type' => CatalogueItemType::ROUTE_REQUIREMENT, 'id' => '\d+'];

    public function __construct(
        private ContentGenerationController $generation,
    ) {
    }

    #[Route(self::ITEM.'/generate', name: 'admin.cms.catalogue.content.generate', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function generate(Request $request, int $id, string $type): Response
    {
        return $this->generation->generate($request, $id, $type);
    }

    #[Route(self::ITEM.'/revise', name: 'admin.cms.catalogue.content.revise', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function revise(Request $request, int $id, string $type): Response
    {
        return $this->generation->revise($request, $id, $type);
    }

    #[Route(self::ITEM.'/section', name: 'admin.cms.catalogue.content.section', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function section(Request $request, int $id, string $type): Response
    {
        return $this->generation->section($request, $id, $type);
    }

    #[Route(self::ITEM.'/translate', name: 'admin.cms.catalogue.content.translate', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function writeFromAnotherLanguage(Request $request, int $id, string $type): Response
    {
        return $this->generation->writeFromAnotherLanguage($request, $id, $type);
    }
}

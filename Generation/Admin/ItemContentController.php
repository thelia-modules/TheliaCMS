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
use OpenStudio\CmsBundle\Generation\Admin\ContentScreenActions;
use OpenStudio\CmsBundle\Generation\Admin\ContentTargetResolver;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The content of a catalogue item of the shop, on the content screen of the core
 * (`/admin/cms/catalogue/{type}/{id}/content`): the same changes by hand as a page, and the withdrawal, which a page
 * makes from its settings. Asking the generator is `ItemContentGenerationController`'s. No right of the shop on the item
 * itself is checked: the rights are those of the pages.
 */
final readonly class ItemContentController
{
    private const string ITEM = '/admin/cms/catalogue/{type}/{id}/content';
    private const array REQUIREMENTS = ['type' => CatalogueItemType::ROUTE_REQUIREMENT, 'id' => '\d+'];

    public function __construct(
        private ContentTargetResolver $resolver,
        private ContentScreenActions $actions,
    ) {
    }

    #[Route(self::ITEM, name: 'admin.cms.catalogue.content.edit', methods: ['GET'], requirements: self::REQUIREMENTS)]
    public function edit(Request $request, int $id, string $type): Response
    {
        return $this->actions->edit($request, $this->resolver->resolve($request, $id, $type));
    }

    #[Route(self::ITEM.'/update', name: 'admin.cms.catalogue.content.update', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function update(Request $request, int $id, string $type): Response
    {
        return $this->actions->byHand($request, $this->resolver->resolve($request, $id, $type), 'apply', 'The section is saved in the draft.');
    }

    #[Route(self::ITEM.'/remove', name: 'admin.cms.catalogue.content.remove', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function remove(Request $request, int $id, string $type): Response
    {
        return $this->actions->byHand($request, $this->resolver->resolve($request, $id, $type), 'remove', 'The section is removed from the draft.');
    }

    #[Route(self::ITEM.'/move', name: 'admin.cms.catalogue.content.move', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function move(Request $request, int $id, string $type): Response
    {
        return $this->actions->byHand($request, $this->resolver->resolve($request, $id, $type), 'move', 'The order of the sections is saved in the draft.');
    }

    #[Route(self::ITEM.'/duplicate', name: 'admin.cms.catalogue.content.duplicate', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function duplicate(Request $request, int $id, string $type): Response
    {
        return $this->actions->byHand($request, $this->resolver->resolve($request, $id, $type), 'duplicate', 'The section is duplicated in the draft, right after the original.');
    }

    #[Route(self::ITEM.'/add', name: 'admin.cms.catalogue.content.add', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function add(Request $request, int $id, string $type): Response
    {
        return $this->actions->add($request, $this->resolver->resolve($request, $id, $type));
    }

    #[Route(self::ITEM.'/restore', name: 'admin.cms.catalogue.content.restore', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function restore(Request $request, int $id, string $type): Response
    {
        return $this->actions->restore($request, $this->resolver->resolve($request, $id, $type));
    }

    #[Route(self::ITEM.'/translation', name: 'admin.cms.catalogue.content.translation', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function followTranslation(Request $request, int $id, string $type): Response
    {
        return $this->actions->followTranslation($request, $this->resolver->resolve($request, $id, $type));
    }

    #[Route(self::ITEM.'/undo', name: 'admin.cms.catalogue.content.undo', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function undo(Request $request, int $id, string $type): Response
    {
        return $this->actions->playStep($request, $this->resolver->resolve($request, $id, $type), false);
    }

    #[Route(self::ITEM.'/redo', name: 'admin.cms.catalogue.content.redo', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function redo(Request $request, int $id, string $type): Response
    {
        return $this->actions->playStep($request, $this->resolver->resolve($request, $id, $type), true);
    }

    #[Route(self::ITEM.'/publish', name: 'admin.cms.catalogue.content.publish', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function publish(Request $request, int $id, string $type): Response
    {
        return $this->actions->publish($request, $this->resolver->resolve($request, $id, $type));
    }

    /**
     * Taken offline from the tab of the edit screen of the item in the shop:
     * a page is taken offline from its settings, so it has no address here.
     */
    #[Route(self::ITEM.'/unpublish', name: 'admin.cms.catalogue.content.unpublish', methods: ['POST'], requirements: self::REQUIREMENTS)]
    public function unpublish(Request $request, int $id, string $type): Response
    {
        return $this->actions->unpublish($request, $this->resolver->resolve($request, $id, $type));
    }
}

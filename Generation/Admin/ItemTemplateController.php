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
use OpenStudio\CmsBundle\Catalogue\ItemTemplates;
use OpenStudio\CmsBundle\Generation\Admin\ContentScreenActions;
use OpenStudio\CmsBundle\Generation\Admin\ContentTargetResolver;
use OpenStudio\CmsBundle\Generation\Admin\FieldsScreenTarget;
use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The page template of a catalogue item, picked on its content screen, the values of its fields, and the draft started
 * from the model of that template. All take the right to change the content. None puts anything online; no template any
 * more takes the values of its fields off.
 */
#[Route('/admin/cms/catalogue/{type}/{id}/content', name: 'admin.cms.catalogue.content.', requirements: ['type' => CatalogueItemType::ROUTE_REQUIREMENT, 'id' => '\d+'], methods: ['POST'])]
final readonly class ItemTemplateController
{
    public function __construct(
        private ContentTargetResolver $resolver,
        private ContentScreenActions $actions,
        private ItemTemplates $templates,
        private AdminControllerSupport $support,
    ) {
    }

    #[Route('/template', name: 'template')]
    public function choose(Request $request, int $id, string $type): Response
    {
        $this->actions->denyUnlessMayChange();
        $target = $this->resolver->resolve($request, $id, $type);
        $itemType = CatalogueItemType::from($type);
        $code = $request->request->getString('template');

        if ('' === $code) {
            $this->templates->leave($itemType, $id);
            $this->support->flash($request, 'success', $this->support->translate('This content follows no page template. Its sections did not change.'));

            return $this->actions->back($target);
        }

        try {
            $this->templates->follow($itemType, $id, $code);
            $this->support->flash($request, 'success', $this->support->translate('The page template is saved. The sections of the content did not change.'));
        } catch (\InvalidArgumentException) {
            $this->support->flash($request, 'danger', $this->support->translate('This page template does not apply to this content.'));
        }

        return $this->actions->back($target);
    }

    #[Route('/fields', name: 'fields')]
    public function saveFields(Request $request, int $id, string $type): Response
    {
        $target = $this->resolver->resolve($request, $id, $type);

        return $target instanceof FieldsScreenTarget ? $this->actions->saveFields($request, $target) : throw new NotFoundHttpException();
    }

    #[Route('/model', name: 'model')]
    public function startFromModel(Request $request, int $id, string $type): Response
    {
        $target = $this->resolver->resolve($request, $id, $type);
        $template = $this->templates->of(CatalogueItemType::from($type), $id);

        return $this->actions->startFromModel($request, $target, null === $template ? null : $this->templates->modelDraft($template, $target->locale()));
    }
}

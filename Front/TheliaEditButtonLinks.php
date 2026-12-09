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

namespace TheliaCMS\Front;

use OpenStudio\CmsBundle\Front\EditButtonLinks;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use TheliaCMS\Catalogue\PrintedDocuments;
use TheliaCMS\Page\Admin\EditLanguage;

/**
 * On Thelia the screens name the edited language by its id (`edit_language_id`), and a catalogue item
 * (product, category, folder, content) has a document of its own, which the button opens when the page
 * printed it.
 */
final readonly class TheliaEditButtonLinks implements EditButtonLinks
{
    public function __construct(
        private PrintedDocuments $printedDocuments,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function ofPage(int $pageId, string $locale): string
    {
        return $this->urls->generate('admin.cms.pages.content.edit', [
            'id' => $pageId,
            EditLanguage::PARAMETER => $this->languageId($locale),
        ]);
    }

    public function ofCatalogueItem(Request $request, string $locale): ?string
    {
        $item = $this->printedDocuments->itemOfThePage($request);

        if (null === $item) {
            return null;
        }

        [$type, $id] = $item;

        return $this->urls->generate('admin.cms.catalogue.content.edit', [
            'type' => $type->value,
            'id' => $id,
            EditLanguage::PARAMETER => $this->languageId($locale),
        ]);
    }

    private function languageId(string $locale): int
    {
        return ($this->lang($locale) ?? Lang::getDefaultLanguage())->getId();
    }

    private function lang(string $locale): ?Lang
    {
        $lang = LangQuery::create()->findOneByLocale($locale);

        return $lang instanceof Lang ? $lang : null;
    }
}

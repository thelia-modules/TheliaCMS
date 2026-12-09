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

namespace TheliaCMS\Tests\Integration\Page;

use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\Admin\PageForm;
use OpenStudio\CmsBundle\Page\Field\PageFields;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageI18nQuery;
use TheliaCMS\Model\CmsPageQuery;
use TheliaCMS\Page\PropelPageRows;

/**
 * The tests build a page the way they always did, as a `CmsPage` with the columns they want set, and save it here: the
 * writer takes the id and the form (`PageForm`) of what the model holds, and the model in hand then reads the table
 * again (it is the carrier of the test, the writer never touches it).
 */
final class SavedDraft
{
    /**
     * Saves the page in a language, created when the model is new, and gives its id.
     */
    public static function of(CmsPageWriter $writer, CmsPage $page, string $locale, PageDraft $draft): int
    {
        $wasNew = $page->isNew();
        $page->setLocale($locale);
        $id = $writer->saveDraft($wasNew ? null : (int) $page->getId(), $locale, $draft, self::formOf($page));

        $page->setId($id);
        $page->setNew(false);
        $page->reload();
        $page->setLocale($locale);
        $translation = $page->getTranslation($locale);
        $row = CmsPageI18nQuery::create()->filterById($id)->filterByLocale($locale)->findOne();

        if (null !== $row) {
            // The translation in hand holds what the test put in it: it reads what the table holds now.
            $translation->fromArray($row->toArray());
        }

        $translation->setNew(false);
        $translation->resetModified();

        return $id;
    }

    /**
     * The model of a type, as the page the table holds.
     */
    public static function model(CmsPageWriter $writer, string $type, string $locale, string $title): CmsPage
    {
        return CmsPageQuery::create()->findPk($writer->createModel($type, $locale, $title)) ?? throw new \LogicException('The model was not written.');
    }

    /**
     * The values of the fields of a page in a language, as the table holds them.
     *
     * @return array<string, int|float|string|bool|null>
     */
    public static function fieldValues(PageFields $fields, int $id, string $locale): array
    {
        $rows = new PropelPageRows();
        $page = $rows->find($id) ?? throw new \LogicException('No page '.$id);

        return $fields->valuesFrom($page, $rows->textsIn($id, $locale));
    }

    private static function formOf(CmsPage $page): PageForm
    {
        return new PageForm(
            parent: (int) $page->getParent(),
            pageType: (string) $page->getPageType(),
            visible: (int) $page->getVisible(),
            titleBand: (int) $page->getTitleBand(),
            imageId: null === $page->getImageId() ? null : (int) $page->getImageId(),
            tagId: null === $page->getTagId() ? null : (int) $page->getTagId(),
            publishAt: $page->getPublishAt(),
            unpublishAt: $page->getUnpublishAt(),
            model: (int) $page->getModel(),
            fixedUrl: $page->getFixedUrl(),
            chapo: $page->getChapo(),
            description: $page->getDescription(),
            metaTitle: $page->getMetaTitle(),
            metaDescription: $page->getMetaDescription(),
            ogTitle: $page->getOgTitle(),
            ogDescription: $page->getOgDescription(),
            ogImageId: null === $page->getOgImageId() ? null : (int) $page->getOgImageId(),
            twitterCard: $page->getTwitterCard(),
            canonical: $page->getCanonical(),
            noindex: (int) $page->getNoindex(),
            nofollow: (int) $page->getNofollow(),
        );
    }
}

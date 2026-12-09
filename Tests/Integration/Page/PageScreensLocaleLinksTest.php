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

use OpenStudio\CmsBundle\Page\Admin\LinkedPageKind;
use OpenStudio\CmsBundle\Page\Admin\LinkedPagesFinder;
use OpenStudio\CmsBundle\Page\Admin\PageFilters;
use OpenStudio\CmsBundle\Page\Admin\PageListPresenter;
use Propel\Runtime\ActiveQuery\Criteria;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use TheliaCMS\Locale\TheliaLanguages;
use TheliaCMS\Model\CmsTag;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The links the reads of the page screens build name the language being edited by its locale (`edit_locale=fr_FR`), whatever
 * language it is, and no longer by the identifier of a language of Thelia.
 */
final class PageScreensLocaleLinksTest extends CmsIntegrationTestCase
{
    public function testEveryLinkOfTheListNamesTheLanguageByItsLocale(): void
    {
        $other = $this->otherLanguage();
        $parent = $this->createPage('Locale links parent');
        $this->createPage('Locale links child', parent: (int) $parent->getId());

        foreach ([new PageFilters(), new PageFilters(search: 'Locale links'), new PageFilters(inside: (int) $parent->getId(), open: [(int) $parent->getId()]), new PageFilters(search: 'Locale links', sort: \OpenStudio\CmsBundle\Page\Admin\PageSort::Title)] as $filters) {
            $context = $this->getService(PageListPresenter::class)->present($filters, TheliaLanguages::from($other));
            $links = $this->linksOf($context);

            self::assertGreaterThan(4, \count($links), 'The list has links to check.');

            foreach ($links as $where => $link) {
                self::assertStringContainsString('edit_locale='.$other->getLocale(), $link, $where);
                self::assertStringNotContainsString('edit_language_id', $link, $where);
            }

            self::assertSame($other->getLocale(), $context['edit_locale']);
            self::assertSame($other->getLocale(), $context['filters']['hidden_params']['edit_locale'] ?? null, 'The filter form carries the language being edited.');
            self::assertArrayNotHasKey('edit_language_id', $context['filters']['hidden_params']);
        }
    }

    public function testTheListOfAPageBehindATagOrATypeIsOpenedInTheLanguageOfTheDrawer(): void
    {
        $other = $this->otherLanguage();
        $tag = (new CmsTag())->setName('Locale links tag');
        $tag->save();
        $page = $this->createPage('Locale links tagged');
        $page->setTagId($tag->getId())->save();
        $finder = $this->getService(LinkedPagesFinder::class);

        $byTag = $finder->find(LinkedPageKind::Tag, (string) $tag->getId(), $other->getLocale());
        $byType = $finder->find(LinkedPageKind::PageType, 'default', $other->getLocale());

        self::assertNotNull($byTag?->listUrl);
        self::assertNotNull($byType?->listUrl);
        self::assertStringContainsString('edit_locale='.$other->getLocale(), $byTag->listUrl);
        self::assertStringContainsString('edit_locale='.$other->getLocale(), $byType->listUrl);
        self::assertStringNotContainsString('edit_language_id', $byTag->listUrl.$byType->listUrl);
        self::assertNull($finder->find(LinkedPageKind::Tag, '2000000000', $other->getLocale()), 'A tag nobody holds is nothing.');
    }

    private function otherLanguage(): Lang
    {
        $other = LangQuery::create()->filterByLocale(Lang::getDefaultLanguage()->getLocale(), Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($other);

        return $other;
    }

    /**
     * Every address of the admin the context holds, with where it was found.
     *
     * @param array<array-key, mixed> $context
     *
     * @return array<string, string>
     */
    private function linksOf(array $context, string $path = ''): array
    {
        $links = [];

        foreach ($context as $key => $value) {
            if (\is_array($value)) {
                $links += $this->linksOf($value, $path.'.'.$key);
            } elseif (\is_string($value) && str_starts_with($value, '/admin/cms/')) {
                $links[$path.'.'.$key] = $value;
            }
        }

        return $links;
    }
}

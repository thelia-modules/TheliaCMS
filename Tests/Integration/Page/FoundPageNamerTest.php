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

use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\FoundPageNamer;
use Propel\Runtime\ActiveQuery\Criteria;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The pages a warning lists are named with the title they have and the name of the language they were found in, which the
 * link of the warning opens by its locale.
 */
final class FoundPageNamerTest extends CmsIntegrationTestCase
{
    public function testEachPageIsNamedWithTheTitleOfItsLanguageAndTheNameOfThatLanguage(): void
    {
        $first = Lang::getDefaultLanguage();
        $second = LangQuery::create()->filterByLocale($first->getLocale(), Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($second);
        $page = $this->createPage('Namer premier');
        $this->writer()->saveDraft((int) $page->getId(), $second->getLocale(), new \OpenStudio\CmsBundle\Page\Admin\PageDraft(title: 'Namer second'));

        $named = $this->getService(FoundPageNamer::class)->named([
            ['id' => (int) $page->getId(), 'locale' => $second->getLocale()],
            ['id' => (int) $page->getId(), 'locale' => $first->getLocale()],
        ], $first->getLocale());

        self::assertSame([
            ['id' => (int) $page->getId(), 'locale' => $second->getLocale(), 'language' => trim((string) $second->getTitle()), 'title' => 'Namer second'],
            ['id' => (int) $page->getId(), 'locale' => $first->getLocale(), 'language' => trim((string) $first->getTitle()), 'title' => 'Namer premier'],
        ], $named);
        self::assertNotSame($named[0]['language'], $named[1]['language'], 'Two languages, two names.');
    }

    public function testAPageHeldInNoLanguageOfTheShopIsNamedByItsLocaleAndAPageWithNoTitleByItsNumber(): void
    {
        $page = $this->createPage('Namer lost');

        $named = $this->getService(FoundPageNamer::class)->named([['id' => (int) $page->getId(), 'locale' => 'zz_ZZ']], Lang::getDefaultLanguage()->getLocale());

        self::assertSame('zz_ZZ', $named[0]['language']);
        self::assertSame('Namer lost', $named[0]['title'], 'The title of the language of the screen, the page having none in the language it was found in.');
        self::assertSame([], $this->getService(FoundPageNamer::class)->named([], 'en_US'));
    }

    public function testEveryLanguageOfTheShopIsNamedActiveOrNot(): void
    {
        $other = LangQuery::create()->filterByLocale(Lang::getDefaultLanguage()->getLocale(), Criteria::NOT_EQUAL)->findOne();
        self::assertNotNull($other);
        $other->setActive(0)->save();
        Lang::resetActiveLangsCache();
        $page = $this->createPage('Namer inactive');

        try {
            $named = $this->getService(FoundPageNamer::class)->named([['id' => (int) $page->getId(), 'locale' => $other->getLocale()]], Lang::getDefaultLanguage()->getLocale());

            self::assertSame(trim((string) $other->getTitle()), $named[0]['language']);
            self::assertNotNull($this->getService(Languages::class)->find($other->getLocale()));
        } finally {
            Lang::resetActiveLangsCache();
        }
    }
}

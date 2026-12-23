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

namespace TheliaCMS\Tests\Integration\BackOffice;

use OpenStudio\CmsBundle\Media\CmsMediaLibrary;
use PHPUnit\Framework\Attributes\DataProvider;
use Propel\Runtime\ActiveQuery\Criteria;
use Symfony\Component\DomCrawler\Crawler;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use TheliaCMS\Model\CmsMenu;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;
use TheliaLibrary\Model\LibraryImage;

/**
 * The language switcher of a screen opens the language chosen, whatever parameter named the language before.
 */
final class LanguageSwitcherTest extends AdminScreenTestCase
{
    private const string LINKS = '[data-testid="bo-language-switcher"] a.dropdown-item';

    /**
     * @return iterable<string, array{string}>
     */
    public static function screens(): iterable
    {
        yield 'the list of pages' => ['/admin/cms/pages'];
        yield 'the settings of a page' => ['/admin/cms/pages/%d'];
        yield 'the content of a page' => ['/admin/cms/pages/%d/content'];
        yield 'the entry of a menu' => ['/admin/cms/menus/%d/entries/new'];
        yield 'a new form' => ['/admin/cms/forms/new'];
        yield 'a field of a page type' => ['/admin/cms/settings/page-types/default/fields/new'];
        yield 'the sheet of a media' => ['/admin/cms/media/%d'];
        yield 'the medias to describe' => ['/admin/cms/media/describe'];
    }

    #[DataProvider('screens')]
    public function testTheLanguageChosenIsOpenedFromALinkThatNamesAnotherByItsLocale(string $path): void
    {
        $this->assertTheSwitcherOpensTheOtherLanguage($path, static fn (Lang $edited, Lang $other): array => ['edit_locale' => $edited->getLocale()]);
    }

    #[DataProvider('screens')]
    public function testTheLanguageChosenIsOpenedFromALinkThatNamesAnotherByItsId(string $path): void
    {
        $this->assertTheSwitcherOpensTheOtherLanguage($path, static fn (Lang $edited, Lang $other): array => ['edit_language_id' => $edited->getId()]);
    }

    #[DataProvider('screens')]
    public function testTheLanguageChosenIsOpenedFromALinkThatCarriesBothParameters(string $path): void
    {
        $this->assertTheSwitcherOpensTheOtherLanguage($path, static fn (Lang $edited, Lang $other): array => ['edit_locale' => $edited->getLocale(), 'edit_language_id' => $other->getId()]);
    }

    /**
     * @param \Closure(Lang, Lang): array<string, mixed> $language
     */
    private function assertTheSwitcherOpensTheOtherLanguage(string $path, \Closure $language): void
    {
        $edited = Lang::getDefaultLanguage();
        $other = LangQuery::create()->filterByLocale($edited->getLocale(), Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertInstanceOf(Lang::class, $other);
        $return = '/admin/cms/pages?search=a&sort=title';
        $url = \sprintf($path, $this->idFor($path));

        $screen = $this->screen($url.'?'.http_build_query(['return' => $return, ...$language($edited, $other)]));
        self::assertSame($edited->getCode(), $this->current($screen), 'The screen opens in the language of its link.');

        $link = (string) $screen->filter(\sprintf('[data-testid="bo-language-switcher-%s"]', $other->getCode()))->attr('href');
        parse_str((string) parse_url($link, \PHP_URL_QUERY), $query);

        self::assertSame($url, parse_url($link, \PHP_URL_PATH));
        self::assertSame(['return' => $return, 'edit_locale' => $other->getLocale()], $query, 'The language is named once, the rest of the address kept.');
        self::assertSame($other->getCode(), $this->current($this->screen($link)), 'The language chosen is the one opened.');
    }

    private function idFor(string $path): int
    {
        if (str_starts_with($path, '/admin/cms/menus/')) {
            $menu = (new CmsMenu())->setCode('language-switcher');
            $menu->setLocale($this->locale())->setTitle('Language switcher');
            $menu->save();

            return (int) $menu->getId();
        }

        if (str_starts_with($path, '/admin/cms/media')) {
            $image = (new LibraryImage())->setFileName('language-switcher.jpg')->setWidth(800)->setHeight(600)->setDecorative(0);
            $image->setLocale($this->locale())->setTitle('Language switcher');
            $image->save();
            $this->getService(CmsMediaLibrary::class)->tag((int) $image->getId());

            return (int) $image->getId();
        }

        return (int) $this->createPage('Language switcher')->getId();
    }

    private function current(Crawler $screen): string
    {
        $current = $screen->filter(self::LINKS.'[aria-current="true"]');
        self::assertSame(1, $current->count(), 'One language is marked as the one edited.');

        return str_replace('bo-language-switcher-', '', (string) $current->attr('data-testid'));
    }
}

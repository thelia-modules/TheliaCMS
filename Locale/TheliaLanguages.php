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

namespace TheliaCMS\Locale;

use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Locale\Languages;
use Symfony\Component\HttpFoundation\Request;
use Thelia\Domain\Localization\Service\LangService;
use Thelia\Model\ConfigQuery;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use TheliaCMS\Page\Admin\EditLanguage;

/**
 * The languages of the shop: the `lang` table, its positions and its default.
 *
 * The visitor reads the language Thelia keeps in the session of the main
 * request; the edited language is the one the back office keeps for every
 * screen, products and folders included (`edit_language_id`, see
 * EditLanguage). A language has a domain of its own only while the shop
 * serves one domain per language (`one_domain_foreach_lang`).
 */
final readonly class TheliaLanguages implements Languages
{
    public function __construct(
        private LangService $langService,
        private EditLanguage $editLanguage,
    ) {
    }

    public function active(): array
    {
        $languages = [];

        foreach (LangQuery::create()->filterByActive(true)->orderByPosition()->orderById()->find() as $lang) {
            $languages[] = self::from($lang);
        }

        return $languages;
    }

    public function default(): Language
    {
        return self::from(Lang::getDefaultLanguage());
    }

    public function find(string $locale): ?Language
    {
        $lang = LangQuery::create()->findOneByLocale($locale);

        return $lang instanceof Lang ? self::from($lang) : null;
    }

    public function visitor(): Language
    {
        return self::from($this->langService->getLang() ?? Lang::getDefaultLanguage());
    }

    /** The root of a Thelia site answers in whichever language the visitor asks for (the language of the session or of the domain). */
    public function rootServes(string $locale): bool
    {
        return true;
    }

    public function edited(Request $request): Language
    {
        return self::from($this->editLanguage->resolve($request));
    }

    /**
     * The language of a row of the shop, for the code that still holds one.
     */
    public static function from(Lang $lang): Language
    {
        $domain = trim((string) $lang->getUrl());

        return new Language(
            (string) $lang->getLocale(),
            (string) $lang->getCode(),
            (string) $lang->getTitle(),
            '' !== $domain && ConfigQuery::isMultiDomainActivated() ? $domain : null,
            (bool) $lang->getActive(),
            (bool) $lang->getVisible(),
        );
    }
}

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

namespace TheliaCMS\Page\Admin;

use OpenStudio\CmsBundle\Locale\EditedLocale;
use Symfony\Component\HttpFoundation\Request;
use Thelia\Core\HttpFoundation\Session\Session as TheliaSession;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;

/**
 * Language whose translation is being edited — independent from the language
 * the back office itself is displayed in.
 *
 * `edit_locale` is the parameter of the screens that moved to the neutral layout (the same on every host),
 * `edit_language_id` the one the back-office language switcher already writes, which the links of the other
 * screens and the screens of the shop still carry. The choice is stored in the session the rest of the back office
 * reads, so switching language on a CMS screen carries over to the product and
 * folder screens, and the other way round.
 */
final readonly class EditLanguage
{
    public const string PARAMETER = 'edit_language_id';

    public function resolve(Request $request): Lang
    {
        $active = $this->activeLanguages();
        $session = $request->hasSession() ? $request->getSession() : null;
        $requested = $this->requested($request, $active);

        if ($requested instanceof Lang) {
            if ($session instanceof TheliaSession) {
                $session->setAdminEditionLang($requested);
            }

            return $requested;
        }

        $current = $session instanceof TheliaSession ? $session->getAdminEditionLang() : Lang::getDefaultLanguage();

        foreach ($active as $lang) {
            if ($lang->getId() === $current->getId()) {
                return $lang;
            }
        }

        // The stored language has since been switched off.
        return $active[0] ?? Lang::getDefaultLanguage();
    }

    /**
     * The language the request asks for among the active ones: by locale first (the screens that moved to the
     * neutral parameter), then by id (the links of the screens that did not, and the screens of the shop).
     *
     * @param list<Lang> $active
     */
    private function requested(Request $request, array $active): ?Lang
    {
        $locale = $request->query->getString(EditedLocale::PARAMETER);

        if ('' !== $locale) {
            foreach ($active as $lang) {
                if ($lang->getLocale() === $locale || $lang->getCode() === $locale) {
                    return $lang;
                }
            }
        }

        $id = $request->query->getInt(self::PARAMETER);

        foreach ($active as $lang) {
            if ($lang->getId() === $id) {
                return $lang;
            }
        }

        return null;
    }

    /**
     * The languages the shop has switched on, in their order, to choose one.
     *
     * @return list<array{id: int, title: string, locale: string}>
     */
    public function choices(): array
    {
        return array_map(
            static fn (Lang $lang): array => ['id' => (int) $lang->getId(), 'title' => (string) $lang->getTitle(), 'locale' => (string) $lang->getLocale()],
            $this->activeLanguages(),
        );
    }

    /**
     * Only languages the shop has switched on: offering a translation tab for a
     * disabled language invites work that is never published.
     *
     * @return list<Lang>
     */
    private function activeLanguages(): array
    {
        return array_values(iterator_to_array(
            LangQuery::create()->filterByActive(1)->orderByPosition()->orderById()->find(),
            false
        ));
    }
}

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

use Thelia\Model\Lang;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `cms_language_id(locale)`: the id the shop gives the language of a locale, which the language switcher of the Thelia
 * back office (`BoLanguageSwitcher`) is given. Null for a locale the shop does not have or has switched off.
 */
final class TheliaLanguageIds extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [new TwigFunction('cms_language_id', $this->idOf(...))];
    }

    public function idOf(string $locale): ?int
    {
        // The languages the shop has switched on, kept by the model for the request: no statement of its own when something read them before.
        foreach (Lang::getActiveLangs() as $language) {
            if ($language->getLocale() === $locale) {
                return (int) $language->getId();
            }
        }

        return null;
    }
}

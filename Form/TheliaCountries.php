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

namespace TheliaCMS\Form;

use OpenStudio\CmsBundle\Form\Countries;
use OpenStudio\CmsBundle\Form\CountryChoices;
use OpenStudio\CmsBundle\Locale\Languages;
use Thelia\Model\CountryQuery;

/**
 * The countries of the shop that are visible, as the shop names them.
 *
 * A country nobody translated into the language is named by intl from its ISO
 * code, then by the default language: dropping it would take it out of the
 * list without anybody noticing.
 */
final readonly class TheliaCountries implements Countries
{
    public function __construct(
        private Languages $languages,
    ) {
    }

    public function names(string $locale): array
    {
        $fallback = $this->languages->default()->locale;
        $names = [];

        foreach (CountryQuery::create()->filterByVisible(1)->find() as $country) {
            $name = trim((string) $country->setLocale($locale)->getTitle());

            if ('' === $name) {
                $name = CountryChoices::regionName((string) $country->getIsoalpha2(), $locale);
            }

            if ('' === $name && $fallback !== $locale) {
                $name = trim((string) $country->setLocale($fallback)->getTitle());
            }

            if ('' !== $name) {
                $names[] = $name;
            }
        }

        return $names;
    }
}

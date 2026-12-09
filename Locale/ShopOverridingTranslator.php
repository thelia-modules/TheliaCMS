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

use OpenStudio\CmsBundle\Locale\TranslationDomain;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use TheliaCMS\Compat\Legacy2x;

/**
 * The translator the services of the core receive on a Thelia shop (`ShopTranslationsCompiler` hands it to them in place of the
 * translator of Thelia): a text of the core a shop overrode in `local/I18n/symfony/<domain>.<locale>.yaml` is said as the shop wrote
 * it, from the PHP of the core as from a Twig template.
 *
 * Order, for a text the core asks under `openstudio_cms`: the override written under `openstudio_cms`, the override written under
 * `theliacms` (the old domain, deprecated until 4.0), then the text of the core, from the translator of Thelia, unchanged. A text
 * asked under any other domain goes to the translator of Thelia as it is.
 *
 * What says "overridden": the translator of the framework (`translator`, the one Twig reads) holds the overlay of the shop, so
 * `getCatalogue($locale)->defines()` is true for a key the shop wrote for that locale. On a host that registers the bundle (Flex does,
 * measured on Thelia `main` and 3.4.0) it also holds the texts of the core under `openstudio_cms`: there, a text of that domain is an
 * override only when it differs from the one the translator of Thelia says (a shop that writes the core's own words says nothing
 * more). The catalogues are built once per locale and kept by the framework, so a read costs a lookup.
 */
final readonly class ShopOverridingTranslator implements TranslatorInterface, LocaleAwareInterface
{
    public function __construct(
        private TranslatorInterface&LocaleAwareInterface $theliaTranslator,
        private TranslatorInterface&TranslatorBagInterface $frameworkTranslator,
    ) {
    }

    public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
    {
        if (TranslationDomain::NAME !== $domain) {
            return $this->theliaTranslator->trans($id, $parameters, $domain, $locale);
        }

        $locale ??= $this->theliaTranslator->getLocale();
        $catalogue = $this->frameworkTranslator->getCatalogue($locale);
        $ofTheCore = $this->theliaTranslator->trans($id, $parameters, $domain, $locale);

        foreach ([TranslationDomain::NAME, Legacy2x::TRANSLATION_DOMAIN] as $overridden) {
            if (!$catalogue->defines($id, $overridden)) {
                continue;
            }

            $text = $this->frameworkTranslator->trans($id, $parameters, $overridden, $locale);

            // A host that registers the bundle (Flex does) has the core's own texts in the catalogue of the framework too, so
            // `defines()` is true for every text: the new domain overrides only when it says something else than the core.
            if (TranslationDomain::NAME === $overridden && $text === $ofTheCore) {
                continue;
            }

            if (Legacy2x::TRANSLATION_DOMAIN === $overridden) {
                trigger_deprecation('thelia/cms-module', '3.0', 'The shop overrides the text "%s" of the core in the domain "%s" of local/I18n: write it under "%s". The old domain is no longer read for the texts of the core in 4.0.', $id, Legacy2x::TRANSLATION_DOMAIN, TranslationDomain::NAME);
            }

            return $text;
        }

        return $ofTheCore;
    }

    public function getLocale(): string
    {
        return $this->theliaTranslator->getLocale();
    }

    public function setLocale(string $locale): void
    {
        $this->theliaTranslator->setLocale($locale);
    }
}

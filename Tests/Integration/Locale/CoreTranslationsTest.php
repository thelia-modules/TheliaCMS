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

namespace TheliaCMS\Tests\Integration\Locale;

use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Tests\Support\BundleFiles;
use Symfony\Contracts\Translation\TranslatorInterface;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\TheliaCMS;

/**
 * The translator of Thelia reads the catalogue of the core under `openstudio_cms` (handed over by
 * `CoreTranslationsCompiler`) and the few texts of the adapter under `theliacms` (`I18n/`), each in its own domain.
 */
final class CoreTranslationsTest extends IntegrationTestCase
{
    public function testAKeyOfTheCoreIsTranslatedUnderTheDomainOfTheCore(): void
    {
        $french = $this->catalogue('translations/openstudio_cms.fr_FR.php');
        self::assertNotSame('Add a tag', $french['Add a tag']);

        self::assertSame($french['Add a tag'], $this->translator()->trans('Add a tag', [], TranslationDomain::NAME, 'fr_FR'));
        self::assertSame($french['Back to tags'], $this->translator()->trans('Back to tags', [], 'openstudio_cms', 'fr_FR'));
    }

    public function testAKeyOfTheAdapterIsTranslatedUnderTheDomainOfTheAdapter(): void
    {
        $french = $this->catalogue('I18n/fr_FR.php');
        self::assertNotSame('Folders', $french['Folders']);

        self::assertSame($french['Folders'], $this->translator()->trans('Folders', [], TheliaCMS::DOMAIN_NAME, 'fr_FR'));
    }

    public function testEachDomainKeepsToItsOwnKeys(): void
    {
        $french = $this->catalogue('translations/openstudio_cms.fr_FR.php');
        self::assertSame($french['Add a tag'], $this->translator()->trans('Add a tag', [], TheliaCMS::DOMAIN_NAME, 'fr_FR'), 'A key of the core is read under the domain of the adapter too: the 2.x fallback, deprecated until 4.0 (LegacyTranslationDomainCompiler).');
        self::assertSame('Pages online', $this->translator()->trans('Pages online', [], TranslationDomain::NAME, 'fr_FR'), 'A key of the adapter is not in the catalogue of the core.');
    }

    public function testTheGermanCatalogueOfTheCoreIsRead(): void
    {
        $german = $this->catalogue('translations/openstudio_cms.de_DE.php');
        self::assertNotSame([], $german);

        foreach ($german as $key => $text) {
            self::assertSame($text, $this->translator()->trans((string) $key, [], TranslationDomain::NAME, 'de_DE'));
        }
    }

    private function translator(): TranslatorInterface
    {
        $translator = $this->getService(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        return $translator;
    }

    /**
     * @return array<string, string>
     */
    private function catalogue(string $file): array
    {
        $root = str_starts_with($file, 'translations/') ? BundleFiles::root() : \dirname(__DIR__, 3);
        $catalogue = require $root.'/'.$file;
        self::assertIsArray($catalogue);

        return $catalogue;
    }
}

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

namespace TheliaCMS\Tests\Integration\Form;

use OpenStudio\CmsBundle\Form\Countries;
use OpenStudio\CmsBundle\Form\CountryChoices;
use OpenStudio\CmsBundle\Tests\Contract\Form\CountriesContract;
use Thelia\Model\Country;
use Thelia\Model\CountryQuery;
use TheliaCMS\Form\TheliaCountries;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The countries of the shop on Thelia: the visible ones, named as the shop
 * names them, else by intl from the ISO code, else in the default language.
 */
final class TheliaCountriesTest extends CmsIntegrationTestCase
{
    use CountriesContract;

    protected function countries(): Countries
    {
        return $this->getService(TheliaCountries::class);
    }

    public function testACountryThatIsNotVisibleIsLeftOut(): void
    {
        $this->country('XK', visible: 1, titles: ['en_US' => 'Shown Test Land']);
        $this->country('QQ', visible: 0, titles: ['en_US' => 'Hidden Test Land']);

        $names = $this->countries()->names('en_US');

        self::assertContains('Shown Test Land', $names);
        self::assertNotContains('Hidden Test Land', $names);
    }

    public function testACountryWithoutATitleInTheLanguageIsNamedByIntlFromItsCode(): void
    {
        $this->country('XK', visible: 1, titles: ['en_US' => 'Shown Test Land']);

        $italian = $this->countries()->names('it_IT');
        $name = CountryChoices::regionName('XK', 'it_IT');

        self::assertNotSame('', $name, 'The control: intl names Kosovo in Italian.');
        self::assertContains($name, $italian);
        self::assertNotContains('Shown Test Land', $italian, 'A title in another language does not stand in when intl can name the country.');
    }

    public function testACountryIntlCannotNameTakesItsTitleInTheDefaultLanguage(): void
    {
        $this->country('QQ', visible: 1, titles: ['en_US' => 'Default Language Land']);

        self::assertSame('', CountryChoices::regionName('QQ', 'fr_FR'), 'The control: intl never names QQ, a code user-assigned in ISO 3166, in any language.');
        self::assertContains('Default Language Land', $this->countries()->names('fr_FR'));
    }

    public function testATitleIsKeptWithoutItsSpacesAndABlankOneIsNoTitle(): void
    {
        $this->country('XK', visible: 1, titles: ['en_US' => '  Padded Test Land  ', 'it_IT' => '   ']);

        $english = $this->countries()->names('en_US');
        $italian = $this->countries()->names('it_IT');

        self::assertContains('Padded Test Land', $english);
        self::assertNotContains('  Padded Test Land  ', $english);
        self::assertContains(CountryChoices::regionName('XK', 'it_IT'), $italian, 'A blank title is no title: intl names the country.');
        self::assertNotContains('   ', $italian);
    }

    public function testACountryNoLanguageNamesIsLeftOut(): void
    {
        $this->country('QQ', visible: 1, titles: ['fr_FR' => 'Terre Française Seule']);

        $names = $this->countries()->names('it_IT');

        self::assertNotContains('Terre Française Seule', $names);
        self::assertNotContains('', $names);
        self::assertNotContains('QQ', $names);
    }

    /**
     * @param array<string, string> $titles by locale
     */
    private function country(string $isoAlpha2, int $visible, array $titles): void
    {
        self::assertNull(CountryQuery::create()->findOneByIsoalpha2($isoAlpha2), 'The shop of the test holds no country with the code of the case.');

        $country = (new Country())->setVisible($visible)->setIsocode('9'.\ord($isoAlpha2[0]))->setIsoalpha2($isoAlpha2)->setIsoalpha3($isoAlpha2.'Z');

        foreach ($titles as $locale => $title) {
            $country->setLocale($locale)->setTitle($title);
        }

        $country->save();
    }
}

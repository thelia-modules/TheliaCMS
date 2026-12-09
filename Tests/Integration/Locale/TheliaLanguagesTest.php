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

use OpenStudio\CmsBundle\Locale\EditedLocale;
use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Tests\Contract\Locale\LanguagesContract;
use Propel\Runtime\ActiveQuery\Criteria;
use Symfony\Component\HttpFoundation\Request as HttpRequest;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Thelia\Core\HttpFoundation\Request;
use Thelia\Core\HttpFoundation\Session\Session;
use Thelia\Model\ConfigQuery;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Locale\TheliaLanguages;
use TheliaCMS\Page\Admin\EditLanguage;

/**
 * The languages of the shop on Thelia: the `lang` table, the language Thelia
 * keeps in the session of a visitor, and the edited language the back office
 * keeps for every screen.
 */
final class TheliaLanguagesTest extends IntegrationTestCase
{
    use LanguagesContract;

    /** @var list<HttpRequest> */
    private array $setAside = [];

    protected function tearDown(): void
    {
        $requests = $this->requests();

        while (null !== $requests->pop()) {
            // The requests of the test go.
        }

        foreach ($this->setAside as $request) {
            $requests->push($request);
        }

        // The rows come back with the transaction; what was read of them goes now.
        Lang::resetDefaultLanguageCache();
        Lang::resetActiveLangsCache();
        ConfigQuery::resetCache();

        parent::tearDown();
    }

    public function testTheRootOfAShopServesEveryLanguageWhateverItsDomain(): void
    {
        $languages = $this->languagesWith([
            new Language('fr_FR', 'fr', 'Français'),
            new Language('en_US', 'en', 'English', 'https://en.atelier-lune.example'),
            new Language('it_IT', 'it', 'Italiano'),
        ]);

        foreach (['fr_FR', 'en_US', 'it_IT'] as $locale) {
            self::assertTrue($languages->rootServes($locale), $locale.': Thelia answers in the language of the session on the root, so the home page leaves its address for it.');
        }
    }

    public function testADomainIsTheLanguagesOwnOnlyWhileTheShopServesOneDomainPerLanguage(): void
    {
        $languages = $this->languagesWith([
            new Language('fr_FR', 'fr', 'Français'),
            new Language('en_US', 'en', 'English', 'https://en.atelier-lune.example'),
        ]);
        ConfigQuery::write('one_domain_foreach_lang', '0');
        ConfigQuery::resetCache();

        self::assertNull($languages->find('en_US')?->domain, 'The address stays in the row, unused.');
    }

    public function testALegacyLinkByIdStillEditsItsLanguage(): void
    {
        $languages = $this->languagesWith($this->site());
        $session = $this->newSession();
        $id = LangQuery::create()->findOneByLocale('en_US')?->getId();
        $request = Request::create('http://localhost/admin/cms', 'GET', [EditLanguage::PARAMETER => $id]);
        $request->setSession($session);

        self::assertSame('en_US', $languages->edited($request)->locale);
        self::assertSame('en_US', $languages->edited($this->askingToEdit(null, $session))->locale, 'The next screen edits it too.');
    }

    public function testALanguageIsAskedByItsCodeToo(): void
    {
        $languages = $this->languagesWith($this->site());
        $request = Request::create('http://localhost/admin/cms', 'GET', [EditedLocale::PARAMETER => 'it']);
        $request->setSession($this->newSession());

        self::assertSame('it_IT', $languages->edited($request)->locale);
    }

    public function testALocaleBeatsAnIdWhenBothAreAsked(): void
    {
        $languages = $this->languagesWith($this->site());
        $id = LangQuery::create()->findOneByLocale('fr_FR')?->getId();
        $request = Request::create('http://localhost/admin/cms', 'GET', [EditLanguage::PARAMETER => $id, EditedLocale::PARAMETER => 'en_US']);
        $request->setSession($this->newSession());

        self::assertSame('en_US', $languages->edited($request)->locale);
    }

    public function testALanguageChosenByLocaleIsTheOneTheSessionOfTheShopHoldsAfterwards(): void
    {
        $languages = $this->languagesWith($this->site());
        $session = $this->newSession();
        self::assertInstanceOf(Session::class, $session);

        $languages->edited($this->askingToEdit('en_US', $session));

        self::assertSame('en_US', $session->getAdminEditionLang()->getLocale(), 'The product and folder screens of the shop follow the choice.');
    }

    protected function languagesWith(array $languages): Languages
    {
        $given = array_map(static fn (Language $language): string => $language->locale, $languages);
        LangQuery::create()->filterByLocale($given, Criteria::NOT_IN)->update(['Active' => 0, 'ByDefault' => 0, 'Position' => 100]);
        $ownDomains = false;

        foreach ($languages as $position => $language) {
            $lang = LangQuery::create()->findOneByLocale($language->locale) ?? (new Lang())
                ->setLocale($language->locale)
                ->setDateFormat('d/m/Y')
                ->setTimeFormat('H:i:s')
                ->setDecimalSeparator(',')
                ->setThousandsSeparator(' ')
                ->setDecimals('2');
            $lang->setCode($language->code)
                ->setTitle($language->title)
                ->setUrl($language->domain ?? '')
                ->setActive($language->active ? 1 : 0)
                ->setVisible($language->visible ? 1 : 0)
                ->setByDefault(0 === $position ? 1 : 0)
                ->setPosition($position + 1)
                ->save();
            $ownDomains = $ownDomains || null !== $language->domain;
        }

        ConfigQuery::write('one_domain_foreach_lang', $ownDomains ? '1' : '0');
        ConfigQuery::resetCache();
        Lang::resetDefaultLanguageCache();
        Lang::resetActiveLangsCache();

        /** @var Languages $adapter */
        $adapter = $this->getService(TheliaLanguages::class);

        return $adapter;
    }

    protected function visitIn(?string $locale): void
    {
        $requests = $this->requests();

        while (null !== $request = $requests->pop()) {
            $this->setAside[] = $request;
        }

        if (null === $locale) {
            return;
        }

        $session = new Session(new MockArraySessionStorage());
        $session->setLang(LangQuery::create()->findOneByLocale($locale) ?? self::fail('No language '.$locale.' in the shop.'));
        $request = Request::create('http://localhost/');
        $request->setSession($session);
        $requests->push($request);
    }

    protected function newSession(): SessionInterface
    {
        return new Session(new MockArraySessionStorage());
    }

    protected function askingToEdit(?string $locale, SessionInterface $session): HttpRequest
    {
        $parameters = [];

        if (null !== $locale) {
            // A screen of the module asks by locale, whichever the language of the shop.
            $parameters[EditedLocale::PARAMETER] = $locale;
        }

        $request = Request::create('http://localhost/admin/cms', 'GET', $parameters);
        $request->setSession($session);

        return $request;
    }

    private function requests(): RequestStack
    {
        /** @var RequestStack $requests */
        $requests = $this->getService(RequestStack::class);

        return $requests;
    }
}

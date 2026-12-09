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

namespace TheliaCMS\Tests\Integration\Compat;

use OpenStudio\CmsBundle\Form\Admin\CmsFormWriter;
use OpenStudio\CmsBundle\Form\Admin\FormSettings;
use OpenStudio\CmsBundle\Form\FormCatalog;
use OpenStudio\CmsBundle\Form\Front\FormSubmission;
use OpenStudio\CmsBundle\Form\Front\SubmissionOutcomeKind;
use OpenStudio\CmsBundle\Tests\Support\BundleFiles;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunClassInSeparateProcess;
use Propel\Runtime\Propel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Contracts\Translation\TranslatorInterface;
use Thelia\Core\Translation\Overlay\TranslationOverlayWriter;
use Thelia\Model\Map\ProductTableMap;
use TheliaCMS\Locale\ShopOverridingTranslator;
use TheliaCMS\Locale\ShopTranslationsCompiler;
use Twig\Environment;

/**
 * A shop that overrides a text of the core in `local/I18n/symfony/<domain>.<locale>.yaml`, measured from the outside: the override is
 * written through the public writer of Thelia, a kernel is booted after it (the writer drops the compiled catalogues, the next
 * request reads the new wording), and the text is read where a visitor reads it, from a Twig template and from a `trans()` of the PHP
 * of the core, under `openstudio_cms` and under `theliacms`.
 *
 * The override a test writes is removed in `tearDown()`; nothing is left in `local/I18n/symfony/`.
 */
#[RunClassInSeparateProcess]
final class LocalOverrideTest extends BootsItsOwnKernel
{
    /** A text of the core, shown in Twig by the filter `trans` and by PHP (`FormSubmission`) when a form is closed. */
    private const string CLOSED = 'This form is closed and no longer accepts messages.';

    /** The language of the visitor in the PHP case: the kernel of the tests has no request that says another. */
    private const string LOCALE = 'en_US';

    /** @var list<array{string, string}> the domain and the locale of each override written */
    private array $overridden = [];

    protected static function kernelClass(): string
    {
        return CompatKernel::class;
    }

    protected function tearDown(): void
    {
        // A test skipped before it wrote anything (a core with no writer) has nothing to remove.
        if ([] === $this->overridden) {
            return;
        }

        $writer = static::getContainer()->get(TranslationOverlayWriter::class);

        foreach ($this->overridden as [$domain, $locale]) {
            $writer->write($domain, $locale, [self::CLOSED => null]);
        }

        $this->overridden = [];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function domains(): iterable
    {
        yield 'openstudio_cms' => ['openstudio_cms'];
        yield 'theliacms' => ['theliacms'];
    }

    #[DataProvider('domains')]
    public function testWhatATwigTemplateReadsOfAnOverrideUnderTheDomain(string $domain): void
    {
        $french = require BundleFiles::path('translations/openstudio_cms.fr_FR.php');
        self::assertNotSame(self::CLOSED, $french[self::CLOSED]);

        // Before the override: the text of the core in French, under the new domain and under the old one.
        self::assertSame($french[self::CLOSED], $this->rendered($domain));

        $this->override($domain, 'fr_FR', 'Overridden for Twig under '.$domain);

        self::assertSame('Overridden for Twig under '.$domain, $this->rendered($domain), 'The override reaches the filter `trans` of Twig, in both domains.');
    }

    private function rendered(string $domain): string
    {
        return static::getContainer()->get(Environment::class)
            ->createTemplate('{{ message|trans({}, domain, locale) }}')
            ->render(['message' => self::CLOSED, 'domain' => $domain, 'locale' => 'fr_FR']);
    }

    /**
     * Lot 9L: the `trans()` of the PHP of the core goes through the translator of the adapter (`ShopOverridingTranslator`), which
     * reads the override of the shop, under `openstudio_cms` and under `theliacms`, before the text of the core.
     */
    #[DataProvider('domains')]
    public function testTheTransOfThePhpOfTheCoreReadsAnOverrideInEitherDomain(string $domain): void
    {
        $this->override($domain, self::LOCALE, 'Overridden for PHP under '.$domain);

        self::assertSame('Overridden for PHP under '.$domain, $this->closedFormMessage($domain));
    }

    public function testTheTwoDomainsWrittenForTheSameKeyLetOpenstudioCmsWin(): void
    {
        $this->override('theliacms', self::LOCALE, 'Overridden under the old domain');
        $this->override('openstudio_cms', self::LOCALE, 'Overridden under the new domain');

        self::assertSame('Overridden under the new domain', $this->closedFormMessage('both'));
    }

    public function testAnOverrideRemovedGivesTheTextOfTheCoreBack(): void
    {
        $this->override('openstudio_cms', self::LOCALE, 'Overridden, then removed');
        self::assertSame('Overridden, then removed', $this->closedFormMessage('removal'));

        $this->override('openstudio_cms', self::LOCALE, null);

        self::assertSame(self::CLOSED, $this->closedFormMessage('removed'));
    }

    /** What the shop did not override stays what the core says, in each language the core ships. */
    #[DataProvider('locales')]
    public function testATextThatIsNotOverriddenStaysTheOneOfTheCore(string $locale): void
    {
        $core = require BundleFiles::path('translations/openstudio_cms.'.$locale.'.php');

        self::assertSame($core[self::CLOSED] ?? self::CLOSED, $this->translatorOfTheAdapter()->trans(self::CLOSED, [], 'openstudio_cms', $locale));
    }

    /** The override of one locale is not said in the other. */
    public function testAnOverrideOfOneLocaleIsNotSaidInTheOther(): void
    {
        $this->override('openstudio_cms', 'fr_FR', 'Surchargé pour le français');

        self::assertSame('Surchargé pour le français', $this->translatorOfTheAdapter()->trans(self::CLOSED, [], 'openstudio_cms', 'fr_FR'));
        self::assertSame(self::CLOSED, $this->translatorOfTheAdapter()->trans(self::CLOSED, [], 'openstudio_cms', 'en_US'));
    }

    /** The placeholders of the text of the core are filled in the override as they are in the original. */
    public function testAnOverrideKeepsItsPlaceholders(): void
    {
        $this->override('openstudio_cms', self::LOCALE, 'Closed for %name%');

        self::assertSame('Closed for Ada', $this->translatorOfTheAdapter()->trans(self::CLOSED, ['%name%' => 'Ada'], 'openstudio_cms', self::LOCALE));
    }

    /** The override is a text of the core under its domain: the same words asked under another domain are not touched. */
    public function testAnOverrideDoesNotReachAnotherDomain(): void
    {
        $this->override('openstudio_cms', self::LOCALE, 'Overridden for the core only');

        self::assertSame(self::CLOSED, $this->translatorOfTheAdapter()->trans(self::CLOSED, [], 'messages', self::LOCALE));
        self::assertSame(self::CLOSED, $this->translatorOfTheAdapter()->trans(self::CLOSED, [], null, self::LOCALE));
    }

    /** With no locale given, the language is the one the translator of Thelia holds (the one of the visitor), as it was before. */
    public function testWithNoLocaleGivenTheLanguageOfTheTranslatorIsUsed(): void
    {
        $this->override('openstudio_cms', 'fr_FR', 'Surchargé, sans langue donnée');
        $adapter = $this->translatorOfTheAdapter();
        $before = $adapter->getLocale();

        try {
            $adapter->setLocale('fr_FR');

            self::assertSame('fr_FR', $adapter->getLocale());
            self::assertSame('Surchargé, sans langue donnée', $adapter->trans(self::CLOSED, [], 'openstudio_cms'));
        } finally {
            $adapter->setLocale($before);
        }
    }

    /** The old domain is deprecated where it applies, and only there. */
    public function testOnlyTheOldDomainReportsADeprecation(): void
    {
        $this->override('openstudio_cms', self::LOCALE, 'Under the new domain');
        $new = $this->deprecationsDuring(fn (): string => $this->closedFormMessage('new'));

        self::assertSame([], $new['deprecations']);
        self::assertSame('Under the new domain', $new['result']);

        $this->override('openstudio_cms', self::LOCALE, null);
        $this->override('theliacms', self::LOCALE, 'Under the old domain');
        $old = $this->deprecationsDuring(fn (): string => $this->closedFormMessage('old'));

        self::assertSame('Under the old domain', $old['result']);
        self::assertCount(1, $old['deprecations']);
        self::assertStringContainsString('"theliacms"', $old['deprecations'][0]);
        self::assertStringContainsString('write it under "openstudio_cms"', $old['deprecations'][0]);
    }

    /** The services of the core hold the translator of the adapter, and none holds the one of Thelia. */
    public function testEveryServiceOfTheCoreHoldsTheTranslatorOfTheAdapter(): void
    {
        $container = static::getContainer();

        self::assertSame([], $container->getParameter(ShopTranslationsCompiler::LEFT), 'No service of the core keeps the translator of Thelia.');
        // The number of services that ask for the interface depends on what the core ships (one is missing in 3.4.0): at least one is rewired.
        self::assertNotEmpty($container->getParameter(ShopTranslationsCompiler::REWIRED));

        foreach ([FormSubmission::class] as $service) {
            $held = (new \ReflectionProperty($container->get($service), 'translator'))->getValue($container->get($service));

            self::assertInstanceOf(ShopOverridingTranslator::class, $held, $service);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function locales(): iterable
    {
        yield 'fr_FR' => ['fr_FR'];
        yield 'en_US' => ['en_US'];
    }

    /** The translator the services of the core hold, built by hand from the two it stands on (the services are private). */
    private function translatorOfTheAdapter(): ShopOverridingTranslator
    {
        $container = static::getContainer();

        return new ShopOverridingTranslator($container->get(TranslatorInterface::class), $container->get('translator'));
    }

    /**
     * @param \Closure(): string $call
     *
     * @return array{result: string, deprecations: list<string>}
     */
    private function deprecationsDuring(\Closure $call): array
    {
        $deprecations = [];
        $previous = set_error_handler(static function (int $type, string $message) use (&$deprecations): bool {
            if (\E_USER_DEPRECATED === $type && str_contains($message, 'thelia/cms-module')) {
                $deprecations[] = $message;

                return true;
            }

            return false;
        });

        try {
            $result = $call();
        } finally {
            set_error_handler($previous);
        }

        return ['result' => $result, 'deprecations' => $deprecations];
    }

    /** A null text removes the override. */
    private function override(string $domain, string $locale, ?string $text): void
    {
        if (!static::getContainer()->has(TranslationOverlayWriter::class)) {
            self::markTestSkipped('the shop\'s translations in local/I18n/symfony arrive with Thelia main, not in this core');
        }

        static::getContainer()->get(TranslationOverlayWriter::class)->write($domain, $locale, [self::CLOSED => $text]);
        $this->overridden[] = [$domain, $locale];

        // The next request reads the new wording: a kernel booted after the write is that request.
        static::ensureKernelShutdown();
        static::bootKernel();
    }

    /** A form that is closed answers with the text of the core, said through the `trans()` of the PHP of the core. */
    private function closedFormMessage(string $domain): string
    {
        $container = static::getContainer();
        $connection = Propel::getConnection(ProductTableMap::DATABASE_NAME);
        $connection->beginTransaction();

        try {
            $code = 'override-'.$domain.'-'.bin2hex(random_bytes(3));
            $container->get(CmsFormWriter::class)->save(null, self::LOCALE, new FormSettings(
                code: $code,
                active: false,
                recipients: '',
                storeSubmissions: true,
                retentionDays: 365,
                sendReceipt: false,
                privacyPolicyPageId: null,
                leadEvent: false,
                title: 'Closed',
                description: '',
                submitLabel: '',
                successMessage: '',
                legalNotice: '',
                receiptSubject: '',
                receiptBody: '',
            ));
            self::assertNotNull($container->get(FormCatalog::class)->record($code));

            $request = Request::create('/cms-form/'.$code, 'POST');
            $request->setSession(new Session(new MockArraySessionStorage()));
            $container->get(RequestStack::class)->push($request);

            try {
                $outcome = $container->get(FormSubmission::class)->submit($request, $code, []);
            } finally {
                $container->get(RequestStack::class)->pop();
            }
        } finally {
            $connection->rollBack();
        }

        self::assertSame(SubmissionOutcomeKind::Closed, $outcome->kind);

        return $outcome->message;
    }
}

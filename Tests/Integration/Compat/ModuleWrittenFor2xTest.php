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

use OpenStudio\CmsBundle\Content\Kind\ContentKinds;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Form\Admin\CmsFormWriter;
use OpenStudio\CmsBundle\Form\Admin\FieldData;
use OpenStudio\CmsBundle\Form\Admin\FormSettings;
use OpenStudio\CmsBundle\Form\AntiSpam;
use OpenStudio\CmsBundle\Form\FieldType;
use OpenStudio\CmsBundle\Form\Front\FormSubmission;
use OpenStudio\CmsBundle\Form\Front\SubmissionOutcomeKind;
use OpenStudio\CmsBundle\Form\SubmissionCheckEvent;
use OpenStudio\CmsBundle\Generation\Tool\GeneratorTools;
use OpenStudio\CmsBundle\Http\CachePurger;
use OpenStudio\CmsBundle\Media\Svg\Optimization\SvgOptimizationLevels;
use OpenStudio\CmsBundle\Page\Kind\KindContents;
use OpenStudio\CmsBundle\Partial\PartialRegistry;
use OpenStudio\CmsBundle\Tests\Support\BundleFiles;
use OpenStudio\CmsBundle\Theme\Place\PlaceWriters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunClassInSeparateProcess;
use Propel\Runtime\Propel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Process\Process;
use Symfony\Contracts\Translation\TranslatorInterface;
use Thelia\Model\Map\ProductTableMap;
use TheliaCMS\Compat\Legacy2x;
use TheliaCMS\Tests\Fixtures\Legacy2x\NeedsTheOldRegistry;
use TheliaCMS\Tests\Fixtures\Legacy2x\OldEventListener;
use TheliaCMS\Tests\Fixtures\Legacy2x\OldEventSubscriber;
use TheliaCMS\Tests\Fixtures\Legacy2x\TaggedCachePurger;
use TheliaCMS\Tests\Fixtures\Legacy2x\TaggedGeneratorTool;
use TheliaCMS\Tests\Fixtures\Legacy2x\TaggedPlaceWriter;
use TheliaCMS\Tests\Fixtures\Legacy2x\TaggedSectionProvider;
use TheliaCMS\Tests\Fixtures\Legacy2x\TaggedSvgLevel;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * A module written for 2.x, registered in the real container of Thelia (kernel of the tests, fixtures of `Tests/Fixtures/Legacy2x`):
 * what it names answers, from the compilation to the call. Each case is red without the layer that serves it
 * (`tools/measure/sabotage-9a.py`).
 */
#[RunClassInSeparateProcess]
final class ModuleWrittenFor2xTest extends BootsItsOwnKernel
{
    private ?\Propel\Runtime\Connection\ConnectionInterface $connection = null;

    private bool $pushed = false;

    protected static function kernelClass(): string
    {
        return Legacy2xKernel::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = Propel::getConnection(ProductTableMap::DATABASE_NAME);
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->pushed) {
            static::getContainer()->get(RequestStack::class)->pop();
            $this->pushed = false;
        }

        $this->connection?->rollBack();
        $this->connection = null;
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function classes(): iterable
    {
        foreach (Legacy2x::CLASSES as $old => $new) {
            yield $old => [$old, $new];
        }
    }

    #[DataProvider('classes')]
    public function testEachOldClassIsTheClassOfTheBundle(string $old, string $new): void
    {
        self::assertTrue(class_exists($old) || interface_exists($old), $old);
        self::assertSame($new, (new \ReflectionClass($old))->getName());
    }

    /** The interface a fixture implements is read by the compilation: the deprecation is reported while the container is built. */
    public function testImplementingTheOldInterfaceReportsItsDeprecationAtTheCompilation(): void
    {
        self::assertContains('Since thelia/cms-module 3.0: The class "TheliaCMS\Content\Kind\ContentKind" is deprecated, use "OpenStudio\CmsBundle\Content\Kind\ContentKind" instead. The alias is removed in 4.0.', self::$deprecations);
    }

    public function testAKindOfContentThatImplementsTheOldInterfaceIsListedWithoutAnyTagOfItsOwn(): void
    {
        $kinds = static::getContainer()->get(ContentKinds::class);

        self::assertTrue($kinds->has('legacy2x'));
        self::assertSame('legacy2x', $kinds->get('legacy2x')->code());
    }

    public function testAServiceThatAsksForTheRegistryByItsOldNameGetsTheRegistryOfTheBundle(): void
    {
        $container = static::getContainer();

        self::assertSame($container->get(KindContents::class), $container->get(NeedsTheOldRegistry::class)->contents);
        self::assertSame($container->get(KindContents::class), $container->get('TheliaCMS\Page\Kind\KindContents'));
    }

    /**
     * The container of this class was compiled by this process, which loaded the aliases while compiling. A request of a site
     * boots a container compiled earlier: a process of its own does exactly that, from the folder this class compiled.
     */
    public function testAProcessThatBootsTheCompiledContainerGetsTheAliasesFromTheBootAlone(): void
    {
        $process = new Process(
            [\PHP_BINARY, '-d', 'post_max_size=20M', \dirname(__DIR__, 6).'/vendor/bin/phpunit', '-c', \dirname(__DIR__, 3).'/phpunit.integration.xml.dist', '--colors=never', __DIR__.'/CachedContainerProbe.php'],
            \dirname(__DIR__, 6),
            [CachedContainerProbe::FOLDER_VARIABLE => CompatKernel::$cacheFolder],
            timeout: 600,
        );
        $process->run();

        self::assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
        self::assertStringContainsString('OK (1 test', $process->getOutput());
    }

    public function testTheOldListenerRefusesTheMessage(): void
    {
        $outcome = $this->submit(OldEventListener::FORM);

        self::assertSame(SubmissionOutcomeKind::Refused, $outcome->kind);
        self::assertSame(OldEventListener::REFUSAL, $outcome->message);
    }

    public function testTheOldSubscriberRefusesTheMessage(): void
    {
        $outcome = $this->submit(OldEventSubscriber::FORM);

        self::assertSame(SubmissionOutcomeKind::Refused, $outcome->kind);
        self::assertSame(OldEventSubscriber::REFUSAL, $outcome->message);
    }

    public function testTheOldListenersLeaveTheOtherMessagesAlone(): void
    {
        $check = new SubmissionCheckEvent('another-form', Request::create('/'));

        static::getContainer()->get('event_dispatcher')->dispatch($check);

        self::assertNull($check->refusal());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function tags(): iterable
    {
        foreach (Legacy2x::TAGS as $old => $new) {
            yield $old => [$old, $new];
        }
    }

    #[DataProvider('tags')]
    public function testEachOldTagIsReportedAsDeprecatedForTheServiceThatCarriesIt(string $old, string $new): void
    {
        $matching = array_filter(self::$deprecations, static fn (string $message): bool => str_contains($message, \sprintf('is tagged "%s", renamed "%s"', $old, $new)));

        self::assertNotSame([], $matching, $old);
    }

    public function testAKindTaggedByTheOldNameIsCollected(): void
    {
        self::assertTrue(static::getContainer()->get(ContentKinds::class)->has('legacy2x_tagged'));
    }

    public function testASectionTaggedByTheOldNameIsInTheCatalogue(): void
    {
        self::assertNotNull(static::getContainer()->get(SectionCatalog::class)->find('Legacy:Tagged'));
    }

    public function testAProviderTaggedByTheOldNameGivesItsSections(): void
    {
        self::assertNotNull(static::getContainer()->get(SectionCatalog::class)->find(TaggedSectionProvider::SECTION));
    }

    public function testAPartialTaggedByTheOldNameIsRegistered(): void
    {
        self::assertTrue(static::getContainer()->get(PartialRegistry::class)->has('legacy-partial'));
    }

    public function testAPlaceWriterTaggedByTheOldNameWritesItsPlace(): void
    {
        $writers = static::getContainer()->get(PlaceWriters::class);

        self::assertTrue($writers->writes(TaggedPlaceWriter::PLACE));
        self::assertSame('<!-- legacy2x -->', $writers->write(TaggedPlaceWriter::PLACE));
    }

    public function testAGeneratorToolTaggedByTheOldNameIsOffered(): void
    {
        $names = array_column(static::getContainer()->get(GeneratorTools::class)->definitions(), 'name');

        self::assertContains(TaggedGeneratorTool::NAME, $names);
    }

    public function testACachePurgerTaggedByTheOldNameIsAskedToPurge(): void
    {
        $container = static::getContainer();

        $container->get(CachePurger::class)->purge(['legacy-2x-tag']);

        $purger = $container->get('legacy2x.cache_purger');
        self::assertInstanceOf(TaggedCachePurger::class, $purger);
        self::assertContains('legacy-2x-tag', $purger->purged);
    }

    public function testAnSvgLevelTaggedByTheOldNameIsOffered(): void
    {
        self::assertNotNull(static::getContainer()->get(SvgOptimizationLevels::class)->get(TaggedSvgLevel::NAME));
    }

    public function testAKeyOfTheCoreIsFoundUnderTheOldDomainAndTheKeysOfTheModuleKeepTheirText(): void
    {
        $translator = static::getContainer()->get(TranslatorInterface::class);
        $core = require BundleFiles::path('translations/openstudio_cms.fr_FR.php');
        $module = require \dirname(__DIR__, 3).'/I18n/fr_FR.php';

        self::assertNotSame($core['Add a tag'], 'Add a tag');
        self::assertSame($core['Add a tag'], $translator->trans('Add a tag', [], Legacy2x::TRANSLATION_DOMAIN, 'fr_FR'));

        foreach ($module as $key => $text) {
            self::assertSame($text, $translator->trans((string) $key, [], Legacy2x::TRANSLATION_DOMAIN, 'fr_FR'), (string) $key);
        }
    }

    public function testTheTemplatesThatMovedAreServedUnderTheOldNamespaceAfterThoseTheModuleKeeps(): void
    {
        $loader = static::getContainer()->get(Environment::class)->getLoader();
        $module = \dirname(__DIR__, 3).'/templates/front';
        $bundle = BundleFiles::path('templates/front');

        foreach ($this->filesUnder($module) as $file) {
            self::assertSame(realpath($module.'/'.$file), realpath($loader->getSourceContext('@TheliaCMSModule/front/'.$file)->getPath()), 'The module keeps '.$file);
        }

        $moved = $this->filesUnder($bundle);
        self::assertCount(11, $moved);

        foreach ($moved as $file) {
            self::assertSame(realpath($bundle.'/'.$file), realpath($loader->getSourceContext('@TheliaCMSModule/front/'.$file)->getPath()), $file.' is served from the bundle');
        }
    }

    public function testTheBundleComesAfterTheModuleInThePathsOfTheNamespace(): void
    {
        $loader = static::getContainer()->get(Environment::class)->getLoader();
        self::assertInstanceOf(FilesystemLoader::class, $loader);

        $paths = array_map('realpath', $loader->getPaths(Legacy2x::TEMPLATE_NAMESPACE));

        self::assertSame([realpath(\dirname(__DIR__, 3).'/templates'), realpath(BundleFiles::path('templates'))], $paths);
    }

    /**
     * @return list<string>
     */
    private function filesUnder(string $directory): array
    {
        $files = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[] = substr($file->getPathname(), \strlen($directory) + 1);
        }

        sort($files);

        return $files;
    }

    private function submit(string $code): \OpenStudio\CmsBundle\Form\Front\SubmissionOutcome
    {
        $container = static::getContainer();
        $locale = 'en_US';

        $writer = $container->get(CmsFormWriter::class);
        $id = $writer->save(null, $locale, new FormSettings(
            code: $code,
            active: true,
            recipients: '',
            storeSubmissions: true,
            retentionDays: 365,
            sendReceipt: false,
            privacyPolicyPageId: null,
            leadEvent: false,
            title: 'Contact',
            description: '',
            submitLabel: '',
            successMessage: '',
            legalNotice: '',
            receiptSubject: '',
            receiptBody: '',
        ));
        $form = $container->get(\OpenStudio\CmsBundle\Form\FormCatalog::class)->record($code);
        self::assertNotNull($form);
        $writer->saveField($form, null, $locale, new FieldData(FieldType::Text, 'name', 'Name', true, '', '', '', 0));
        self::assertGreaterThan(0, $id);

        $request = Request::create('/cms-form/'.$code, 'POST', server: ['REMOTE_ADDR' => '203.0.113.9']);
        $request->setSession(new Session(new MockArraySessionStorage()));
        $container->get(RequestStack::class)->push($request);
        $this->pushed = true;

        return $container->get(FormSubmission::class)->submit($request, $code, [
            'name' => 'Jeanne',
            AntiSpam::TRAP_FIELD => '',
            AntiSpam::STAMP_FIELD => $container->get(AntiSpam::class)->stamp($code, new \DateTimeImmutable('-10 seconds')),
        ]);
    }
}

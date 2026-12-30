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

namespace TheliaCMS;

use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Address\PageUrls;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemKeys;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemTitles;
use OpenStudio\CmsBundle\Catalogue\CatalogueRecords;
use OpenStudio\CmsBundle\Catalogue\OfferedItemTypes;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemRevisionRows;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemTemplateRows;
use OpenStudio\CmsBundle\Component\Admin\ToolkitAddresses;
use OpenStudio\CmsBundle\Content\Editing\Storage\ContentStepRows;
use OpenStudio\CmsBundle\Content\Kind\ContentKinds;
use OpenStudio\CmsBundle\Content\Site\Storage\ComponentRows;
use OpenStudio\CmsBundle\CoreServices;
use OpenStudio\CmsBundle\Form\Countries;
use OpenStudio\CmsBundle\Form\Mail\MailDelivery;
use OpenStudio\CmsBundle\Form\Mail\SubmissionAnnouncer;
use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Form\Storage\SubmissionRows;
use OpenStudio\CmsBundle\Form\Storage\ThrottleCounter;
use OpenStudio\CmsBundle\Front\EditButtonLinks;
use OpenStudio\CmsBundle\Generation\Admin\ContentTargetResolver;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\CallCosts;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\Gateway;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\KeptPrompts;
use OpenStudio\CmsBundle\Generation\AiSettingsWording;
use OpenStudio\CmsBundle\Generation\Component\CatalogueSamples;
use OpenStudio\CmsBundle\Generation\GeneratorAvailability;
use OpenStudio\CmsBundle\Generation\Guardrail\ReferenceFileJudging;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Generation\ProvenanceMarks;
use OpenStudio\CmsBundle\Generation\ShopCurrency;
use OpenStudio\CmsBundle\Generation\Tool\PublicWebClient;
use OpenStudio\CmsBundle\Http\Admin\ActivityLog;
use OpenStudio\CmsBundle\Http\Admin\AdminAssets;
use OpenStudio\CmsBundle\Http\SharedPageCache;
use OpenStudio\CmsBundle\ImportExport\ExportCommand;
use OpenStudio\CmsBundle\ImportExport\ExportingHost;
use OpenStudio\CmsBundle\ImportExport\ImportCommand;
use OpenStudio\CmsBundle\ImportExport\SiteExporter;
use OpenStudio\CmsBundle\ImportExport\SiteImporter;
use OpenStudio\CmsBundle\ImportExport\Storage\ImportedMediaRows;
use OpenStudio\CmsBundle\Locale\LanguageAlternates;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Media\Admin\CmsMediaWriter;
use OpenStudio\CmsBundle\Media\Admin\ImageUploads;
use OpenStudio\CmsBundle\Media\Icon\CmsIconRegistry;
use OpenStudio\CmsBundle\Media\Icon\IconCacheInvalidator;
use OpenStudio\CmsBundle\Media\Icon\IconNameRows;
use OpenStudio\CmsBundle\Media\Icon\IconNames;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaTags;
use OpenStudio\CmsBundle\Media\Library\SvgCleaner;
use OpenStudio\CmsBundle\Media\Video\VideoConversionQueue;
use OpenStudio\CmsBundle\Media\Video\VideoConversionRows;
use OpenStudio\CmsBundle\Menu\CatalogueMenuTargets;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Notice\NativeContentBanner;
use OpenStudio\CmsBundle\Page\CmsUrlService;
use OpenStudio\CmsBundle\Page\Document\PageDocuments;
use OpenStudio\CmsBundle\Page\Document\PageDocumentStorage;
use OpenStudio\CmsBundle\Page\Kind\KindContents;
use OpenStudio\CmsBundle\Page\PageAnnouncer;
use OpenStudio\CmsBundle\Page\ServedPage;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageListRows;
use OpenStudio\CmsBundle\Page\Storage\PageReportRows;
use OpenStudio\CmsBundle\Page\Storage\PageRevisionRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageSearchRows;
use OpenStudio\CmsBundle\Page\Storage\PageTagRows;
use OpenStudio\CmsBundle\Page\Storage\PageTypeRows;
use OpenStudio\CmsBundle\Partial\PartialFragmentRenderer;
use OpenStudio\CmsBundle\Partial\PartialFragmentRendererInterface;
use OpenStudio\CmsBundle\Script\Storage\ScriptRows;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Security\AdministratorNames;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Settings\Admin\GeneratorSettingsHost;
use OpenStudio\CmsBundle\Settings\Admin\SiteModeHost;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\HostValues;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Settings\SiteFonts;
use OpenStudio\CmsBundle\Settings\SiteIconSource;
use OpenStudio\CmsBundle\Skill\SkillFiles;
use OpenStudio\CmsBundle\Skill\Storage\SkillRows;
use OpenStudio\CmsBundle\Storage\TransactionBoundary;
use OpenStudio\CmsBundle\Theme\FrontTheme;
use OpenStudio\CmsBundle\Zone\Admin\CompetingHeaderNotice;
use Propel\Runtime\Connection\ConnectionInterface;
use Propel\Runtime\Propel;
use SEOne\Service\SeoDefaultModels\SeoElementInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\EventDispatcher\DependencyInjection\AddEventAliasesPass;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\UX\Icons\IconRegistryInterface;
use Thelia\Core\Install\Database;
use Thelia\Core\SharedCache\SharedCacheContributorInterface;
use Thelia\Model\ConfigQuery;
use Thelia\Model\LangQuery;
use Thelia\Model\ProfileQuery;
use Thelia\Model\ProfileResource;
use Thelia\Model\ProfileResourceQuery;
use Thelia\Model\Resource;
use Thelia\Model\ResourceQuery;
use Thelia\Module\BaseModule;
use TheliaCMS\Address\TheliaPageAddresses;
use TheliaCMS\Address\TheliaPageUrls;
use TheliaCMS\Catalogue\PropelItemContentRows;
use TheliaCMS\Catalogue\PropelItemRevisionRows;
use TheliaCMS\Catalogue\PropelItemTemplateRows;
use TheliaCMS\Catalogue\TheliaCatalogueItemKeys;
use TheliaCMS\Catalogue\TheliaCatalogueItemTitles;
use TheliaCMS\Catalogue\TheliaCatalogueRecords;
use TheliaCMS\Catalogue\TheliaItemTypes;
use TheliaCMS\Compat\Legacy2x;
use TheliaCMS\Compat\LegacyClassesBoot;
use TheliaCMS\Compat\LegacyClassesCompiler;
use TheliaCMS\Compat\LegacyModuleTemplatesCompiler;
use TheliaCMS\Compat\LegacyServiceTagsCompiler;
use TheliaCMS\Compat\LegacyTranslationDomainCompiler;
use TheliaCMS\Content\Editing\PropelContentStepRows;
use TheliaCMS\Content\Section\FlexyShowcase;
use TheliaCMS\Content\Site\PropelComponentRows;
use TheliaCMS\Form\PropelFormRows;
use TheliaCMS\Form\PropelSubmissionRows;
use TheliaCMS\Form\PropelThrottleCounter;
use TheliaCMS\Form\TheliaCountries;
use TheliaCMS\Form\TheliaMailDelivery;
use TheliaCMS\Front\TheliaEditButtonLinks;
use TheliaCMS\Generation\Admin\TheliaContentTargetResolver;
use TheliaCMS\Generation\Admin\ToolkitLink;
use TheliaCMS\Generation\Ai\AiAvailability;
use TheliaCMS\Generation\Ai\TheliaCallCosts;
use TheliaCMS\Generation\Ai\TheliaGateway;
use TheliaCMS\Generation\Ai\TheliaKeptPrompts;
use TheliaCMS\Generation\Component\TheliaCatalogueSamples;
use TheliaCMS\Generation\Guardrail\ReferenceFileJudgeSetting;
use TheliaCMS\Generation\PropelGenerationLedger;
use TheliaCMS\Generation\TheliaAiSettingsWording;
use TheliaCMS\Generation\TheliaProvenanceMarks;
use TheliaCMS\Generation\TheliaShopCurrency;
use TheliaCMS\Generation\Tool\TheliaPublicWebClient;
use TheliaCMS\Http\Admin\CmsAdminTemplatesCompiler;
use TheliaCMS\Http\Admin\TheliaAdminAssets;
use TheliaCMS\Http\SharedCache\CmsSharedCacheContributor;
use TheliaCMS\Http\SharedCache\CoreSharedCache;
use TheliaCMS\Http\SharedCache\SharedMaxAgeCapListener;
use TheliaCMS\ImportExport\PropelImportedMediaRows;
use TheliaCMS\ImportExport\TheliaExportingHost;
use TheliaCMS\Install\HomePageSeeder;
use TheliaCMS\Install\LegalPagesSeeder;
use TheliaCMS\Install\MenuSeeder;
use TheliaCMS\Locale\AlternateUrls;
use TheliaCMS\Locale\CoreTranslationsCompiler;
use TheliaCMS\Locale\ShopTranslationsCompiler;
use TheliaCMS\Locale\TheliaLanguages;
use TheliaCMS\Media\Icon\PropelIconNameRows;
use TheliaCMS\Media\Library\TheliaMediaLibrary;
use TheliaCMS\Media\Library\TheliaMediaTags;
use TheliaCMS\Media\Library\TheliaSvgCleaner;
use TheliaCMS\Media\Video\MessengerVideoConversionQueue;
use TheliaCMS\Media\Video\PropelVideoConversionRows;
use TheliaCMS\Menu\PropelMenuRows;
use TheliaCMS\Menu\TheliaCatalogueMenuTargets;
use TheliaCMS\Notice\NativeContentConsoleNotice;
use TheliaCMS\Notice\NativeContentNotice;
use TheliaCMS\Page\Admin\CmsActivityLog;
use TheliaCMS\Page\Document\PropelPageDocuments;
use TheliaCMS\Page\PropelPageContentRows;
use TheliaCMS\Page\PropelPageListRows;
use TheliaCMS\Page\PropelPageReportRows;
use TheliaCMS\Page\PropelPageRevisionRows;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Page\PropelPageSearchRows;
use TheliaCMS\Page\PropelPageTagRows;
use TheliaCMS\Page\PropelPageTypeRows;
use TheliaCMS\Script\PropelScriptRows;
use TheliaCMS\Search\ShowcaseSearchRoutes;
use TheliaCMS\Search\Tnt\CmsPageIndex;
use TheliaCMS\Security\CmsAdminResourcesCompiler;
use TheliaCMS\Security\TheliaAdministratorAccess;
use TheliaCMS\Security\TheliaAdministratorNames;
use TheliaCMS\Seo\CmsPageHreflangListener;
use TheliaCMS\Seo\CmsPageSeoElement;
use TheliaCMS\Seo\PageCanonicalListener;
use TheliaCMS\Seo\RequestPageHead;
use TheliaCMS\Settings\Admin\TheliaGeneratorSettingsHost;
use TheliaCMS\Settings\Admin\TheliaSiteModeHost;
use TheliaCMS\Settings\ModuleConfigSettingStore;
use TheliaCMS\Settings\TheliaHostValues;
use TheliaCMS\Settings\TheliaSiteIconSource;
use TheliaCMS\Skill\PropelSkillRows;
use TheliaCMS\Storage\PropelTransactionBoundary;
use TheliaCMS\Theme\OpenStudioCmsTemplatesCompiler;
use TheliaCMS\Theme\TheliaFrontTheme;
use TheliaCMS\Vitrine\ShowcasePriceDisplay;
use TheliaCMS\Webhook\PageWebhooks;
use TheliaCMS\Webhook\SubmissionWebhook;
use TheliaCMS\Webhook\WebhookEventsCompiler;
use TheliaCMS\Zone\Admin\HeaderHighlightsNotice;
// The class CmsPageIndex extends. Importing it costs nothing when TntSearch is
// absent, and without the import the guard below would name TheliaCMS\BaseIndex.
use TntSearch\Index\BaseIndex;

class TheliaCMS extends BaseModule
{
    public const string DOMAIN_NAME = 'theliacms';

    /** Value written in `rewriting_url.view` for every CMS page URL. */
    public const string PAGE_VIEW = 'cmspage';

    /**
     * Request attribute holding the id of a page served in place of what the
     * address designates — the page shown on an address that does not exist.
     *
     * Whatever describes a response reads the request, not the render, so this
     * is how those readers are told the two do not agree.
     */
    public const string STAND_IN_PAGE_ATTRIBUTE = ServedPage::STAND_IN;

    /**
     * Request attribute holding the id of the CMS page a response renders, set
     * before it is rendered, on its own address or in place of a missing one.
     * Never set by a preview: what reads it is told a visitor sees this page.
     */
    public const string SERVED_PAGE_ATTRIBUTE = ServedPage::PAGE;

    /**
     * The head of the page a response renders (a PageHead of the core), computed
     * before it is rendered: the theme, and SEOne halfway through the rendering,
     * read it from the request.
     */
    public const string PAGE_HEAD_ATTRIBUTE = ServedPage::HEAD;

    public function preActivation(?ConnectionInterface $con = null): bool
    {
        // Every CMS page is served through a rewritten URL. With URL rewriting
        // off, activating the module would publish pages that can never be
        // reached, so refuse loudly instead of failing later on the front.
        if ('1' !== ConfigQuery::read('rewriting_enable', '0')) {
            throw new \RuntimeException('Thelia CMS requires URL rewriting. Enable "rewriting_enable" in the store configuration, then activate the module again.');
        }

        $this->assertFullTextSearchIsAvailable();

        return true;
    }

    public function postActivation(?ConnectionInterface $con = null): void
    {
        if (!self::getConfigValue('is_initialized')) {
            $this->installSchema($con);

            // A site that lost this flag but kept its pages (a config purged by
            // hand, a restored dump) already has its home and legal pages, or
            // chose not to.
            self::seedWhenNoPage();

            self::setConfigValue('is_initialized', '1');
        }

        $this->createSearchIndex();
        $this->seedAdminResources();
        (new MenuSeeder())->seed();
        $this->regenerateRewrittenUrls();
        $this->tellTheConsoleAboutTheExistingContents();
    }

    /**
     * The home page and the legal pages, when the site holds no page at all: a site that lost its flag but kept its
     * pages (a config purged by hand, a restored dump) has them already, or chose not to.
     *
     * @return bool whether the pages were seeded
     */
    public static function seedWhenNoPage(): bool
    {
        if (0 !== (new PropelPageRows())->count()) {
            return false;
        }

        (new HomePageSeeder())->seed();
        (new LegalPagesSeeder())->seed();

        return true;
    }

    /**
     * A shop that already has contents is told, once the command that
     * activated the module ends, that they stay in Folders and that nothing is
     * converted. The Pages screen says the same in the back office.
     *
     * The console output is out of reach from here, and the services of this
     * module do not exist yet in the container of the command that activates
     * it: the dispatcher of that container is what carries the line to the end
     * of the command. Outside a console command the listener simply never runs.
     */
    private function tellTheConsoleAboutTheExistingContents(): void
    {
        if (!$this->hasContainer() || !$this->getContainer()->has('event_dispatcher')) {
            return;
        }

        $dispatcher = $this->getContainer()->get('event_dispatcher');

        if ($dispatcher instanceof EventDispatcherInterface) {
            NativeContentConsoleNotice::writeWhenTheCommandEnds($dispatcher);
        }
    }

    /**
     * Creates the tables of the module, unless they exist already.
     *
     * A fresh install of Thelia creates them itself, with every update file
     * played on top, before the module is ever activated: `TheliaMain.sql`
     * drops each table before creating it, so playing it again there emptied
     * the tables the install had just filled, the contact form with them.
     *
     * When the tables are created here, the update files follow: the schema
     * file holds no rows, and the rows every site starts with (the two menus,
     * the contact form) are seeded by the update file that introduced their
     * table. Those files tolerate being applied twice.
     */
    private function installSchema(?ConnectionInterface $con): void
    {
        if ($this->schemaIsInstalled($con)) {
            return;
        }

        $database = new Database($con);
        $database->insertSql(null, [__DIR__.'/Config/TheliaMain.sql']);

        foreach (self::everyMigration() as $file) {
            $database->insertSql(null, [$file]);
        }
    }

    private function schemaIsInstalled(?ConnectionInterface $con): bool
    {
        $connection = $con ?? Propel::getConnection('TheliaMain');

        $statement = $connection->prepare(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table'
        );
        $statement->execute(['table' => 'cms_page']);

        return (int) $statement->fetchColumn() > 0;
    }

    /**
     * Applies the schema changes of every version between the one installed and
     * the one shipped.
     *
     * The core replays `Config/update/*.sql` on a fresh install and through
     * `module:schema:apply`, but a site that merely updates the module goes
     * through here — without it, new tables would only ever appear on new sites.
     * The files are written to tolerate being applied twice.
     *
     * Only SQL here, no model: the Propel runtime map of this process was built
     * before the statements below ran, so the tables they create have no table
     * map yet and any query against them fails. That is why the seed rows of a
     * new table are part of its update file rather than of a PHP seeder.
     */
    public function update($currentVersion, $newVersion, ?ConnectionInterface $con = null): void
    {
        // The core updates every module it finds, active or not. A site that never
        // activated this one has none of its tables: the update files would alter
        // tables that do not exist. Its first activation creates the schema and plays
        // every update file then (installSchema()).
        if (!$this->schemaIsInstalled($con)) {
            return;
        }

        foreach (self::migrationsBetween((string) $currentVersion, (string) $newVersion) as $file) {
            (new Database($con))->insertSql(null, [$file]);
        }

        // A site active before a right existed only runs this on its update:
        // seeded on activation alone, the right would stay denied to every
        // profile but the super administrator.
        $this->seedAdminResources();

        // A site already in showcase mode hides its prices from this version on,
        // without a save of the settings.
        (new ShowcasePriceDisplay())->follow((new CmsSettings(new ModuleConfigSettingStore()))->siteMode());
    }

    /**
     * The migration files to apply to move a site from one version to another,
     * oldest first.
     *
     * @return list<string> absolute paths
     */
    public static function migrationsBetween(string $currentVersion, string $newVersion): array
    {
        return array_values(array_filter(self::everyMigration(), static function (string $file) use ($currentVersion, $newVersion): bool {
            $version = basename($file, '.sql');

            return version_compare($version, $currentVersion, '>') && version_compare($version, $newVersion, '<=');
        }));
    }

    /**
     * Every migration file the module ships, oldest first.
     *
     * Ordered by version rather than by name: a plain sort puts 0.10.0 before
     * 0.9.0, and a table would then be altered before it is created.
     *
     * @return list<string> absolute paths
     */
    public static function everyMigration(): array
    {
        $files = glob(__DIR__.'/Config/update/*.sql') ?: [];
        usort($files, static fn (string $a, string $b): int => version_compare(basename($a, '.sql'), basename($b, '.sql')));

        return $files;
    }

    /**
     * Rebuilds the page URLs dropped by preDeactivation, so deactivating and
     * reactivating the module leaves the site exactly as it was rather than
     * silently 404ing every page.
     *
     * Each page is put back on the slug it answered on, read from the page
     * itself. Deriving it from the title again would rename every address an
     * author had edited, and leave no redirection behind: a deactivation
     * somebody undid a minute later would cost the site every indexed address
     * it has.
     */
    private function regenerateRewrittenUrls(): void
    {
        $urls = new CmsUrlService(new TheliaPageAddresses(), new PropelPageRows());

        // A hidden content of a kind (the header zone included) has no address to put back.
        foreach ((new PropelPageRows())->idsOutOfTheBin(exceptModel: ContentKinds::MODEL) as $pageId) {
            foreach ((new PropelPageContentRows())->locales($pageId) as $locale) {
                $urls->rebuild($pageId, $locale);
            }
        }
    }

    /**
     * Declaring a resource to the container is not enough: permissions are read
     * from `profile_resource`, so a resource with no row there is denied to
     * every profile but the super administrator, and the back office offers no
     * way to grant it.
     */
    private function seedAdminResources(): void
    {
        foreach (CmsResources::all() as $code) {
            if (null !== ResourceQuery::create()->findOneByCode($code)) {
                continue;
            }

            $resource = new Resource();
            $resource->setCode($code);

            foreach (LangQuery::create()->find() as $lang) {
                $resource->setLocale($lang->getLocale())->setTitle($this->resourceTitle($code, $lang->getLocale()));
            }

            $resource->save();

            // Existing profiles start with no access at all: an administrator
            // opens them deliberately from the profile screen. A right split
            // off an older one is the exception: each profile keeps what it
            // could do, with the access it had on the older right.
            $origin = CmsResources::splitFrom()[$code] ?? null;

            foreach (ProfileQuery::create()->find() as $profile) {
                (new ProfileResource())
                    ->setProfileId($profile->getId())
                    ->setResourceId($resource->getId())
                    ->setAccess(null === $origin ? 0 : $this->accessOf($profile->getId(), $origin))
                    ->save();
            }
        }
    }

    /**
     * The access a profile has on a resource of the module, 0 when it has none.
     */
    private function accessOf(int $profileId, string $code): int
    {
        $resource = ResourceQuery::create()->findOneByCode($code);

        if (null === $resource) {
            return 0;
        }

        $granted = ProfileResourceQuery::create()
            ->filterByProfileId($profileId)
            ->filterByResourceId($resource->getId())
            ->findOne();

        return null === $granted ? 0 : (int) $granted->getAccess();
    }

    private function resourceTitle(string $code, string $locale): string
    {
        $labels = [
            CmsResources::PAGE => ['en_US' => 'CMS: pages', 'fr_FR' => 'CMS : pages'],
            CmsResources::PAGE_PUBLISH => ['en_US' => 'CMS: publishing pages', 'fr_FR' => 'CMS : publication des pages'],
            CmsResources::MENU => ['en_US' => 'CMS: menus', 'fr_FR' => 'CMS : menus'],
            CmsResources::FORM => ['en_US' => 'CMS: forms', 'fr_FR' => 'CMS : formulaires'],
            CmsResources::FORM_ANSWERS => ['en_US' => 'CMS: answers to the forms', 'fr_FR' => 'CMS : réponses aux formulaires'],
            CmsResources::FORM_ANSWERS_EXPORT => ['en_US' => 'CMS: export of the answers', 'fr_FR' => 'CMS : export des réponses'],
            CmsResources::MEDIA => ['en_US' => 'CMS: media', 'fr_FR' => 'CMS : médias'],
            CmsResources::SETTINGS => ['en_US' => 'CMS: settings', 'fr_FR' => 'CMS : réglages'],
            CmsResources::CUSTOM_CODE => ['en_US' => 'CMS: custom code', 'fr_FR' => 'CMS : code libre'],
            CmsResources::TRANSFER => ['en_US' => 'CMS: import / export', 'fr_FR' => 'CMS : import / export'],
            CmsResources::STYLES => ['en_US' => 'CMS: site styles', 'fr_FR' => 'CMS : styles du site'],
            CmsResources::GENERATE => ['en_US' => 'CMS: page generation', 'fr_FR' => 'CMS : génération de pages'],
        ];

        return $labels[$code][$locale] ?? $labels[$code]['en_US'] ?? $code;
    }

    /**
     * Rewritten URLs outlive a deactivated module: left behind, they keep
     * routing visitors to a `cmspage` view nothing can render any more, which
     * is a 500 and not a 404. They are dropped here, with the redirections that
     * lead to them, and regenerated from the pages on the next activation.
     *
     * `markRewrittenUrlObsolete()` is deliberately not used: it points the URL
     * at an `obsolete-rewritten-url` view no shipped theme provides a template
     * for.
     */
    public function preDeactivation(?ConnectionInterface $con = null): bool
    {
        (new TheliaPageAddresses())->removeOfAllPages();

        return true;
    }

    public static function getCompilers(): array
    {
        return [
            new CmsAdminResourcesCompiler(),
            new WebhookEventsCompiler(),
            new CmsAdminTemplatesCompiler(),
            new OpenStudioCmsTemplatesCompiler(),
            new CoreTranslationsCompiler(),
            // The services of the core say the texts a shop overrode in local/I18n (lot 9L).
            new ShopTranslationsCompiler(),
            // What a theme or a module written for 2.x names, deprecated until 4.0 (UPGRADE-3.0.md).
            new AddEventAliasesPass(Legacy2x::EVENTS),
            new LegacyServiceTagsCompiler(),
            new LegacyClassesCompiler(),
            new LegacyModuleTemplatesCompiler(),
            new LegacyTranslationDomainCompiler(),
        ];
    }

    public static function configureServices(ServicesConfigurator $servicesConfigurator): void
    {
        // The core, under OpenStudio\CmsBundle\ in src/ of the bundle (openstudio/cms-bundle): it names no class of Thelia.
        CoreServices::configure($servicesConfigurator);

        $servicesConfigurator->load(self::getModuleCode().'\\', __DIR__)
            ->exclude([
                __DIR__.'/I18n/*',
                __DIR__.'/Config/*',
                __DIR__.'/Model/*',
                __DIR__.'/templates/*',
                // Test doubles implement the module's own interfaces, so
                // autoconfiguration would tag them and the editor would offer
                // a "Fake" block in production.
                __DIR__.'/Tests/*',
                // Payloads of the webhooks: built by the transformer of the core.
                __DIR__.'/Webhook/*Payload.php',
                // Built per call by ContentTargets, around the item they serve.
                __DIR__.'/Catalogue/Admin/ItemContentTarget.php',
                __DIR__.'/Catalogue/Admin/ItemContentRow.php',
                // Built by their providers, one per partial or per component
                // of the theme, never wired by the container.
                __DIR__.'/Generation/Admin/GenerationOutcome.php',
                // Defined by ShopTranslationsCompiler, which hands it to the services of the core.
                __DIR__.'/Locale/ShopOverridingTranslator.php',
                // Registered below, guarded: it implements an interface of the
                // Flexy theme.
                __DIR__.'/Content/Section/SectionStories.php',
                // Same, for the pages given to the component showcase: it implements one of its interfaces.
                __DIR__.'/Content/Section/SectionShowcasePages.php',
                // Value objects and messages of the video conversion, built by the code that sends them.
                __DIR__.'/Media/Video/ConvertVideo.php',
                // Registered below, guarded: it implements a SEOne interface.
                __DIR__.'/Seo/*',
                // Same, for TntSearch: the class extends one of its own, so
                // reflecting it on a site without the module is a fatal error.
                __DIR__.'/Search/Tnt/*',
                // Same, for the shared cache of the public pages of the core,
                // absent from a core that predates it.
                __DIR__.'/Http/SharedCache/*',
                // Registered below, as a decorator of the route loader.
                __DIR__.'/Search/ShowcaseSearchRoutes.php',
                // The compiler passes and the table of what 2.x named: never services.
                __DIR__.'/Compat/*',
                // The aliases of the five classes 2.x documented (files at their old paths, each a class_alias() and a deprecation,
                // read only when something names the old class): loaded as services they would register the classes of the bundle a
                // second time, and every host would see the deprecations.
                __DIR__.'/Content/Kind/ContentKind.php',
                __DIR__.'/Page/Kind/KindContents.php',
                __DIR__.'/Form/SubmissionCheckEvent.php',
                __DIR__.'/Page/PublishedPage.php',
                __DIR__.'/Page/PageImage.php',
                // Same, for the export and the import, in the bundle since 3.5.
                __DIR__.'/ImportExport/SiteExporter.php',
                __DIR__.'/ImportExport/SiteImporter.php',
            ])
            ->autowire(true)
            ->autoconfigure(true);

        // The condition of the search route (a shop keeps `/search` for its product search): the core declares the route without it.
        $servicesConfigurator->set(ShowcaseSearchRoutes::class)
            ->decorate('routing.loader')
            ->args([new Reference('.inner')]);

        // Public so the tests of the screens can replace it by an answer that
        // needs no AI connection, which the database of the tests has none of.
        $servicesConfigurator->set(AiAvailability::class)
            ->autowire(true)
            ->autoconfigure(true)
            ->public();
        // What the screens of the core ask before they offer a button that calls the generator, per usage.
        $servicesConfigurator->alias(GeneratorAvailability::class, AiAvailability::class);
        // The port of the core to the model, and what a call cost: the AI layer of Thelia and its usage log. Public because nothing
        // asks for them before the callers move to the port, and a private alias nobody references is dropped (the test of the wiring reads them).
        $servicesConfigurator->alias(Gateway::class, TheliaGateway::class)->public();
        $servicesConfigurator->alias(CallCosts::class, TheliaCallCosts::class)->public();
        // Whether the usage log of Thelia still keeps the prompt of a call: the ledger keeps its own as long (PromptPurger).
        $servicesConfigurator->alias(KeptPrompts::class, TheliaKeptPrompts::class);
        // The products, categories and folders the sample of a component may name: the catalogue of the shop.
        $servicesConfigurator->alias(CatalogueSamples::class, TheliaCatalogueSamples::class);
        // Whether the merchant's settings leave the judge of joined files out of a usage (the AI layer runs the judge).
        $servicesConfigurator->alias(ReferenceFileJudging::class, ReferenceFileJudgeSetting::class);
        // Where an editor is sent to set the AI up: the AI settings of Thelia.
        $servicesConfigurator->alias(AiSettingsWording::class, TheliaAiSettingsWording::class);
        // The client the generator reads the public web with: the one of the webhooks of the core of Thelia.
        $servicesConfigurator->alias(PublicWebClient::class, TheliaPublicWebClient::class);
        // The currency the model is told of: the default one of the shop.
        $servicesConfigurator->alias(ShopCurrency::class, TheliaShopCurrency::class);
        // Where the screens of the components link to the toolkit of the Flexy theme, where there is one.
        $servicesConfigurator->alias(ToolkitAddresses::class, ToolkitLink::class);
        // What the content screen is about: a page (the core's resolver) or a catalogue item of the shop.
        $servicesConfigurator->alias(ContentTargetResolver::class, TheliaContentTargetResolver::class);

        // The API other modules call to write their contents of a kind: nothing of
        // this module takes it, so a private service would be dropped from the
        // container. The registry is public for the tests to replace it with
        // one that holds a kind of their own.
        $servicesConfigurator->set(KindContents::class)
            ->autowire(true)
            ->autoconfigure(true)
            ->public();
        // Loads at every boot the alias files of the old class names the wired services mention (compiled by LegacyClassesCompiler).
        $servicesConfigurator->set(LegacyClassesBoot::class)
            ->autowire(true)
            ->autoconfigure(true);

        // A module of 2.x asks for it by its old name (a type written in a constructor is looked up under that name).
        $servicesConfigurator->alias('TheliaCMS\Page\Kind\KindContents', KindContents::class)
            ->public()
            ->deprecate('thelia/cms-module', '3.0', 'The "%alias_id%" service is deprecated, use "'.KindContents::class.'" instead. The alias is removed in 4.0.');
        // Same for the export and the import of a site, in the bundle since 3.5.
        $servicesConfigurator->alias('TheliaCMS\ImportExport\SiteExporter', SiteExporter::class)
            ->public()
            ->deprecate('thelia/cms-module', '3.5', 'The service "%alias_id%" is deprecated, use "OpenStudio\CmsBundle\ImportExport\SiteExporter" instead.');
        $servicesConfigurator->alias('TheliaCMS\ImportExport\SiteImporter', SiteImporter::class)
            ->public()
            ->deprecate('thelia/cms-module', '3.5', 'The service "%alias_id%" is deprecated, use "OpenStudio\CmsBundle\ImportExport\SiteImporter" instead.');
        // The names the two commands had before they moved to the bundle: the scripts of the shops call them.
        $servicesConfigurator->set(ExportCommand::class)->autowire(true)->autoconfigure(true)->tag('console.command', ['command' => 'thelia_cms:export']);
        $servicesConfigurator->set(ImportCommand::class)->autowire(true)->autoconfigure(true)->tag('console.command', ['command' => 'thelia_cms:import']);
        $servicesConfigurator->set(ContentKinds::class)
            ->autowire(true)
            ->autoconfigure(true)
            ->public();

        // Dynamic blocks are rendered through an interface so the substitution
        // of a page can be unit-tested without a theme behind it.
        $servicesConfigurator->alias(PartialFragmentRendererInterface::class, PartialFragmentRenderer::class);

        // The access port of the core: who is signed in, what they may do, the token of a write.
        $servicesConfigurator->alias(AdministratorAccess::class, TheliaAdministratorAccess::class);
        // What an administrator is called on a screen: the first and last name, else the login.
        // A page that went online or offline is told by the webhooks.
        $servicesConfigurator->alias(PageAnnouncer::class, PageWebhooks::class);
        $servicesConfigurator->alias(AdministratorNames::class, TheliaAdministratorNames::class);

        // The activity log port of the core: the system log of the back office.
        $servicesConfigurator->alias(ActivityLog::class, CmsActivityLog::class);
        // The scripts and stylesheets of the screens: the adapter copies the source of the bundle under the public folder itself (module_asset() is no longer called), and refreshes the copy when it changes.
        $servicesConfigurator->alias(AdminAssets::class, TheliaAdminAssets::class);

        // The settings port of the core: the settings of the product in module_config, the values of the shop.
        $servicesConfigurator->alias(SettingStore::class, ModuleConfigSettingStore::class);
        $servicesConfigurator->alias(HostValues::class, TheliaHostValues::class);
        // The icon of the site: the file the store form saves, in the image library of the shop.
        $servicesConfigurator->alias(SiteIconSource::class, TheliaSiteIconSource::class);
        // What only a shop has on the settings screen: the site mode and its profile, the AI layer of Thelia.
        $servicesConfigurator->alias(SiteModeHost::class, TheliaSiteModeHost::class);
        $servicesConfigurator->alias(GeneratorSettingsHost::class, TheliaGeneratorSettingsHost::class);

        // The languages port of the core: the languages of the shop, of the visitor, of the edited translation.
        $servicesConfigurator->alias(Languages::class, TheliaLanguages::class);
        $servicesConfigurator->alias(LanguageAlternates::class, AlternateUrls::class);
        $servicesConfigurator->alias(ProvenanceMarks::class, TheliaProvenanceMarks::class);
        // The countries a form offers: the visible ones of the shop.
        $servicesConfigurator->alias(Countries::class, TheliaCountries::class);

        // The addresses port of the core: the addresses of the pages in rewriting_url, their absolute form.
        $servicesConfigurator->alias(PageAddresses::class, TheliaPageAddresses::class);
        $servicesConfigurator->alias(PageUrls::class, TheliaPageUrls::class);

        // The media port of the core: TheliaLibrary holds the files, their records, their tags, the cleaning of a drawing.
        $servicesConfigurator->alias(MediaLibrary::class, TheliaMediaLibrary::class);
        $servicesConfigurator->alias(MediaTags::class, TheliaMediaTags::class);
        $servicesConfigurator->alias(SvgCleaner::class, TheliaSvgCleaner::class);

        // The files the site keeps outside the database, under the local directory of the host, which outlives the deployments.
        $servicesConfigurator->set(PageDocumentStorage::class)
            ->autowire(true)
            ->arg('$directory', THELIA_LOCAL_DIR.'media'.\DIRECTORY_SEPARATOR.'documents'.\DIRECTORY_SEPARATOR.'cms-page'.\DIRECTORY_SEPARATOR);
        $servicesConfigurator->set(SiteFonts::class)
            ->autowire(true)
            ->arg('$directory', THELIA_LOCAL_DIR.'media'.\DIRECTORY_SEPARATOR.'cms-fonts');

        // The storage port of the core: one unit of work on the Propel connection, the tables of the module through Propel.
        $servicesConfigurator->alias(TransactionBoundary::class, PropelTransactionBoundary::class);
        $servicesConfigurator->alias(PageDocuments::class, PropelPageDocuments::class);
        $servicesConfigurator->alias(IconNameRows::class, PropelIconNameRows::class);
        $servicesConfigurator->alias(ImportedMediaRows::class, PropelImportedMediaRows::class);
        $servicesConfigurator->alias(VideoConversionRows::class, PropelVideoConversionRows::class);
        // The videos wait on the heavy queue of the core of Thelia.
        $servicesConfigurator->alias(VideoConversionQueue::class, MessengerVideoConversionQueue::class);
        $servicesConfigurator->alias(GenerationLedger::class, PropelGenerationLedger::class);
        $servicesConfigurator->alias(MenuRows::class, PropelMenuRows::class);
        // The records of the shop a document may name, read through the models of the core of Thelia.
        $servicesConfigurator->alias(CatalogueRecords::class, TheliaCatalogueRecords::class);
        // How an export names the items of the shop, and the version of the module it carries.
        $servicesConfigurator->alias(CatalogueItemKeys::class, TheliaCatalogueItemKeys::class);
        $servicesConfigurator->alias(ExportingHost::class, TheliaExportingHost::class);
        // The items of the shop a menu entry points at.
        $servicesConfigurator->alias(CatalogueMenuTargets::class, TheliaCatalogueMenuTargets::class);
        // The names of the items the page drawers list.
        $servicesConfigurator->alias(CatalogueItemTitles::class, TheliaCatalogueItemTitles::class);
        // What the page screens ask of a shop: its own contents to announce, the intake of the images of the page form.
        $servicesConfigurator->alias(NativeContentBanner::class, NativeContentNotice::class);
        $servicesConfigurator->alias(ImageUploads::class, CmsMediaWriter::class);
        // The module of the shop that draws where the header zone draws.
        $servicesConfigurator->alias(CompetingHeaderNotice::class, HeaderHighlightsNotice::class);
        // Where the edit button of the site leads: the language by its id, and the document of a catalogue item.
        $servicesConfigurator->alias(EditButtonLinks::class, TheliaEditButtonLinks::class);
        $servicesConfigurator->alias(FormRows::class, PropelFormRows::class);
        $servicesConfigurator->alias(SubmissionRows::class, PropelSubmissionRows::class);
        $servicesConfigurator->alias(ThrottleCounter::class, PropelThrottleCounter::class);
        // The mails of a form go out by the mailer of the shop, a kept submission is told by the webhook of the module.
        $servicesConfigurator->alias(MailDelivery::class, TheliaMailDelivery::class);
        $servicesConfigurator->alias(SubmissionAnnouncer::class, SubmissionWebhook::class);
        $servicesConfigurator->alias(ScriptRows::class, PropelScriptRows::class);
        $servicesConfigurator->alias(ComponentRows::class, PropelComponentRows::class);
        $servicesConfigurator->alias(SkillRows::class, PropelSkillRows::class);
        // The skills of a shop: the adapter ships the text of `catalogue` and `page-structure` that talks of products, replacing the neutral one of the core. Public: the integration test reads it, and a private service read by one other is inlined away.
        $servicesConfigurator->set(SkillFiles::class)
            ->autowire(true)
            ->public()
            ->arg('$hostSkillsDirectories', [__DIR__.'/Skill/skills']);
        $servicesConfigurator->alias(PageRevisionRows::class, PropelPageRevisionRows::class);
        $servicesConfigurator->alias(ContentStepRows::class, PropelContentStepRows::class);
        $servicesConfigurator->alias(PageTypeRows::class, PropelPageTypeRows::class);
        $servicesConfigurator->alias(PageTagRows::class, PropelPageTagRows::class);
        $servicesConfigurator->alias(PageRows::class, PropelPageRows::class);
        $servicesConfigurator->alias(PageContentRows::class, PropelPageContentRows::class);
        $servicesConfigurator->alias(PageListRows::class, PropelPageListRows::class);
        $servicesConfigurator->alias(PageReportRows::class, PropelPageReportRows::class);
        $servicesConfigurator->alias(PageSearchRows::class, PropelPageSearchRows::class);
        $servicesConfigurator->alias(ItemContentRows::class, PropelItemContentRows::class);
        $servicesConfigurator->alias(ItemRevisionRows::class, PropelItemRevisionRows::class);
        $servicesConfigurator->alias(ItemTemplateRows::class, PropelItemTemplateRows::class);
        $servicesConfigurator->alias(OfferedItemTypes::class, TheliaItemTypes::class);

        // The front theme: the active template of Thelia, its parents and its parser.
        $servicesConfigurator->alias(FrontTheme::class, TheliaFrontTheme::class);

        // SEOne is a soft dependency. Autodiscovering CmsPageSeoElement would
        // reflect a class implementing an interface that does not exist on a
        // site running without SEOne, which is a fatal error, not a skip.
        if (interface_exists(SeoElementInterface::class)) {
            $servicesConfigurator->set(CmsPageSeoElement::class)
                ->autowire(true)
                ->autoconfigure(true);

            $servicesConfigurator->set(CmsPageHreflangListener::class)
                ->autowire(true)
                ->autoconfigure(true);

            // Public so the tests can ask it directly what SEOne is told.
            $servicesConfigurator->set(RequestPageHead::class)
                ->autowire(true)
                ->public();

            $servicesConfigurator->set(PageCanonicalListener::class)
                ->autowire(true)
                ->autoconfigure(true);
        }

        // The shared cache of the core: the pages of the module are shared under
        // its view and its tags, and every purge of the module reaches it.
        if (interface_exists(SharedCacheContributorInterface::class)) {
            $servicesConfigurator->set(CmsSharedCacheContributor::class)
                ->autoconfigure(true);

            $servicesConfigurator->set(CoreSharedCache::class)
                ->autowire(true)
                ->autoconfigure(true);

            $servicesConfigurator->alias(SharedPageCache::class, CoreSharedCache::class);

            $servicesConfigurator->set(SharedMaxAgeCapListener::class)
                ->autowire(true)
                ->autoconfigure(true);
        }

        // The `cms:` icons. The cache of ux-icons is private and internal to it
        // (`.ux_icons.cache`, symfony/ux-icons 2.36.1): without ux-icons the
        // invalidator has nothing to empty. The registry joins the chain below
        // the local sources (10) and above Iconify (-10).
        $servicesConfigurator->set(IconCacheInvalidator::class)
            ->args([new Reference('.ux_icons.cache', ContainerInterface::NULL_ON_INVALID_REFERENCE)]);

        if (interface_exists(IconRegistryInterface::class)) {
            $servicesConfigurator->set(CmsIconRegistry::class)
                ->args([new Reference(IconNames::class), new Reference('.ux_icons.icon_factory'), new Reference('logger')])
                ->tag('ux_icons.registry', ['priority' => 0]);
        }

        // The two pages of sections: to the component showcase itself or to the toolkit of the Flexy theme, never both.
        FlexyShowcase::registerPages($servicesConfigurator);

        // TntSearch is the other soft dependency. Its compiler pass collects
        // the `tntsearch.index` tag, so declaring the service is all it takes;
        // without the module, the built-in FULLTEXT search answers alone.
        if (class_exists(BaseIndex::class)) {
            $servicesConfigurator->set(CmsPageIndex::class)
                ->autowire(true)
                ->tag('tntsearch.index');
        }
    }

    /**
     * The front search (§2.11) runs on a native FULLTEXT index with no LIKE
     * fallback, so the storage engine has to support one before any page is
     * published.
     */
    private function assertFullTextSearchIsAvailable(): void
    {
        $connection = Propel::getConnection('TheliaMain');

        if ('mysql' !== $connection->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
            throw new \RuntimeException('Thelia CMS requires a MySQL or MariaDB database: its front-office search relies on a native FULLTEXT index.');
        }

        $version = (string) $connection->getAttribute(\PDO::ATTR_SERVER_VERSION);

        if (str_contains(strtolower($version), 'mariadb')) {
            $supported = version_compare($this->normalizeVersion($version), '10.0.5', '>=');
        } else {
            $supported = version_compare($this->normalizeVersion($version), '5.6.0', '>=');
        }

        if (!$supported) {
            throw new \RuntimeException(\sprintf('Thelia CMS requires InnoDB FULLTEXT support (MySQL 5.6+ or MariaDB 10.0.5+), server reports "%s".', $version));
        }
    }

    private function normalizeVersion(string $version): string
    {
        preg_match('/\d+(\.\d+)*/', $version, $matches);

        return $matches[0] ?? '0';
    }

    /**
     * Kept out of TheliaMain.sql on purpose: that file is only replayed on the
     * very first activation and Propel has no portable FULLTEXT declaration.
     */
    private function createSearchIndex(): void
    {
        $connection = Propel::getConnection('TheliaMain');

        $exists = $connection->prepare(
            'SELECT COUNT(*) FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = :table AND index_name = :index'
        );
        $exists->execute(['table' => 'cms_page_search', 'index' => 'ft_cms_page_search_content']);

        if ((int) $exists->fetchColumn() > 0) {
            return;
        }

        $connection->exec('ALTER TABLE `cms_page_search` ADD FULLTEXT INDEX `ft_cms_page_search_content` (`content`)');
    }
}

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

namespace TheliaCMS\Tests\Integration\Twig;

use OpenStudio\CmsBundle\Front\ThemeTemplateRenderer;
use OpenStudio\CmsBundle\Generation\GeneratorSettings;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\Document\PageDocumentWriter;
use OpenStudio\CmsBundle\Page\Head\PageHeads;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use Propel\Runtime\Propel;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Thelia\Core\Template\ParserInterface;
use Thelia\Core\Template\TemplateHelperInterface;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageDocumentQuery;
use TheliaCMS\Settings\ModuleConfigSettingStore;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Integration\Page\SavedDraft;
use TheliaCMS\Tests\Integration\PublishesInOtherLanguages;
use TheliaCMS\Tests\Support\TheliaLocalFiles;
use TheliaCMS\TheliaCMS;

/**
 * What Thelia prints for the template functions of the module and for the page template of the module, byte for byte
 * what it printed before the functions moved to the core (lot 5F2): the switcher, the mark and its label, and the body of a
 * page served through the fallback template.
 *
 * The expected text is `Tests/Fixtures/twig/twig-functions.txt`, recorded on `main` before the lot
 * (`TWIG_RECORD=<file>` records instead of comparing). Identifiers that change from one run to the next are replaced by a mark.
 */
final class TwigFunctionsWrittenTest extends CmsIntegrationTestCase
{
    use PublishesInOtherLanguages;

    private const string MARK = '{"ai_generated":true,"usage":"theliacms.page_generation","model":"model-x","generated_at":"2026-01-02T03:04:05+00:00","log_id":7}';

    private string $probes = '';

    private ?string $previousLabel = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->forgetLanguageCaches();
        $this->useAnInstalledFrontTheme();

        if ('flexy' !== $this->getService(TemplateHelperInterface::class)->getActiveFrontTemplate()->getName()) {
            self::markTestSkipped('The layout the page template is drawn in is the one of Flexy.');
        }

        $this->probes = sys_get_temp_dir().'/cms-5f2-probes-'.bin2hex(random_bytes(4));
        mkdir($this->probes);
        // @phpstan-ignore method.notFound (the parser of the theme is the Twig one)
        $this->parser()->getTwig()->getLoader()->prependPath($this->probes);
        $this->previousLabel = $this->getService(ModuleConfigSettingStore::class)->get(GeneratorSettings::AI_LABEL);
    }

    protected function tearDown(): void
    {
        $this->getService(ModuleConfigSettingStore::class)->set(GeneratorSettings::AI_LABEL, $this->previousLabel ?? '0');

        // A test skipped in setUp() made no probes directory (the empty path would glob the root).
        if ('' !== $this->probes) {
            foreach (glob($this->probes.'/*') ?: [] as $file) {
                unlink($file);
            }

            rmdir($this->probes);
        }

        $storage = TheliaLocalFiles::documents();

        foreach (CmsPageDocumentQuery::create()->select(['File'])->find()->toArray() as $file) {
            $storage->delete((string) $file);
        }

        $this->forgetLanguageCaches();
        parent::tearDown();
    }

    public function testThePrintedFunctionsAreWhatTheyWereBeforeTheyMovedToTheCore(): void
    {
        [$first] = $this->twoOtherLocales();
        $page = $this->createPage('Page a deux langues');
        $this->publishIn($page, $first, 'Page '.$first);
        $other = $this->createPage('Page de la langue seule');

        $printed = '';

        // (a) the switcher: a page in two languages, a page in one, a request that is not a page.
        $printed .= "=== switcher, page in two languages\n".$this->inRequestOfPage($page, fn (): string => $this->printed('{{ cms_page_alternates()|json_encode|raw }}'))."\n";
        $printed .= "=== switcher, page in one language\n".$this->inRequestOfPage($other, fn (): string => $this->printed('{{ cms_page_alternates()|json_encode|raw }}'))."\n";
        $this->getService(ModuleConfigSettingStore::class)->set(CmsSettings::HOME_PAGE, (string) $page->getId());
        $printed .= "=== switcher, home page\n".$this->inRequestOfPage($page, fn (): string => $this->printed('{{ cms_page_alternates()|json_encode|raw }}'))."\n";
        $printed .= "=== switcher, not a page\n".$this->inRequest(Request::create('http://localhost/panier?a=1'), fn (): string => $this->printed('{{ cms_page_alternates()|json_encode|raw }}'))."\n";

        // (b) the mark and its label, shown and not shown.
        $generated = $this->createPage('Page generee');
        Propel::getConnection()->prepare('UPDATE cms_page_content SET published_provenance = ? WHERE page_id = ?')->execute([self::MARK, $generated->getId()]);
        $template = '[{{ ai_provenance_attributes(mark) }}][{{ cms_ai_label(mark, "fr_FR") }}][{{ cms_ai_label(mark, "en_US") }}][{{ ai_provenance_attributes("not a mark") }}][{{ cms_ai_label("not a mark", "fr_FR") }}]';
        $this->getService(ModuleConfigSettingStore::class)->set(GeneratorSettings::AI_LABEL, '0');
        $printed .= "=== mark, label not shown\n".$this->printed($template, ['mark' => self::MARK])."\n";
        $this->getService(ModuleConfigSettingStore::class)->set(GeneratorSettings::AI_LABEL, '1');
        $printed .= "=== mark, label shown\n".$this->printed($template, ['mark' => self::MARK])."\n";

        // (c) the body of a page served through the fallback template: fields, documents block, mark.
        $this->getService(ModuleConfigSettingStore::class)->set(GeneratorSettings::AI_LABEL, '1');
        $printed .= "=== fallback page\n".$this->fallbackBody()."\n";

        $printed = $this->normalized($printed, [$page, $other, $generated]);
        $record = getenv('TWIG_RECORD');

        if (\is_string($record) && '' !== $record) {
            file_put_contents($record, $printed);
            self::markTestSkipped('Recorded in '.$record);
        }

        self::assertStringEqualsFile(__DIR__.'/../../Fixtures/twig/twig-functions.txt', $printed);
    }

    private function fallbackBody(): string
    {
        $writer = $this->getService(PageTypeWriter::class);
        $writer->add('recipe-5f2');
        $writer->describe('recipe-5f2', $this->locale(), 'Recette', 'Les recettes du site.', null);
        $writer->saveField('recipe-5f2', null, $this->locale(), ['code' => 'servings', 'kind' => 'integer', 'label' => 'Personnes']);
        $writer->saveField('recipe-5f2', null, $this->locale(), ['code' => 'tip', 'kind' => 'text', 'label' => 'Astuce', 'translated' => true]);

        $page = $this->createPage('Tarte aux pommes', published: false);
        $page->setPageType('recipe-5f2');
        SavedDraft::of($this->writer(), $page, $this->locale(), new PageDraft(title: 'Tarte aux pommes', fields: ['servings' => 4, 'tip' => 'Servir tiede.']));
        $this->writer()->publish((int) $page->getId(), $this->locale());
        Propel::getConnection()->prepare('UPDATE cms_page_content SET published_provenance = ? WHERE page_id = ?')->execute([self::MARK, $page->getId()]);

        $path = tempnam(sys_get_temp_dir(), 'cms-page-document-');
        file_put_contents($path, "%PDF-1.4\n%%EOF\n");
        $this->getService(PageDocumentWriter::class)->add((int) $page->getId(), [new UploadedFile($path, 'Notice.pdf', null, \UPLOAD_ERR_OK, test: true)]);

        $published = $this->getService(PublishedPageRepository::class)->find((int) $page->getId(), $this->locale());
        self::assertNotNull($published);
        $head = $this->getService(PageHeads::class)->of($published);
        $html = $this->getService(ThemeTemplateRenderer::class)->renderTemplate('@OpenStudioCms/front/cmspage.html.twig', ['cms_page' => $published, 'cms_head' => $head]);
        $crawler = new Crawler($html);

        $text = 'body class: '.$crawler->filter('body')->attr('class')."\n";
        $text .= 'h1 count: '.$crawler->filter('h1')->count()."\n";

        foreach (['h1', 'dl.cms-page__fields', 'article.cms-page__content', 'p.cms-page__ai-label'] as $selector) {
            $text .= '--- '.$selector."\n".preg_replace('/\s+/', ' ', trim($crawler->filter($selector)->outerHtml()))."\n";
        }

        $this->pageIds[] = (int) $page->getId();

        return $text;
    }

    /** @var list<int> */
    private array $pageIds = [];

    /**
     * @param list<CmsPage> $pages
     */
    private function normalized(string $text, array $pages): string
    {
        $ids = array_merge($this->pageIds, array_map(static fn (CmsPage $page): int => (int) $page->getId(), $pages));
        // Longest first: an identifier that contains another one is replaced whole.
        rsort($ids);

        foreach ($ids as $id) {
            // Not inside a JSON escape (`ç` of "Français" holds a 7).
            $text = preg_replace('/(?<![0-9])(?<!\\\\u)(?<!\\\\u[0-9a-fA-F])(?<!\\\\u[0-9a-fA-F]{2})(?<!\\\\u[0-9a-fA-F]{3})'.$id.'(?![0-9])/', 'ID', $text) ?? $text;
        }

        return preg_replace('#/cms/documents/\d+/notice-[0-9a-f]+\.pdf#', '/cms/documents/DOCUMENT.pdf', $text) ?? $text;
    }

    /**
     * @param array<string, mixed> $variables
     */
    private function printed(string $template, array $variables = []): string
    {
        static $count = 0;
        $name = 'probe-'.(++$count).'.html.twig';
        file_put_contents($this->probes.'/'.$name, $template);

        return $this->getService(ThemeTemplateRenderer::class)->renderTemplate($name, $variables);
    }

    private function inRequestOfPage(CmsPage $page, callable $work): string
    {
        $request = Request::create('/'.$page->getId().'?'.TheliaCMS::PAGE_VIEW.'_id='.$page->getId());
        $request->attributes->set('_view', TheliaCMS::PAGE_VIEW);
        $request->attributes->set(TheliaCMS::PAGE_VIEW.'_id', (int) $page->getId());

        return $this->inRequest($request, $work);
    }

    private function inRequest(Request $request, callable $work): string
    {
        $stack = $this->getService(RequestStack::class);
        $pushedByTheTestCase = $stack->pop();

        if ($pushedByTheTestCase?->hasSession()) {
            $request->setSession($pushedByTheTestCase->getSession());
        }

        $stack->push($request);

        try {
            return $work();
        } finally {
            $stack->pop();

            if (null !== $pushedByTheTestCase) {
                $stack->push($pushedByTheTestCase);
            }
        }
    }

    private function parser(): ParserInterface
    {
        $renderer = $this->getService(ThemeTemplateRenderer::class);
        $theme = (new \ReflectionProperty($renderer, 'theme'))->getValue($renderer);

        return (new \ReflectionMethod($theme, 'parser'))->invoke($theme);
    }
}

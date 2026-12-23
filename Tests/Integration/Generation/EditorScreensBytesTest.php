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

namespace TheliaCMS\Tests\Integration\Generation;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Content\Site\SiteComponentRepository;
use OpenStudio\CmsBundle\Form\Admin\CmsFormRepository;
use OpenStudio\CmsBundle\Form\Admin\CmsFormWriter;
use OpenStudio\CmsBundle\Form\Admin\FormSettings;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Tests\Support\Component\PriceTable;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * The HTML of the screens of the content editor and of the components (the editor of a page, the editor of a page of a
 * kind, the catalogue of components, a component of the theme, a component of the site, the entry of the header zone),
 * as `main` printed them before the ports and the reads of these screens moved to the core (tokens, versions, ids and
 * dates normalised). Recorded with `RECORD_ADMIN_BYTES=1`, compared otherwise. Serves the lots 6F1 to 6F4: the
 * fixtures are never recorded again after the code.
 *
 * One difference the lots allow: the links name the language by its locale (`edit_locale=en_US`, the parameter of
 * every screen of the core), where `main` named it by its identifier (`edit_language_id=2`). Lot 6F1 changed the back
 * link of the editor of a page of a kind (both land on the list of pages in the same language: `KindScreenTest`), lot
 * 6F2 every link and form of the editor of a page (the screen reads both), lot 6F3 the options of the language a
 * component is added to a page in (`cms-component-language`, posted as a locale). Each is written back as `main`
 * wrote it, with the identifier of that locale, before comparing, so the fixtures stay the bytes of `main`.
 *
 * The generation is unavailable in the database of the tests (no connection, no model): the screens are recorded so,
 * the AI of the shop being the real answer of the shop (`$this->ai` turned off for every usage), and the editor of a page
 * is recorded once more with every usage available.
 */
final class EditorScreensBytesTest extends AdminScreenTestCase
{
    private const string FIXTURES = __DIR__.'/../../Fixtures/admin-screens/';

    private const string COMPONENT = 'cms:richtext';

    /** @var array<string, int> */
    private array $ids = [];

    public function testTheEditorOfAPageIsPrintedAsBefore(): void
    {
        $this->ai->turnOff();
        $this->givenAPage();

        $this->check('content-edit.html', $this->html($this->url($this->ids['page'])));
    }

    public function testTheEditorOfAPageIsPrintedAsBeforeWhenTheGenerationIsAvailable(): void
    {
        $this->givenAPage();

        $this->check('content-edit-ai.html', $this->html($this->url($this->ids['page'])));
    }

    public function testTheEditorOfAPageWithoutContentIsPrintedAsBefore(): void
    {
        $this->ai->turnOff();
        $this->givenAPage();
        $empty = $this->createPage('Bytes empty', published: false);
        $this->ids['empty'] = (int) $empty->getId();
        \TheliaCMS\Model\CmsPageContentQuery::create()->filterByPageId($empty->getId())->delete();

        $this->check('content-edit-empty.html', $this->html($this->url($this->ids['empty'])));
    }

    public function testTheEditorOfAPageOfAKindIsPrintedAsBefore(): void
    {
        $this->ai->turnOff();
        $zone = $this->ensuredZone();
        $this->ids['zone'] = (int) $zone->getId();
        $this->getService(CmsPageWriter::class)->saveContent((int) $zone->getId(), $this->locale(), Document::richText('<h2>Bytes header</h2><p>A banner.</p>'));

        $this->check('zone-content-edit.html', $this->html($this->url($this->ids['zone'])));
    }

    public function testTheHeaderZoneEntryIsPrintedAsBefore(): void
    {
        $this->ai->turnOff();

        $this->check('zone-entry.html', $this->html('/admin/cms/zones/header'));
    }

    public function testTheCatalogueOfComponentsIsPrintedAsBefore(): void
    {
        $this->ai->turnOff();
        $this->getService(SiteComponentRepository::class)->save(PriceTable::component(), SiteComponentRepository::STATUS_READY);

        $this->check('components-list.html', $this->html('/admin/cms/components'));
    }

    public function testTheCatalogueOfComponentsIsPrintedAsBeforeWhenTheGenerationIsAvailable(): void
    {
        $this->getService(SiteComponentRepository::class)->save(PriceTable::component(), SiteComponentRepository::STATUS_READY);

        $this->check('components-list-ai.html', $this->html('/admin/cms/components'));
    }

    public function testAComponentOfTheThemeIsPrintedAsBefore(): void
    {
        $this->ai->turnOff();

        $this->check('components-show.html', $this->html('/admin/cms/components/'.self::COMPONENT));
    }

    public function testAComponentOfTheThemeIsPrintedAsBeforeWhenTheGenerationIsAvailable(): void
    {
        $this->check('components-show-ai.html', $this->html('/admin/cms/components/'.self::COMPONENT));
    }

    public function testAComponentOfTheSiteIsPrintedAsBefore(): void
    {
        $this->ai->turnOff();
        $this->getService(SiteComponentRepository::class)->save(PriceTable::component(), SiteComponentRepository::STATUS_READY);

        $this->check('components-site-show.html', $this->html('/admin/cms/components/Site:PriceTable'));
    }

    public function testTheNewComponentScreenIsPrintedAsBeforeWhenTheGenerationIsAvailable(): void
    {
        $this->check('components-site-new.html', $this->html('/admin/cms/components/site/new'));
    }

    private function givenAPage(): void
    {
        $form = $this->getService(CmsFormWriter::class)->save(null, $this->locale(), new FormSettings(
            code: 'bytes-contact',
            active: true,
            recipients: '',
            storeSubmissions: false,
            retentionDays: 365,
            sendReceipt: false,
            privacyPolicyPageId: null,
            leadEvent: false,
            title: 'Bytes contact',
            description: '',
            submitLabel: '',
            successMessage: '',
            legalNotice: '',
            receiptSubject: '',
            receiptBody: '',
        ));
        $this->ids['form'] = $form;
        self::assertCount(1, array_filter($this->getService(CmsFormRepository::class)->liveForms(), static fn ($found): bool => 'bytes-contact' === $found->code));

        $page = $this->createPage('Bytes editor', published: false);
        $this->ids['page'] = (int) $page->getId();
        // A screen rendered before the sections are: the parser of Thelia sets the `app` global at the first render.
        $this->client->request('GET', '/admin/cms/pages');
        $this->getService(CmsPageWriter::class)->saveContent($this->ids['page'], $this->locale(), new Document([
            new Section('intro', 'cms:richtext', ['html' => '<h2>Bytes intro</h2><p>A text.</p>']),
            new Section('contact', 'Partial:cms-form', ['form' => $form]),
        ]));

        // A change by hand: a row "manual" in the history.
        $edit = $this->screen($this->url($this->ids['page']))->filter('[data-testid="cms-section-edit-intro"] form[data-cms-section-form]')->form();
        $edit['cms_section_intro[html]'] = '<h2>Bytes intro</h2><p>A text, corrected.</p>';
        self::assertSame(302, $this->send('POST', $edit->getUri(), $edit->getPhpValues()));
    }

    private function url(int $pageId): string
    {
        return \sprintf('/admin/cms/pages/%d/content?edit_language_id=%d', $pageId, Lang::getDefaultLanguage()->getId());
    }

    private function html(string $url): string
    {
        $this->screen($url);

        return $this->normalise((string) $this->client->getResponse()->getContent());
    }

    private function normalise(string $html): string
    {
        $html = (string) preg_replace('/(name="[^"]*_token\]?"[^>]*value=")[^"]*"/', '$1TOKEN"', $html);
        $html = (string) preg_replace('/(value=")[^"]*("[^>]*name="[^"]*_token\]?")/', '$1TOKEN$2', $html);
        $html = (string) preg_replace('/(name="bo-token" content=")[^"]*"/', '$1TOKEN"', $html);
        $html = (string) preg_replace('/\?v=([0-9a-f]{12}|\d{6,})\b/', '?v=VERSION', $html);
        // The digest the host puts in the name of its compiled assets, and the secret and the signature of a link.
        $html = (string) preg_replace('/(\/assets\/[\w\/.-]*?)-[A-Za-z0-9_]{7}\.(js|css)\b/', '$1-DIGEST.$2', $html);
        $html = (string) preg_replace('/(data-cms-reorder-token=")[^"]*"/', '$1TOKEN"', $html);
        $html = (string) preg_replace('#(/cms-(?:component-)?preview/[^/\s"]+/[A-Za-z_]+/)\d+/[0-9a-f]{64}#', '$1EXPIRY/SIGNATURE', $html);
        $html = (string) preg_replace('/\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d[+-]\d\d:\d\d/', 'DATE', $html);
        $html = (string) preg_replace('/\b\d{4}-\d\d-\d\d( \d\d:\d\d(:\d\d)?)?\b/', 'DATE', $html);
        $html = (string) preg_replace('/\b\d\d\/\d\d\/\d{4}( \d\d:\d\d(:\d\d)?)?/', 'DATE', $html);
        // The rows of the ledger a turn of the thread is read from: their ids follow the suite, not the screens.
        $html = (string) preg_replace('/(data-testid="cms-thread-(?:turn|reply|changed|cost|left-out|pages)-)\d+"/', '$1ROW"', $html);

        // How many pages of the database hold a component is the database's, not the screens' to print.
        $html = (string) preg_replace('#<script src="[^"]*linked-pages\.js[^"]*" defer></script>\n?#', '', $html);
        $html = (string) preg_replace('#(<td class="text-end" data-testid="cms-component-pages-[^"]*" data-pages=")\d+(">).*?</td>#s', '$1N$2USAGE</td>', $html);
        $html = (string) preg_replace('#(<span class="badge text-bg-light border">)\s*(?:Unused|<button.*?</button>)\s*(</span>)#s', '$1USAGE$2', $html);

        foreach ($this->ids as $name => $id) {
            $mask = '@'.strtoupper($name).'@';
            $html = (string) preg_replace([
                '#(/admin/cms/pages/)'.$id.'(?![0-9])#',
                '#(/cms-preview/)'.$id.'(?![0-9])#',
                '#(cms_section_contact\[form\]"[^>]*value=")'.$id.'(?![0-9])#',
            ], '${1}'.$mask, $html);
        }

        $html = $this->asBeforeTheLocale($html);

        return self::owned($html);
    }

    private function asBeforeTheLocale(string $html): string
    {
        $ids = [];

        foreach (LangQuery::create()->find() as $lang) {
            $ids[(string) $lang->getLocale()] = (int) $lang->getId();
        }

        $html = (string) preg_replace_callback(
            '#edit_locale=([A-Za-z_]+)#',
            static fn (array $found): string => 'edit_language_id='.($ids[$found[1]] ?? $found[1]),
            $html,
        );

        // The options of the language a component is added to a page in, and of that select only.
        return (string) preg_replace_callback(
            '#<select\b[^>]*\bid="cms-component-language"[^>]*>.*?</select>#s',
            static fn (array $select): string => (string) preg_replace_callback(
                '#(<option value=")([A-Za-z_]+)(")#',
                static fn (array $found): string => $found[1].($ids[$found[2]] ?? $found[2]).$found[3],
                $select[0],
            ),
            $html,
        );
    }

    /**
     * What the screens print themselves: the title and the body (the main area when the layout has one), not the head,
     * where the assets of the host are listed.
     */
    private static function owned(string $html): string
    {
        $parts = [];

        if (1 === preg_match('#<title>.*?</title>#s', $html, $found)) {
            $parts[] = $found[0];
        }

        if (str_contains($html, '<main')) {
            foreach (['#<body[^>]*>#', '#<main\b.*?</main>#s'] as $pattern) {
                if (1 === preg_match($pattern, $html, $found)) {
                    $parts[] = $found[0];
                }
            }
        } elseif (1 === preg_match('#<body\b.*</body>#s', $html, $found)) {
            $parts[] = $found[0];
        }

        return implode("\n", $parts);
    }

    /**
     * The Symfony-version detail of the choice labels, the Thelia-version margin of the language switcher and skip link
     * target of the layout, and the scripts other modules hang at the foot of a page once one of their hooks was loaded
     * earlier in the same process (TheliaBlocks, TheliaLibrary): they depend on the versions and the order of the suite,
     * not on the screens.
     * Applied to the screen AND to the recorded bytes.
     */
    private static function clean(string $html): string
    {
        $html = self::withoutTheSkipLinkTargetOfTheMain(self::withoutTheMarginOfTheLanguageSwitcher(self::withoutTheRequiredClassOfChoiceLabels($html)));
        $html = self::withoutTheTiptap12Settings($html);

        return (string) preg_replace('#(/TheliaCMS/assets/[^"]*"[^>]*></script>)\s*(?:<script\b(?![^>]*TheliaCMS).*?</script>\s*)*(</body>)#s', "$1\n    $2", $html);
    }

    /**
     * The texts of its buttons and the upload of images, which the Tiptap module writes in its settings since 1.2.
     */
    private static function withoutTheTiptap12Settings(string $html): string
    {
        return (string) preg_replace_callback(
            '#<script id="tiptap-editor-config"[^>]*>.*?</script>#s',
            static fn (array $script): string => (string) preg_replace(['#,"labels":\{[^{}]*\}#', '#,"imageUpload":\{[^{}]*\}#'], '', $script[0]),
            $html,
        );
    }

    private function check(string $name, string $actual): void
    {
        $file = self::FIXTURES.$name;

        if (false !== getenv('RECORD_ADMIN_BYTES')) {
            file_put_contents($file, $actual);
            self::assertNotSame('', $actual, 'recorded');

            return;
        }

        self::assertSame(self::clean((string) file_get_contents($file)), self::clean($actual));
    }
}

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

namespace TheliaCMS\Tests\Integration\Page;

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\ContentWriter;
use OpenStudio\CmsBundle\Content\ImageSection;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Install\LegalPageTemplates;
use OpenStudio\CmsBundle\Media\CmsMediaLibrary;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use Thelia\Model\LangQuery;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Model\CmsPageContentQuery;
use TheliaCMS\Model\CmsTag;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;
use TheliaLibrary\Model\LibraryImage;

/**
 * The HTML of the page screens (list, filtered list, branch, bin, edit screens, bulk confirmation, the drawers of the
 * linked pages) and the JSON of the page source of the pickers, as `main` printed them before the reads of the screens
 * moved to the core (tokens, versions, ids and dates normalised). Recorded with `RECORD_ADMIN_BYTES=1`, compared
 * otherwise. Serves the lots 6C2a and 6C2b.
 */
final class PageScreensBytesTest extends AdminScreenTestCase
{
    /** The theme marks <main> as the target of its skip link from 3.5: the screens compare without it. */
    private const string SKIP_LINK_TARGET = ' id="bo-main-content" tabindex="-1"';

    private const string FIXTURES = __DIR__.'/../../Fixtures/admin-screens/';

    private const string COMPONENT = ImageSection::NAME;

    private const int PRODUCT_ID = 765431;

    /** @var array<string, int> */
    private array $ids = [];

    private int $tagId = 0;

    private int $imageId = 0;

    public function testThePagesListIsPrintedAsBefore(): void
    {
        $this->givenPages();

        $this->check('pages-list.html', $this->html('/admin/cms/pages'));
    }

    public function testTheFilteredListIsPrintedAsBefore(): void
    {
        $this->givenPages();

        $this->check('pages-list-filtered.html', $this->html('/admin/cms/pages?q=Bytes&tag='.$this->tagId));
    }

    public function testABranchOfTheTreeIsPrintedAsBefore(): void
    {
        $this->givenPages();

        $this->check('pages-list-branch.html', $this->html('/admin/cms/pages?inside='.$this->ids['parent']));
    }

    public function testTheBinIsPrintedAsBefore(): void
    {
        $this->givenPages();

        $this->check('pages-trash.html', $this->html('/admin/cms/pages/trash'));
    }

    public function testTheEditScreenOfAPageIsPrintedAsBefore(): void
    {
        $this->givenPages();

        $this->check('pages-edit.html', $this->html('/admin/cms/pages/'.$this->ids['child']));
    }

    public function testTheNewPageScreenIsPrintedAsBefore(): void
    {
        $this->givenPages();

        $this->check('pages-new.html', $this->html('/admin/cms/pages/new'));
    }

    public function testTheBulkConfirmationsArePrintedAsBefore(): void
    {
        $this->givenPages();
        $token = $this->tokenOfTheForm($this->screen('/admin/cms/pages?q=Bytes'), '/admin/cms/pages/bulk');

        foreach (['trash', 'publish'] as $action) {
            $this->client->request('POST', '/admin/cms/pages/bulk?q=Bytes', [
                '_token' => $token,
                'action' => $action,
                'pages' => [(string) $this->ids['parent'], (string) $this->ids['draft']],
            ], [], self::SAME_SITE);
            self::assertSame(200, $this->client->getResponse()->getStatusCode());

            $this->check('pages-bulk-'.$action.'.html', $this->normalise((string) $this->client->getResponse()->getContent()));
        }
    }

    public function testTheLinkedPagesDrawersArePrintedAsBefore(): void
    {
        $this->givenPages();

        $keys = [
            'component' => self::COMPONENT,
            'tag' => (string) $this->tagId,
            'page-type' => 'default',
            'media' => (string) $this->imageId,
        ];

        foreach ($keys as $kind => $key) {
            $this->client->request('GET', '/admin/cms/linked-pages/'.$kind.'?key='.$key, [], [], self::XHR);
            self::assertSame(200, $this->client->getResponse()->getStatusCode(), $kind);

            $this->check('pages-linked-'.$kind.'.html', $this->normalise((string) $this->client->getResponse()->getContent()));
        }
    }

    public function testThePageSourceOfThePickersIsPrintedAsBefore(): void
    {
        $this->givenPages();
        $out = [];

        foreach ([
            'search' => '?q=Bytes',
            'id' => '?id='.$this->ids['child'],
            'except' => '?q=Bytes&except='.$this->ids['parent'],
        ] as $name => $query) {
            $this->client->request('GET', '/admin/cms/partials/sources/pages'.$query, [], [], self::XHR);
            self::assertSame(200, $this->client->getResponse()->getStatusCode(), $name);
            $response = $this->client->getResponse();
            $out[] = $name.' total='.$response->headers->get('X-Total-Count').' type='.$response->headers->get('Content-Type')."\n".(string) $response->getContent();
        }

        $this->check('pages-source.json.txt', $this->normalise(implode("\n\n", $out)));
    }

    private function givenPages(): void
    {
        $writer = $this->getService(CmsPageWriter::class);

        $tag = (new CmsTag())->setName('Bytes tag')->setColor('#dc4a7b')->setTextColor('#ffffff');
        $tag->save();
        $this->tagId = (int) $tag->getId();

        $parent = $this->createPage('Bytes parent');
        $child = $this->createPage('Bytes child');
        $second = $this->createPage('Bytes second child');
        $draft = $this->createPage('Bytes draft', published: false);
        $binned = $this->createPage('Bytes binned');

        foreach ([$child, $second] as $page) {
            $page->setParent((int) $parent->getId())->save();
        }

        $parent->setTagId($this->tagId)->save();
        $child->setTagId($this->tagId)->save();

        $image = new LibraryImage();
        $image->setDecorative(1);
        $image->setLocale($this->locale())->setFileName('bytes.jpg')->setTitle('bytes.jpg');
        $image->save();
        $this->imageId = (int) $image->getId();
        $this->getService(CmsMediaLibrary::class)->tag($this->imageId);

        $document = new Document([new Section('picture', ImageSection::NAME, ['image' => $this->imageId, 'alt' => ''])]);
        $writer->saveContent((int) $second->getId(), $this->locale(), $document);
        $this->getService(ContentWriter::class)->saveContent($this->itemTarget(CatalogueItemType::Product, self::PRODUCT_ID, $this->locale()), $document);

        foreach (CmsPageContentQuery::create()->filterByPageId($child->getId())->find() as $content) {
            $content->setDraftDocument(json_encode(['sections' => [['id' => 'probe', 'component' => self::COMPONENT, 'props' => []]]], \JSON_THROW_ON_ERROR))->save();
        }

        $writer->moveToTrash((int) $binned->getId());

        $sample = $this->createPage('Bytes sample text');
        $content = CmsPageContentQuery::create()->filterByPageId($sample->getId())->filterByLocale($this->locale())->findOne();
        self::assertNotNull($content);
        $legal = LegalPageTemplates::PAGES['legal-notice'];
        $content->setPublishedHtml(LegalPageTemplates::html($legal[\array_key_exists($this->locale(), $legal) ? $this->locale() : 'en_US']))->save();

        $bare = new LibraryImage();
        $bare->setFileName('bare-bytes.jpg')->setWidth(800)->setHeight(600)->setDecorative(0);
        $bare->setLocale($this->locale())->setTitle('Bare');
        $bare->save();
        $this->getService(CmsMediaLibrary::class)->tag((int) $bare->getId());
        $access = $this->createPage('Bytes accessibility', published: false);
        $writer->saveContent((int) $access->getId(), $this->locale(), Document::richText(\sprintf('<h2>Bytes</h2><img src="/image-library/%d/full/800,600/0/default.jpg" alt="">', $bare->getId())));
        $writer->publish((int) $access->getId(), $this->locale());

        // A draft saved a second after the publication makes the page "modified since publication": the run decides.
        // The drafts of the fixtures are as old as their publication, so every run prints the same state.
        $this->getPropelConnection()->exec('UPDATE cms_page_content SET updated_at = published_at WHERE published_at IS NOT NULL AND updated_at > published_at');

        $this->ids = $this->idsOf(['parent' => $parent, 'child' => $child, 'second' => $second, 'draft' => $draft, 'binned' => $binned, 'sample' => $sample, 'access' => $access]);
    }

    /**
     * @param array<string, CmsPage> $pages
     *
     * @return array<string, int>
     */
    private function idsOf(array $pages): array
    {
        return array_map(static fn (CmsPage $page): int => (int) $page->getId(), $pages);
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
        $html = (string) preg_replace('/\?v=[0-9a-f]{12}/', '?v=VERSION', $html);
        $html = $this->asBeforeTheLocale($html);
        // What the pages of the database before this run make of the counters of the screens is not the screens' to print.
        $html = (string) preg_replace('/(data-testid="cms-pages-status-count-\w+">)\(\d+\)/', '$1(N)', $html);
        $html = (string) preg_replace('/(<span class="badge bg-secondary[^"]*">)\d+(<\/span>)/', '$1N$2', $html);
        $html = (string) preg_replace('/\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d[+-]\d\d:\d\d/', 'DATE', $html);
        $html = (string) preg_replace('/\b\d{4}-\d\d-\d\d( \d\d:\d\d(:\d\d)?)?\b/', 'DATE', $html);
        $html = (string) preg_replace('/\b\d\d\/\d\d\/\d{4}( \d\d:\d\d(:\d\d)?)?/', 'DATE', $html);

        // An identifier is masked where the screens print THAT identifier, in the shapes the fixtures hold, never after a bare `-` or
        // `=`: on a fresh database a page is 6 and a tag 1, which is also a CSS class (`me-1`), a language or a count.
        $names = [];

        foreach (['parent', 'child', 'second', 'draft', 'binned', 'sample', 'access'] as $name) {
            $names[$this->ids[$name]] = '@'.strtoupper($name).'@';
        }

        $page = static fn (array $found): string => $found[1].($names[(int) $found[2]] ?? $found[2]).($found[3] ?? '');
        $pageIds = [
            '#(/admin/cms/pages/)(\d+)(?![0-9])#',
            '#((?:[?&]|&amp;)(?:open|inside|parent|except|object_id)=|(?:open|inside|parent)%3D)(\d+)(?![0-9])#',
            '#(data-(?:id|row-id|parent|page-id)=")(\d+)(?![0-9])#',
            '#(cms-[a-z-]*-)(\d+)(?=["&])#',
            '#(name="(?:pages\[\]|inside|open)" value=")(\d+)(?![0-9])#',
            '#(name="cms_page\[parent\]"[^>]*value=")(\d+)(?![0-9])#',
            '#("id":)(\d+)(?![0-9])#',
        ];

        foreach ($pageIds as $pattern) {
            $html = (string) preg_replace_callback($pattern, $page, $html);
        }

        // The tag: its address, its filters and its option in the selects of tags, where the other options are dropped.
        $tag = '@TAG@';
        $html = (string) preg_replace('#((?:[?&]|&amp;)tag=|tag%3D|/tags/)'.$this->tagId.'(?![0-9])#', '$1'.$tag, $html);
        $html = (string) preg_replace_callback(
            '#<select[^>]*name="(?:tag|set_tag|cms_page\[tag\])"[^>]*>.*?</select>#s',
            fn (array $select): string => (string) preg_replace('#[ \t]*<option value="\d+"[^>]*>[^<]*</option>\n?#', '', (string) preg_replace('#<option value="'.$this->tagId.'"#', '<option value="'.$tag.'"', $select[0])),
            $html,
        );

        return self::owned($html);
    }

    /**
     * The one difference lot 6C2a allows: the links the moved classes build name the language by its locale
     * (`edit_locale=fr_FR`), where `main` named it by its identifier (`edit_language_id=2`). Written back as `main`
     * wrote it, so the fixtures stay the bytes of `main`.
     */
    private function asBeforeTheLocale(string $html): string
    {
        $ids = [];

        foreach (LangQuery::create()->find() as $lang) {
            $ids[(string) $lang->getLocale()] = (int) $lang->getId();
        }

        $html = (string) preg_replace_callback('/edit_locale=([A-Za-z_]+)/', static fn (array $found): string => 'edit_language_id='.($ids[$found[1]] ?? $found[1]), $html);

        return (string) preg_replace_callback('/(name=")edit_locale(" value=")([A-Za-z_]+)"/', static fn (array $found): string => $found[1].'edit_language_id'.$found[2].($ids[$found[3]] ?? $found[3]).'"', $html);
    }

    /**
     * Keeps what the screens print themselves and leaves out the rows of pages the database held already.
     */
    private static function owned(string $html): string
    {
        if (str_contains($html, '<main')) {
            $parts = [];

            foreach (['#<title>.*?</title>#s', '#<body[^>]*>#', '#<main\b.*?</main>#s'] as $pattern) {
                if (1 === preg_match($pattern, $html, $found)) {
                    $parts[] = str_replace(self::SKIP_LINK_TARGET, '', $found[0]);
                }
            }

            $html = implode("\n", $parts);
        }

        $mine = ['PARENT', 'CHILD', 'SECOND', 'DRAFT', 'BINNED', 'SAMPLE', 'ACCESS'];

        // The pages behind a number: the pages of the database before the run are not the fixtures', nor is their count.
        $html = (string) preg_replace_callback(
            '#[ \t]*<li class="list-group-item" data-testid="cms-linked-page"[^>]*data-id="(@?\w+@?)">.*?</li>\n?#s',
            static fn (array $row): string => \in_array(trim($row[1], '@'), [...$mine, (string) self::PRODUCT_ID], true) ? $row[0] : '',
            $html,
        );
        $html = (string) preg_replace('/data-total="\d+"/', 'data-total="N"', $html);
        $html = (string) preg_replace('/\b\d+ page\(s\)/', 'N page(s)', $html);

        return (string) preg_replace_callback(
            '#[ \t]*<tr\b[^>]*data-testid="cms-page-(?:row|trash-row)-(@?\w+@?)"[^>]*>.*?</tr>\n?#s',
            static fn (array $row): string => \in_array(trim($row[1], '@'), $mine, true) ? $row[0] : '',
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

        self::assertSame(self::withoutTheMarginOfTheLanguageSwitcher(self::withoutTheRequiredClassOfChoiceLabels((string) file_get_contents($file))), self::withoutTheMarginOfTheLanguageSwitcher(self::withoutTheRequiredClassOfChoiceLabels($actual)));
    }
}

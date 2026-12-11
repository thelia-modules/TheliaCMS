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

namespace TheliaCMS\Tests\Integration\Menu;

use OpenStudio\CmsBundle\Menu\Admin\CmsMenuRepository;
use OpenStudio\CmsBundle\Menu\Admin\CmsMenuWriter;
use OpenStudio\CmsBundle\Menu\Admin\MenuItemData;
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Menu\MenuTargetType;
use Propel\Runtime\ActiveQuery\Criteria;
use Thelia\Model\LangQuery;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * The HTML of the menu screens (the list empty and with two menus, one with a language of its own, the edit screen with
 * nested entries of every kind, the entry form of each kind, the two confirmations) as `main` printed them before the
 * screens moved to the core (tokens, versions and ids normalised). Recorded with `RECORD_ADMIN_BYTES=1`, compared
 * otherwise. Serves lot 6E.
 */
final class MenuScreensBytesTest extends AdminScreenTestCase
{
    /** The theme marks <main> as the target of its skip link from 3.5: the screens compare without it. */
    private const string SKIP_LINK_TARGET = ' id="bo-main-content" tabindex="-1"';

    private const string FIXTURES = __DIR__.'/../../Fixtures/admin-screens/';

    private const string LIST = '/admin/cms/menus';

    /** @var array<string, int> */
    private array $ids = [];

    private string $other = '';

    protected function setUp(): void
    {
        parent::setUp();

        $other = LangQuery::create()->filterByActive(true)->filterByLocale($this->locale(), Criteria::NOT_EQUAL)->orderByPosition()->findOne();

        if (null === $other) {
            self::markTestSkipped('A second active language is needed.');
        }

        $this->other = (string) $other->getLocale();
    }

    public function testTheEmptyListIsPrintedAsBefore(): void
    {
        $writer = $this->getService(CmsMenuWriter::class);
        $repository = $this->getService(CmsMenuRepository::class);

        foreach ($repository->sharedMenus() as $menu) {
            $writer->deleteMenu($menu);
        }

        $this->getService(MenuCache::class)->invalidate();
        $this->check('menu-list-empty.html', $this->html(self::LIST));
    }

    public function testTheListWithTwoMenusIsPrintedAsBefore(): void
    {
        $this->givenMenus();

        $this->check('menu-list.html', $this->html(self::LIST));
    }

    public function testTheEditScreensArePrintedAsBefore(): void
    {
        $this->givenMenus();

        $this->check('menu-edit.html', $this->html($this->address('menu')));
        $this->check('menu-edit-own-menu.html', $this->html($this->address('own').'?edit_language_id='.$this->otherId()));
        $this->check('menu-new.html', $this->html(self::LIST.'/new'));
    }

    public function testTheEntryFormOfEachKindIsPrintedAsBefore(): void
    {
        $this->givenMenus();

        foreach (['page', 'url', 'heading', 'category', 'hidden'] as $kind) {
            $this->check('menu-entry-'.$kind.'.html', $this->html($this->address('menu').'/entries/'.$this->ids['entry-'.$kind]));
        }
    }

    public function testTheConfirmationsArePrintedAsBefore(): void
    {
        $this->givenMenus();

        $this->check('menu-confirm-realign.html', $this->html($this->address('own').'/realign?source=shared&edit_language_id='.$this->otherId()));
        $this->check('menu-confirm-reattach.html', $this->html($this->address('own').'/reattach?edit_language_id='.$this->otherId()));
    }

    private function givenMenus(): void
    {
        $writer = $this->getService(CmsMenuWriter::class);
        $repository = $this->getService(CmsMenuRepository::class);
        $factory = new FixtureFactory($this->getPropelConnection());

        $this->ids['menu'] = $writer->saveMenu(null, $this->locale(), 'bytes-menu', 'Bytes menu');
        $this->ids['plain'] = $writer->saveMenu(null, $this->locale(), 'bytes-plain', 'Bytes plain', false);
        $menu = $repository->find($this->ids['menu']);
        self::assertNotNull($menu);

        $page = $this->createPage('Bytes menu page');
        $category = $factory->category();
        $category->setLocale($this->locale())->setTitle('Bytes menu category')->save();
        $this->ids['page'] = (int) $page->getId();
        $this->ids['category'] = (int) $category->getId();

        $this->ids['entry-page'] = $writer->saveItem($menu, null, $this->locale(), new MenuItemData(MenuTargetType::Page, $this->ids['page'], null, 'Bytes page entry', 0, false));
        $this->ids['entry-url'] = $writer->saveItem($menu, null, $this->locale(), new MenuItemData(MenuTargetType::Url, null, 'https://example.org/bytes', 'Bytes address', 0, true));
        $this->ids['entry-heading'] = $writer->saveItem($menu, null, $this->locale(), new MenuItemData(MenuTargetType::None, null, null, 'Bytes heading', 0, false));
        $this->ids['entry-nested'] = $writer->saveItem($menu, null, $this->locale(), new MenuItemData(MenuTargetType::Url, null, '/bytes-nested', 'Bytes nested', $this->ids['entry-heading'], false));
        $this->ids['entry-category'] = $writer->saveItem($menu, null, $this->locale(), new MenuItemData(MenuTargetType::Category, $this->ids['category'], null, 'Bytes category entry', 0, false));
        $this->ids['entry-hidden'] = $writer->saveItem($menu, null, $this->locale(), new MenuItemData(MenuTargetType::Url, null, '/bytes-hidden', 'Bytes hidden', 0, false, false));

        $own = $writer->detach('bytes-menu', $this->other);
        $this->ids['own'] = $own->id;

        foreach ($repository->rows($own, $this->other) as $index => $row) {
            $this->ids['own-entry-'.$index] = $row->id();
        }

        $this->getService(MenuCache::class)->invalidate();
    }

    private function address(string $name): string
    {
        return self::LIST.'/'.$this->ids[$name];
    }

    private function otherId(): int
    {
        return (int) LangQuery::create()->findOneByLocale($this->other)?->getId();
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
        $html = (string) preg_replace('/\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d[+-]\d\d:\d\d/', 'DATE', $html);
        $html = (string) preg_replace('/\b\d{4}-\d\d-\d\d( \d\d:\d\d(:\d\d)?)?\b/', 'DATE', $html);
        $html = $this->asBeforeTheLocale($html);

        $menus = [];
        $items = [];
        $others = [];

        foreach ($this->ids as $name => $id) {
            if (\in_array($name, ['menu', 'plain', 'own'], true)) {
                $menus[$id] = '@'.strtoupper($name).'@';
            } elseif (str_starts_with($name, 'entry-') || str_starts_with($name, 'own-entry-')) {
                $items[$id] = '@'.strtoupper($name).'@';
            } else {
                $others[$id] = '@'.strtoupper($name).'@';
            }
        }

        $by = static fn (array $names): \Closure => static fn (array $found): string => $found[1].($names[(int) $found[2]] ?? $found[2]);

        foreach ([
            ['#(/admin/cms/menus/)(\d+)(?![0-9])#', $menus],
            ['#(cms-menu-(?:row|hidden|entries|locale)-)(\d+)(?![0-9])#', $menus],
            ['#(>\s*\#)(\d+)(?![0-9])#', $menus],
            ['#(/entries/)(\d+)(?![0-9])#', $items],
            ['#(cms-menu-entry-)(\d+)(?![0-9])#', $items],
            ['#(data-row-id=")(\d+)(?![0-9])#', $items],
            ['#(data-parent=")(\d+)(?![0-9])#', $items],
            ['#(<option value=")(\d+)(?=")#', $items],
            ['#(">\#)(\d+)(?=</option>)#', $items],
            ['#(\[parent\]"[^>]*value=")(\d+)(?![0-9])#', $items],
            ['#(\[(?:pageId|categoryId)\]"[^>]*value=")(\d+)(?![0-9])#', $others],
        ] as [$pattern, $names]) {
            $html = (string) preg_replace_callback($pattern, $by($names), $html);
        }

        return $this->owned($html);
    }

    /**
     * The one difference lot 6E allows: links name the language by its locale where `main` named it by its identifier,
     * written back as `main` wrote it so the fixtures stay the bytes of `main`.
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

    private function owned(string $html): string
    {
        if (!str_contains($html, '<main')) {
            return $html;
        }

        $parts = [];

        foreach (['#<title>.*?</title>#s', '#<body[^>]*>#', '#<main\b.*?</main>#s'] as $pattern) {
            if (1 === preg_match($pattern, $html, $found)) {
                $parts[] = str_replace(self::SKIP_LINK_TARGET, '', $found[0]);
            }
        }

        return implode("\n", $parts);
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

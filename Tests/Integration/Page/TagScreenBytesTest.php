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

use TheliaCMS\Model\CmsTag;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * The HTML of the tags list, of the tags edit screen and of the side navigation, as `main` printed it before the
 * screens moved to the neutral layout of the core (tokens, versions and ids normalised). Recorded with
 * `RECORD_ADMIN_BYTES=1`, compared otherwise.
 */
final class TagScreenBytesTest extends AdminScreenTestCase
{
    /** The theme marks <main> as the target of its skip link from 3.5: the screens compare without it. */
    private const string SKIP_LINK_TARGET = ' id="bo-main-content" tabindex="-1"';

    private const string FIXTURES = __DIR__.'/../../Fixtures/admin-screens/';

    public function testTheTagsListIsPrintedAsBefore(): void
    {
        [$recette, $page] = $this->fixtures();

        $this->check('tags-list.html', $this->normalise($this->html('/admin/cms/tags'), $recette, $page));
    }

    public function testTheTagEditScreenIsPrintedAsBefore(): void
    {
        [$recette, $page] = $this->fixtures();

        $this->check('tags-edit.html', $this->normalise($this->html('/admin/cms/tags/'.$recette), $recette, $page));
    }

    public function testTheSideNavigationIsPrintedAsBefore(): void
    {
        [$recette, $page] = $this->fixtures();
        $screen = $this->screen('/admin/cms/tags');
        $nav = $screen->filter('[data-testid="bo-nav-cms"]');
        self::assertSame(1, $nav->count());

        $this->check('side-nav.html', $this->normalise((string) $nav->outerHtml(), $recette, $page));
    }

    /**
     * @return array{int, int}
     */
    private function fixtures(): array
    {
        $recette = (new CmsTag())->setName('Recette');
        $recette->save();
        $other = (new CmsTag())->setName('Actualité')->setColor('#dc4a7b')->setTextColor('#ffffff');
        $other->save();
        $page = $this->createPage('Gratin de pâtes');
        $page->setTagId($recette->getId())->save();

        return [(int) $recette->getId(), (int) $page->getId()];
    }

    private function html(string $url): string
    {
        $this->screen($url);

        return (string) $this->client->getResponse()->getContent();
    }

    private function normalise(string $html, int $tag, int $page): string
    {
        $html = (string) preg_replace('/(name="_token"[^>]*value=")[^"]*"/', '$1TOKEN"', $html);
        $html = (string) preg_replace('/(value=")[^"]*("[^>]*name="_token")/', '$1TOKEN$2', $html);
        $html = (string) preg_replace('/(name="page_tag\[_token\]"[^>]*value=")[^"]*"/', '$1TOKEN"', $html);
        $html = (string) preg_replace('/(name="bo-token" content=")[^"]*"/', '$1TOKEN"', $html);
        $html = (string) preg_replace('/\?v=[0-9a-f]{12}/', '?v=VERSION', $html);
        $html = (string) preg_replace('/\/tags\/'.$tag.'\b/', '/tags/TAG', $html);
        $html = (string) preg_replace('/(data-testid="[^"]*-)'.$tag.'"/', '$1TAG"', $html);
        $html = (string) preg_replace('/(linked-pages\/tag\?key=)'.$tag.'\b/', '$1TAG', $html);
        // The other tag of the fixtures, written right after the first.
        $html = (string) preg_replace('/(data-testid="[^"]*-)'.($tag + 1).'"/', '$1OTHER"', $html);
        $html = (string) preg_replace('/(\/tags\/)'.($tag + 1).'\b/', '$1OTHER', $html);

        return self::owned($html);
    }

    /**
     * What the screens print themselves: the title, the opening of the body and the main part, with the rows of the
     * tags of the test only (a test earlier in the run may leave tags in the table), and the side navigation. The head
     * and the end of the page hold what other modules add through their hooks, depending on the run.
     */
    private static function owned(string $html): string
    {
        $parts = [];

        foreach (['#<title>.*?</title>#s', '#<body[^>]*>#', '#<main\b.*?</main>#s', '#<li class="nav-item" data-testid="bo-nav-cms".*?\n</li>#s'] as $pattern) {
            if (1 === preg_match($pattern, $html, $found)) {
                $parts[] = str_replace(self::SKIP_LINK_TARGET, '', $found[0]);
            }
        }

        return (string) preg_replace_callback(
            '#[ \t]*<tr data-testid="cms-tag-row-(\w+)">.*?</tr>\n?#s',
            static fn (array $row): string => \in_array($row[1], ['TAG', 'OTHER'], true) ? $row[0] : '',
            implode("\n", $parts),
        );
    }

    private function check(string $name, string $actual): void
    {
        $file = self::FIXTURES.$name;

        if (false !== getenv('RECORD_ADMIN_BYTES')) {
            file_put_contents($file, $actual);
            self::markTestSkipped('recorded');
        }

        self::assertSame((string) file_get_contents($file), $actual);
    }
}

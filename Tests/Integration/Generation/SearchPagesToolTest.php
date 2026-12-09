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

use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\Tool\SearchPagesTool;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The pages of the site a page may link to, as the storage lists them: online in the language, found by a part of
 * their title, the page being written left out.
 */
final class SearchPagesToolTest extends CmsIntegrationTestCase
{
    public function testThePagesOnlineAreListedWithTheirIdTheirTitleAndTheirAddress(): void
    {
        $online = $this->createPage('Linktool tarif');
        $this->createPage('Linktool brouillon', published: false);
        $this->createPage('Linktool masquée', visible: false);
        $binned = $this->createPage('Linktool corbeille');
        $this->writer()->moveToTrash((int) $binned->getId());
        $waiting = $this->createPage('Linktool à venir');
        $waiting->setPublishAt(new \DateTimeImmutable('+1 month'))->save();
        $current = $this->createPage('Linktool en cours');

        $found = $this->found('Linktool', $current);

        self::assertSame([(int) $online->getId()], array_column($found, 'id'));
        self::assertSame('Linktool tarif', $found[0]['title']);
        self::assertNotSame('', $found[0]['url']);
        self::assertStringContainsString('linktool-tarif', $found[0]['url']);
    }

    public function testThePageBeingWrittenIsLeftOutAndAnEmptyQueryListsTheOthers(): void
    {
        $other = $this->createPage('Linkempty autre');
        $current = $this->createPage('Linkempty courante');

        $ids = array_column($this->found('', $current), 'id');

        self::assertContains((int) $other->getId(), $ids);
        self::assertNotContains((int) $current->getId(), $ids);
        self::assertContains((int) $current->getId(), array_column($this->found('Linkempty', $other), 'id'), 'It is left out of its own search only.');
    }

    public function testAPartOfTheTitleIsTakenLiterally(): void
    {
        $percent = $this->createPage('Linkpct 100% bio');
        $this->createPage('Linkpct 100 bio');
        $current = $this->createPage('Linkpct courante');

        self::assertSame([(int) $percent->getId()], array_column($this->found('100%', $current), 'id'));
        self::assertSame([], $this->found('absentissime', $current));
    }

    public function testTheListStopsAtTwentyPages(): void
    {
        for ($i = 1; $i <= 22; ++$i) {
            $this->createPage(\sprintf('Linklimit %02d', $i));
        }

        $found = $this->found('Linklimit', $this->createPage('Linklimit courante', published: false));

        self::assertCount(20, $found);
        self::assertSame('Linklimit 01', $found[0]['title']);
    }

    public function testNothingFoundIsSaidInWords(): void
    {
        $current = $this->createPage('Linknone courante', published: false);
        $tool = $this->getService(SearchPagesTool::class);

        self::assertSame('No page online matches.', $tool->run(['query' => 'absentissime'], $this->request($current)));
    }

    public function testAnEmptyQueryOnASiteWithoutPagesInTheLanguageIsSaidInWords(): void
    {
        $current = $this->createPage('Linkvoid courante', published: false);
        $request = GenerationRequest::fromBrief(TargetOfPage::of($current, 'xx_XX'), 'xx_XX', new Brief('A page.'));

        self::assertSame('The site has no other page online in this language yet.', $this->getService(SearchPagesTool::class)->run(['query' => ''], $request));
        self::assertSame('No page online matches.', $this->getService(SearchPagesTool::class)->run(['query' => 'quelquechose'], $request));
    }

    /**
     * @return list<array{id: int, title: string, url: string}>
     */
    private function found(string $query, \TheliaCMS\Model\CmsPage $current): array
    {
        $json = $this->getService(SearchPagesTool::class)->run(['query' => $query], $this->request($current));
        $decoded = json_decode($json, true);

        return \is_array($decoded) ? $decoded : [];
    }

    private function request(\TheliaCMS\Model\CmsPage $current): GenerationRequest
    {
        return GenerationRequest::fromBrief(TargetOfPage::of($current, $this->locale()), $this->locale(), new Brief('A page.'));
    }
}

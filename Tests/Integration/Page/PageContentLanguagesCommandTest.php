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

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\ContentSnapshot;
use OpenStudio\CmsBundle\Locale\Languages;
use Symfony\Component\Console\Tester\CommandTester;
use TheliaCMS\Page\PropelPageContentRows;
use TheliaCMS\Page\PublishPagesCommand;
use TheliaCMS\Page\RenderPagesCommand;
use TheliaCMS\Page\RenderPublishedCommand;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The languages the three commands work on come from the rows of the content (lot J2b1): a row that holds no draft
 * is not a draft to publish or to render, a row that holds no published document is not online, and the languages
 * asked for restrict the list.
 */
final class PageContentLanguagesCommandTest extends CmsIntegrationTestCase
{
    public function testPublishingListsTheLanguagesThatHoldADraftAndNoOther(): void
    {
        [$id, $first, $second] = $this->pageWithTwoDrafts();
        (new PropelPageContentRows())->ensure($id, 'xx_XX');
        (new PropelPageContentRows())->publish($id, 'yy_YY', new ContentSnapshot('{}', '<p>x</p>', null));

        $all = $this->runCommand(PublishPagesCommand::class, ['--page' => [(string) $id], '--dry-run' => true]);

        self::assertStringContainsString(\sprintf('#%d %s', $id, $first), $all);
        self::assertStringContainsString(\sprintf('#%d %s', $id, $second), $all);
        self::assertStringNotContainsString('xx_XX', $all, 'An empty row is no draft.');
        self::assertStringNotContainsString('yy_YY', $all, 'A row with no draft is no draft.');

        $one = $this->runCommand(PublishPagesCommand::class, ['--page' => [(string) $id], '--dry-run' => true, '--locale' => [$second]]);

        self::assertStringContainsString(\sprintf('#%d %s', $id, $second), $one);
        self::assertStringNotContainsString(\sprintf('#%d %s', $id, $first), $one, 'Only the language asked for.');
    }

    public function testRenderingDraftsAgainCountsTheDraftsAndNoOtherRow(): void
    {
        [$id, $first, $second] = $this->pageWithTwoDrafts();
        $contents = new PropelPageContentRows();
        $contents->ensure($id, 'xx_XX');
        $this->makeDraftsStale($id, [$first, $second]);

        $one = $this->runCommand(RenderPagesCommand::class, ['--page' => [(string) $id], '--locale' => [$second]]);

        self::assertStringContainsString('1 draft(s) rendered again, 0 unchanged.', $one);

        $rest = $this->runCommand(RenderPagesCommand::class, ['--page' => [(string) $id]]);

        self::assertStringContainsString('1 draft(s) rendered again, 1 unchanged.', $rest, 'The empty row is not counted, the language done above is unchanged.');
    }

    public function testRenderingWhatIsOnlineAgainCountsTheLanguagesOnlineAndNoOtherRow(): void
    {
        [$id, $first, $second] = $this->pageWithTwoDrafts();
        $contents = new PropelPageContentRows();
        $this->writer()->publish((int) $this->page($id)->getId(), $first);
        $this->writer()->publish((int) $this->page($id)->getId(), $second);
        $contents->ensure($id, 'xx_XX');
        $contents->saveDraft($id, 'yy_YY', '{}', '<p>draft</p>', null, null, 1);
        $this->makePublishedStale($id, [$first, $second]);

        $one = $this->runCommand(RenderPublishedCommand::class, ['--page' => [(string) $id], '--locale' => [$second]]);

        self::assertStringContainsString('1 online version(s) rendered again, 0 unchanged.', $one);

        $rest = $this->runCommand(RenderPublishedCommand::class, ['--page' => [(string) $id]]);

        self::assertStringContainsString('1 online version(s) rendered again, 1 unchanged.', $rest, 'Neither the empty row nor the draft alone is online.');
    }

    /**
     * @return array{int, string, string}
     */
    private function pageWithTwoDrafts(): array
    {
        $first = $this->locale();
        $second = $this->otherLocale($first);
        $page = $this->createPage('Deux langues', published: false);
        $this->writer()->saveContent((int) $page->getId(), $second, Document::richText('<h2>Second</h2><p>Un texte.</p>'));

        return [(int) $page->getId(), $first, $second];
    }

    /**
     * @param list<string> $locales
     */
    private function makeDraftsStale(int $id, array $locales): void
    {
        foreach ($locales as $locale) {
            $this->getPropelConnection()->prepare('UPDATE cms_page_content SET draft_html = ? WHERE page_id = ? AND locale = ?')->execute(['<p>an older rendering</p>', $id, $locale]);
        }
    }

    /**
     * @param list<string> $locales
     */
    private function makePublishedStale(int $id, array $locales): void
    {
        foreach ($locales as $locale) {
            $this->getPropelConnection()->prepare('UPDATE cms_page_content SET published_html = ? WHERE page_id = ? AND locale = ?')->execute(['<p>an older rendering</p>', $id, $locale]);
        }
    }

    private function page(int $id): \TheliaCMS\Model\CmsPage
    {
        return \TheliaCMS\Model\CmsPageQuery::create()->findPk($id) ?? throw new \LogicException('No page '.$id);
    }

    /**
     * @param class-string<\Symfony\Component\Console\Command\Command> $command
     * @param array<string, mixed>                                     $arguments
     */
    private function runCommand(string $command, array $arguments): string
    {
        $tester = new CommandTester($this->getService($command));
        $tester->execute($arguments, ['capture_stderr_separately' => false]);

        return $tester->getDisplay();
    }

    private function otherLocale(string $locale): string
    {
        foreach ($this->getService(Languages::class)->active() as $language) {
            if ($language->locale !== $locale) {
                return $language->locale;
            }
        }

        self::fail('The shop of the tests has a second language.');
    }
}

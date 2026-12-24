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

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\ContentWriter;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Generation\GenerationHistory;
use OpenStudio\CmsBundle\Generation\GenerationTargets;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Settings\Admin\GeneratorSettingsHost;
use OpenStudio\CmsBundle\Tests\Contract\Admin\ContentScreenContract;
use Propel\Runtime\ActiveQuery\Criteria;
use Symfony\Component\DomCrawler\Crawler;
use Thelia\Core\Security\AccessManager;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Model\CmsPageContentQuery;
use TheliaCMS\Tests\Integration\Form\ReadsTheAdminLog;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * The content editor of a page on Thelia, in the layout of its back office: the contract of the screen (what it shows,
 * what each gesture writes, what is refused), and what is this host's own: the forms of the generator, which only
 * Thelia serves until step 7, the link of the old parameter that still names the language, and the editor of a
 * catalogue item, which this host keeps.
 */
final class ContentScreenContractTest extends AdminScreenTestCase
{
    use ContentScreenContract;
    use ReadsTheAdminLog;

    public function testTheScreenOffersTheFormsOfTheGeneratorWhereTheGenerationIsAvailable(): void
    {
        $id = $this->pageWriter()->saveDraft(null, $this->locale(), new PageDraft(title: 'Avec le générateur'));
        $this->pageWriter()->saveContent($id, $this->locale(), new Document([new Section('intro', 'cms:richtext', ['html' => '<h2>Intro</h2><p>Un texte.</p>'])]));
        $base = \sprintf('/admin/cms/pages/%d/content', $id);

        $screen = $this->screen($base.'?edit_locale='.$this->locale());

        foreach (['generate', 'revise', 'section'] as $route) {
            self::assertGreaterThan(0, $screen->filter(\sprintf('form[action^="%s/%s"]', $base, $route))->count(), 'A form posts to /content/'.$route.'.');
        }

        self::assertSame(1, $screen->filter('[data-testid="cms-content-brief"]')->count(), 'The brief.');
        self::assertSame(1, $screen->filter('[data-testid="cms-content-change"]')->count(), 'The change.');
        self::assertSame(1, $screen->filter('[data-testid="cms-content-generate"]')->count());
        self::assertGreaterThan(0, $screen->filter('[data-testid="cms-section-rewrite-intro"]')->count(), 'The rewrite of a section.');
    }

    public function testTheScreenOffersNoFormOfTheGeneratorWhenTheGenerationIsNotAvailable(): void
    {
        $this->ai->turnOff();
        $id = $this->pageWriter()->saveDraft(null, $this->locale(), new PageDraft(title: 'Sans le générateur'));
        $this->pageWriter()->saveContent($id, $this->locale(), new Document([new Section('intro', 'cms:richtext', ['html' => '<h2>Intro</h2><p>Un texte.</p>'])]));

        $screen = $this->screen(\sprintf('/admin/cms/pages/%d/content?edit_locale=%s', $id, $this->locale()));

        self::assertSame(1, $screen->filter('[data-testid="cms-section-edit-intro"]')->count(), 'Writing by hand stays.');
        self::assertSame(0, $screen->filter('[data-testid="cms-content-generate"]')->count());
    }

    public function testALinkOfTheOldParameterStillOpensTheLanguageItNames(): void
    {
        $other = LangQuery::create()->filterByLocale($this->locale(), Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($other);
        $id = $this->pageWriter()->saveDraft(null, $other->getLocale(), new PageDraft(title: 'Ancien lien'));
        $this->pageWriter()->saveContent($id, $other->getLocale(), Document::richText('<h2>Autre langue</h2>'));

        $screen = $this->screen(\sprintf('/admin/cms/pages/%d/content?edit_language_id=%d', $id, $other->getId()));

        self::assertSame($other->getLocale(), $screen->filter('[data-cms-content]')->attr('data-cms-picker-locale'), 'The screen opens in the language the old parameter names.');
        self::assertStringContainsString('edit_locale='.$other->getLocale(), (string) $screen->filter('[data-testid="cms-content-back"]')->attr('href'));
    }

    public function testTheEditorOfACatalogueItemIsStillServedByThisHost(): void
    {
        $factory = new FixtureFactory($this->getPropelConnection());
        $content = $factory->content($factory->folder(), ['title' => 'Notre méthode', 'locale' => $this->locale()]);
        $this->getService(ContentWriter::class)->saveContent($this->itemTarget(CatalogueItemType::Content, (int) $content->getId(), $this->locale()), new Document([
            new Section('intro', 'cms:richtext', ['html' => '<h2>Méthode</h2><p>Le texte.</p>']),
        ]));
        $url = \sprintf('/admin/cms/catalogue/content/%d/content?edit_locale=%s', $content->getId(), $this->locale());

        $screen = $this->screen($url);
        self::assertSame(1, $screen->filter('[data-testid="cms-section-edit-intro"]')->count());
        self::assertGreaterThan(0, $screen->filter('form[action^="/admin/cms/catalogue/content/'.$content->getId().'/content/generate"]')->count(), 'The generator of the item is served.');

        $form = $screen->filter('[data-testid="cms-section-duplicate-intro"]')->form();
        self::assertSame(302, $this->send('POST', $form->getUri(), $form->getPhpValues()));
        self::assertSame(2, $this->screen($url)->filter('[data-testid="cms-content-sections"] li[data-section]')->count());
        self::assertSame(404, $this->send('GET', '/admin/cms/catalogue/content/999999999/content'));
        self::assertSame(404, $this->send('GET', \sprintf('/admin/cms/catalogue/nothing/%d/content', $content->getId())));
    }

    /**
     * Every gesture of the editor of an item, one route each (the item routes are this host's own), with the rights of
     * the pages: the same changes as a page, the publication and its withdrawal.
     */
    public function testEveryGestureOfTheEditorOfAnItemDoesWhatItsRouteSays(): void
    {
        $factory = new FixtureFactory($this->getPropelConnection());
        $content = $factory->content($factory->folder(), ['title' => 'Notre méthode', 'locale' => $this->locale()]);
        $this->getService(ContentWriter::class)->saveContent($this->itemTarget(CatalogueItemType::Content, (int) $content->getId(), $this->locale()), new Document([
            new Section('intro', 'cms:richtext', ['html' => '<h2>Méthode</h2><p>Le texte.</p>']),
            new Section('faq', 'cms:richtext', ['html' => '<h2>Questions</h2><p>Combien ?</p>']),
        ]));
        $url = \sprintf('/admin/cms/catalogue/content/%d/content?edit_locale=%s', $content->getId(), $this->locale());
        $sections = fn (): array => array_map(static fn (Section $section): string => $section->id, Document::fromJson($this->itemRow($content)?->getDraftDocument())->sections ?? []);
        $post = function (string $testid) use ($url): int {
            $form = $this->screen($url)->filter(\sprintf('[data-testid="%s"]', $testid))->form();

            return $this->send('POST', $form->getUri(), $form->getPhpValues());
        };

        self::assertSame(302, $post('cms-section-move-up-faq'));
        self::assertSame(['faq', 'intro'], $sections(), 'The move route moves.');
        self::assertSame(302, $post('cms-section-duplicate-faq'));
        self::assertCount(3, $sections(), 'The duplicate route duplicates.');
        self::assertSame(302, $post('cms-content-undo'));
        self::assertSame(['faq', 'intro'], $sections(), 'The undo route undoes.');
        self::assertSame(302, $post('cms-content-redo'));
        self::assertCount(3, $sections(), 'The redo route plays again.');
        self::assertSame(302, $post('cms-section-remove-faq'));
        self::assertNotContains('faq', $sections(), 'The remove route removes.');
        self::assertSame(302, $post('cms-content-add-cms:richtext'));
        self::assertContains('richtext', $sections(), 'The add route adds.');
        $form = $this->screen($url)->filter('[data-testid="cms-section-edit-intro"] form[data-cms-section-form]')->form();
        $form['cms_section_intro[html]'] = '<h2>Méthode</h2><p>Corrigé.</p>';
        self::assertSame(302, $this->send('POST', $form->getUri(), $form->getPhpValues()));
        self::assertStringContainsString('Corrigé.', (string) $this->itemRow($content)?->getDraftHtml(), 'The update route updates.');
        self::assertNull($this->itemRow($content)?->getPublishedHtml());

        self::assertSame(302, $post('cms-content-publish'));
        self::assertStringContainsString('Corrigé.', (string) $this->itemRow($content)?->getPublishedHtml(), 'The publish route publishes.');

        // The withdrawal has no button on this screen (the edit screen of the item in the shop has its own): its route is posted to.
        $withdraw = fn (): int => $this->send('POST', \sprintf('/admin/cms/catalogue/content/%d/content/unpublish', $content->getId()), ['_token' => $this->tokenOfTheForm($this->screen($url), '/admin/cms/catalogue/content/'.$content->getId().'/content/duplicate')]);

        $this->logInAs($factory->restrictedAdmin([CmsResources::PAGE => [AccessManager::VIEW, AccessManager::UPDATE]]));
        self::assertSame(403, $withdraw(), 'Withdrawing takes the right to publish.');
        self::assertNotNull($this->itemRow($content)?->getPublishedHtml(), 'Nothing was withdrawn.');

        $this->logInAs($factory->admin());
        self::assertSame(302, $withdraw());
        self::assertNull($this->itemRow($content)?->getPublishedHtml(), 'The unpublish route withdraws.');
    }

    private function itemRow(\Thelia\Model\Content $content): ?\TheliaCMS\Model\CmsItemContent
    {
        \TheliaCMS\Model\Map\CmsItemContentTableMap::clearInstancePool();

        return \TheliaCMS\Model\CmsItemContentQuery::create()->filterByItemType(CatalogueItemType::Content->value)->filterByItemId($content->getId())->filterByLocale($this->locale())->findOne();
    }

    protected function openScreen(string $url): Crawler
    {
        return $this->screen($url);
    }

    protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int
    {
        return $this->send($method, $url, $parameters, [] === $server ? self::SAME_SITE : $server);
    }

    protected function lastScreen(): Crawler
    {
        return $this->client->getCrawler();
    }

    protected function followTheRedirect(): Crawler
    {
        return $this->client->followRedirect();
    }

    protected function lastLocation(): string
    {
        return (string) $this->client->getResponse()->headers->get('Location');
    }

    protected function signInAsViewerOfPages(): void
    {
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([CmsResources::PAGE => [AccessManager::VIEW]]));
    }

    protected function signInAsEditorOfPagesWithoutPublication(): void
    {
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([CmsResources::PAGE => [AccessManager::VIEW, AccessManager::UPDATE]]));
    }

    protected function signInAsEditorOfPagesWithPublicationButNotTheGenerator(): void
    {
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([
            CmsResources::PAGE => [AccessManager::VIEW, AccessManager::UPDATE],
            CmsResources::PAGE_PUBLISH => [AccessManager::VIEW, AccessManager::UPDATE],
        ]));
    }

    protected function startWithTheGeneratorServed(): void
    {
        // Thelia serves the routes of the generator whatever the state of the AI.
    }

    protected function startWithAGeneratorThatCannotWriteAPage(): void
    {
        $this->ai->turnOff();
    }

    protected function generationHistory(): GenerationHistory
    {
        return $this->getService(GenerationHistory::class);
    }

    protected function generatorSettingsHost(): GeneratorSettingsHost
    {
        return $this->getService(GeneratorSettingsHost::class);
    }

    protected function generationTargets(): GenerationTargets
    {
        return $this->getService(GenerationTargets::class);
    }

    protected function generationLedger(): GenerationLedger
    {
        return $this->getService(GenerationLedger::class);
    }

    protected function pageWriter(): CmsPageWriter
    {
        return $this->getService(CmsPageWriter::class);
    }

    protected function pageTypeWriter(): PageTypeWriter
    {
        return $this->getService(PageTypeWriter::class);
    }

    protected function adminPages(): CmsPageAdminRepository
    {
        return $this->getService(CmsPageAdminRepository::class);
    }

    protected function publishedHtml(int $pageId): ?string
    {
        return CmsPageContentQuery::create()->filterByPageId($pageId)->filterByLocale($this->locale())->findOne()?->getPublishedHtml();
    }

    protected function twoLocales(): array
    {
        $default = Lang::getDefaultLanguage()->getLocale();
        $other = LangQuery::create()->filterByLocale($default, Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($other);

        return [$default, $other->getLocale()];
    }
}

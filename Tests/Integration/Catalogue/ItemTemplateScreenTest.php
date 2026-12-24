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

namespace TheliaCMS\Tests\Integration\Catalogue;

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\ContentTarget;
use OpenStudio\CmsBundle\Content\Editing\ContentWriter;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageContentTargets;
use OpenStudio\CmsBundle\Page\PageTypeTargets;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Security\CmsResources;
use Propel\Runtime\ActiveQuery\Criteria;
use Symfony\Component\DomCrawler\Crawler;
use Thelia\Core\Security\AccessManager;
use Thelia\Model\Content;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Test\FixtureFactory;
use TheliaCMS\Catalogue\PropelItemTemplateRows;
use TheliaCMS\Model\CmsItemContent;
use TheliaCMS\Model\CmsItemContentQuery;
use TheliaCMS\Model\CmsPageContentQuery;
use TheliaCMS\Tests\Integration\Form\ReadsTheAdminLog;
use TheliaCMS\Tests\Integration\Security\AdminScreenTestCase;

/**
 * The page template of a catalogue item on its content screen: the ones it is offered, the one it follows, and its
 * draft started from the model.
 */
final class ItemTemplateScreenTest extends AdminScreenTestCase
{
    use ReadsTheAdminLog;

    private const string CHOICE = '[data-testid="cms-content-template-choice"]';
    private const string PICK = '[data-testid="cms-content-template-form"]';
    private const string START = '[data-testid="cms-content-model-form"]';

    public function testAnItemIsOfferedTheTemplatesThatApplyToItsType(): void
    {
        $content = $this->content();
        $this->template('sheet', ['content'], 'Fiche');
        $this->template('both', ['page', 'content', 'product']);
        $this->template('product-only', ['product']);
        $this->template('page-only', ['page']);
        // The default type is a bare code: "no template" says it.
        $this->types()->applyTo('default', PageTypeTargets::fromArray(['page', 'content']));

        $options = $this->screen($this->url($content))->filter(self::PICK.' option');

        self::assertSame(['', 'both', 'sheet'], $options->extract(['value']));
        self::assertSame('Fiche', trim($options->eq(2)->text()), 'Named in the language edited.');
    }

    public function testNothingIsAskedWhenNoTemplateAppliesToTheItem(): void
    {
        $this->template('page-only', ['page']);

        self::assertCount(0, $this->screen($this->url($this->content()))->filter(self::CHOICE));
    }

    public function testTheTemplatePickedIsNamedAndChangesNoSection(): void
    {
        $content = $this->contentWith([new Section('intro', 'cms:richtext', ['html' => '<h2>Avant</h2>'])]);
        $this->getService(ContentWriter::class)->publish($this->target($content));
        $this->template('sheet', ['content'], 'Fiche');
        $before = $this->row($content)?->toArray();

        $this->beginActivityLog();
        $this->pick($content, 'sheet');

        self::assertSame('sheet', $this->followed($content));
        self::assertStringContainsString('follows the page template "sheet"', implode("\n", array_column($this->activityLogged(), 'message')));
        $screen = $this->screen($this->url($content));
        self::assertCount(1, $screen->filter('[data-testid="cms-builder-flash-success"]'));
        $named = $screen->filter('[data-testid="cms-content-template"]');
        self::assertStringContainsString('Fiche', $named->text());
        self::assertStringContainsString('/admin/cms/settings/page-types/sheet', (string) $named->attr('href'));
        self::assertSame('sheet', $screen->filter(self::PICK)->form()->get('template')->getValue());

        $this->pick($content, '');

        self::assertNull($this->followed($content));
        self::assertCount(0, $this->screen($this->url($content))->filter('[data-testid="cms-content-template"]'));
        self::assertSame($before, $this->row($content)?->toArray(), 'The draft and what is online did not move.');
    }

    public function testATemplateThatNoLongerAppliesStaysOnTheItemThatFollowsIt(): void
    {
        [$holder, $other] = [$this->content(), $this->content()];
        $this->template('sheet', ['content']);
        $this->template('second', ['content']);
        $this->pick($holder, 'sheet');
        $this->types()->applyTo('sheet', PageTypeTargets::fromArray(['product']));

        self::assertSame(['', 'second', 'sheet'], $this->screen($this->url($holder))->filter(self::PICK.' option')->extract(['value']));
        $screen = $this->screen($this->url($other));
        self::assertSame(['', 'second'], $screen->filter(self::PICK.' option')->extract(['value']));

        self::assertSame(302, $this->send('POST', $this->url($other).'/template', ['_token' => $this->tokenOfTheScripts($screen), 'template' => 'sheet']));

        self::assertNull($this->followed($other), 'A template that is not offered is refused.');
        self::assertCount(1, $this->screen($this->url($other))->filter('[data-testid="cms-builder-flash-danger"]'));
    }

    public function testTheDraftStartsFromTheModelAndUndoBringsThePreviousOneBack(): void
    {
        $content = $this->contentWith([new Section('mine', 'cms:richtext', ['html' => '<h2>Le mien</h2>'])]);
        $this->template('sheet', ['content']);
        $this->modelOf('sheet', $this->locale(), ['method', 'questions']);
        $this->pick($content, 'sheet');

        $form = $this->screen($this->url($content))->filter(self::START);
        self::assertNotSame('', (string) $form->attr('data-cms-confirm'), 'A draft with sections is replaced after a confirmation.');
        self::assertSame(302, $this->submit($form));

        $row = $this->row($content);
        self::assertSame(['method', 'questions'], $this->sectionIds($row));
        self::assertSame('{"model":"claude"}', $row?->getDraftProvenance(), 'The mark of the model comes with its sections.');
        self::assertNull($row->getPublishedHtml(), 'Nothing goes online.');

        $screen = $this->screen($this->url($content));
        self::assertCount(1, $screen->filter('[data-testid="cms-content-previous-drafts"] form[data-cms-restore]'), 'The draft replaced is kept.');
        self::assertStringContainsString('content started from the model', (string) $screen->filter('[data-testid="cms-content-undo"] button')->attr('title'));

        self::assertSame(302, $this->submit($screen->filter('[data-testid="cms-content-undo"]')));

        self::assertSame(['mine'], $this->sectionIds($this->row($content)));
        self::assertNull($this->row($content)?->getDraftProvenance());
    }

    public function testABlankContentStartsFromTheModelWithNothingToConfirm(): void
    {
        $content = $this->content();
        $this->template('sheet', ['content']);
        $this->modelOf('sheet', $this->locale(), ['method']);
        $this->pick($content, 'sheet');

        $screen = $this->screen($this->url($content));
        self::assertNotNull($screen->filter(self::CHOICE)->attr('open'), 'Shown at once on a blank content.');
        self::assertNull($screen->filter(self::START)->attr('data-cms-confirm'));
        self::assertSame(302, $this->submit($screen->filter(self::START)));

        self::assertSame(['method'], $this->sectionIds($this->row($content)));
    }

    public function testADraftChangedElsewhereIsNotReplaced(): void
    {
        $content = $this->contentWith([new Section('mine', 'cms:richtext', ['html' => '<h2>Le mien</h2>'])]);
        $this->template('sheet', ['content']);
        $this->modelOf('sheet', $this->locale(), ['method']);
        $this->pick($content, 'sheet');
        $form = $this->screen($this->url($content))->filter(self::START);
        $this->save($content, [new Section('theirs', 'cms:richtext', ['html' => '<h2>Le leur</h2>'])]);

        self::assertSame(409, $this->submit($form));

        self::assertSame(['theirs'], $this->sectionIds($this->row($content)));
    }

    public function testALanguageTheModelDoesNotHoldOffersNoStart(): void
    {
        $content = $this->content();
        $this->template('sheet', ['content']);
        $this->pick($content, 'sheet');

        $screen = $this->screen($this->url($content));
        self::assertCount(0, $screen->filter(self::START));
        self::assertStringContainsString('has no model', $screen->filter('[data-testid="cms-content-model-missing"]')->text());

        $this->modelOf('sheet', $this->locale(), ['method']);
        $other = LangQuery::create()->filterByActive(true)->filterById(Lang::getDefaultLanguage()->getId(), Criteria::NOT_EQUAL)->findOne();
        self::assertNotNull($other);
        $query = '?edit_language_id='.$other->getId();
        $screen = $this->screen($this->url($content).$query);

        self::assertCount(0, $screen->filter(self::START));
        self::assertStringContainsString('in this language', $screen->filter('[data-testid="cms-content-model-missing"]')->text());
        self::assertSame(302, $this->send('POST', $this->url($content).'/model'.$query, ['_token' => $this->tokenOfTheScripts($screen)]));
        self::assertNull(CmsItemContentQuery::create()->filterByItemType('content')->filterByItemId($content->getId())->filterByLocale($other->getLocale())->findOne());
        self::assertCount(1, $this->screen($this->url($content).$query)->filter('[data-testid="cms-builder-flash-danger"]'));
    }

    public function testWhoMayOnlyReadTheContentPicksNothingAndStartsNothing(): void
    {
        $content = $this->content();
        $this->template('sheet', ['content']);
        $this->modelOf('sheet', $this->locale(), ['method']);
        (new PropelItemTemplateRows())->assign('content', (int) $content->getId(), 'sheet');
        $this->logInAs((new FixtureFactory($this->getPropelConnection()))->restrictedAdmin([
            CmsResources::PAGE => [AccessManager::VIEW],
        ]));

        $screen = $this->screen($this->url($content));
        self::assertCount(0, $screen->filter(self::CHOICE));
        self::assertCount(1, $screen->filter('[data-testid="cms-content-template"]'), 'The template is still named.');
        $token = $this->tokenOfTheScripts($screen);

        self::assertSame(403, $this->send('POST', $this->url($content).'/template', ['_token' => $token, 'template' => '']));
        self::assertSame(403, $this->send('POST', $this->url($content).'/model', ['_token' => $token]));

        self::assertSame('sheet', $this->followed($content));
        self::assertNull($this->row($content));
    }

    public function testTheScreenSaysTheGeneratorReadsTheBriefOfTheTemplate(): void
    {
        $content = $this->content();
        $this->template('sheet', ['content']);
        $this->types()->describe('sheet', $this->locale(), 'Fiche', null, new Brief('Une fiche technique.'));
        self::assertCount(0, $this->screen($this->url($content))->filter('[data-testid="cms-content-type-brief"]'));

        $this->pick($content, 'sheet');

        self::assertStringContainsString('the brief of the template Fiche first', $this->screen($this->url($content))->filter('[data-testid="cms-content-type-brief"]')->text());
    }

    /** @param list<string> $kinds */
    private function template(string $code, array $kinds, ?string $title = null): void
    {
        $this->types()->add($code);
        $this->types()->applyTo($code, PageTypeTargets::fromArray($kinds));

        if (null !== $title) {
            $this->types()->describe($code, $this->locale(), $title, null, null);
        }
    }

    /** @param list<string> $sectionIds */
    private function modelOf(string $code, string $locale, array $sectionIds): void
    {
        $id = $this->getService(CmsPageWriter::class)->createModel($code, $locale, 'Modèle');
        $this->client->request('GET', '/admin/cms/pages');
        $this->getService(ContentWriter::class)->saveContent(
            $this->getService(PageContentTargets::class)->forPage($id, $locale),
            new Document(array_map(static fn (string $section): Section => new Section($section, 'cms:richtext', ['html' => '<h2>'.$section.'</h2>']), $sectionIds)),
            '{"model":"claude"}',
        );
        self::assertSame('{"model":"claude"}', CmsPageContentQuery::create()->filterByPageId($id)->findOne()?->getDraftProvenance());
    }

    private function pick(Content $content, string $code): void
    {
        $form = $this->screen($this->url($content))->filter(self::PICK)->form();
        $form['template'] = $code;
        self::assertSame(302, $this->send('POST', $form->getUri(), $form->getPhpValues()));
    }

    private function submit(Crawler $form): int
    {
        return $this->send('POST', $form->form()->getUri(), $form->form()->getPhpValues());
    }

    private function followed(Content $content): ?string
    {
        return (new PropelItemTemplateRows())->pageTypeOf('content', (int) $content->getId());
    }

    private function types(): PageTypeWriter
    {
        return $this->getService(PageTypeWriter::class);
    }

    private function content(): Content
    {
        $factory = new FixtureFactory($this->getPropelConnection());

        return $factory->content($factory->folder(), ['title' => 'Notre méthode', 'locale' => $this->locale()]);
    }

    /** @param list<Section> $sections */
    private function contentWith(array $sections): Content
    {
        $content = $this->content();
        $this->save($content, $sections);

        return $content;
    }

    /** @param list<Section> $sections */
    private function save(Content $content, array $sections): void
    {
        // A section rendered before any screen leaves the `app` global of Twig without a request.
        $this->client->request('GET', '/admin/cms/pages');
        $this->getService(ContentWriter::class)->saveContent($this->target($content), new Document($sections));
    }

    private function target(Content $content): ContentTarget
    {
        return $this->itemTarget(CatalogueItemType::Content, (int) $content->getId(), $this->locale());
    }

    private function url(Content $content): string
    {
        return \sprintf('/admin/cms/catalogue/content/%d/content', $content->getId());
    }

    private function row(Content $content): ?CmsItemContent
    {
        return CmsItemContentQuery::create()->filterByItemType('content')->filterByItemId($content->getId())->filterByLocale($this->locale())->findOne();
    }

    /** @return list<string> */
    private function sectionIds(?CmsItemContent $row): array
    {
        return array_map(static fn (Section $section): string => $section->id, Document::fromJson($row?->getDraftDocument())->sections ?? []);
    }
}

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
use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Generation\GenerationTarget;
use OpenStudio\CmsBundle\Generation\GenerationTargets;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Page\Storage\NewPage;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Page\PropelPageRows;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Integration\Page\SavedDraft;

/**
 * What a generation is handed for a page: read from the table by the id of the page, in the language asked for and
 * in none other.
 */
final class GenerationTargetsTest extends CmsIntegrationTestCase
{
    private const string OTHER = 'xx_XX';

    public function testTheTargetOfAPageCarriesItsTextsInTheLanguageAskedFor(): void
    {
        $page = $this->createPage('  Nos services  ', published: false);
        $this->texts((int) $page->getId(), new StoredPageTexts($this->locale(), '  Nos services  ', null, null, '<p>Du <strong>conseil</strong>.</p>'));
        $this->texts((int) $page->getId(), new StoredPageTexts(self::OTHER, 'Our services', null, null, '<p>Advice.</p>'));

        $target = $this->targets()->forPage((int) $page->getId(), $this->locale());

        self::assertSame(GenerationTarget::TYPE_PAGE, $target->type);
        self::assertSame((int) $page->getId(), $target->id);
        self::assertSame('Nos services', $target->title);
        self::assertSame('Du conseil.', $target->summary);
        self::assertSame('default', $target->pageType);
        self::assertSame($this->locale(), $target->locale);

        $other = $this->targets()->forPage((int) $page->getId(), self::OTHER);

        self::assertSame('Our services', $other->title);
        self::assertSame('Advice.', $other->summary);
        self::assertSame(self::OTHER, $other->locale);
    }

    public function testALanguageTheTitleIsNotWrittenInReadsEmptyWithNoFallback(): void
    {
        $page = $this->createPage('Nos services', published: false);
        $this->texts((int) $page->getId(), new StoredPageTexts($this->locale(), 'Nos services', null, null, '<p>Du conseil.</p>'));

        $target = $this->targets()->forPage((int) $page->getId(), 'yy_YY');

        self::assertSame('', $target->title);
        self::assertNull($target->summary);
    }

    public function testAnEmptySummaryIsNone(): void
    {
        $page = $this->createPage('Nos services', published: false);
        $this->texts((int) $page->getId(), new StoredPageTexts($this->locale(), 'Nos services', null, null, '<p> </p>'));

        self::assertNull($this->targets()->forPage((int) $page->getId(), $this->locale())->summary);
    }

    public function testFourByteCharactersOfTheTitleComeBackAsWritten(): void
    {
        $page = $this->createPage('Fête', published: false);
        $this->texts((int) $page->getId(), new StoredPageTexts($this->locale(), "Fête \u{1F600}"));

        self::assertSame("Fête \u{1F600}", $this->targets()->forPage((int) $page->getId(), $this->locale())->title);
    }

    public function testAPageThatDoesNotExistHasNoTarget(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->targets()->forPage(2_000_000_000, $this->locale());
    }

    public function testThePageIsTheOneOfTheIdNotAnotherOne(): void
    {
        $first = $this->createPage('Première', published: false);
        $second = $this->createPage('Seconde', published: false);

        self::assertSame('Première', $this->targets()->forPage((int) $first->getId(), $this->locale())->title);
        self::assertSame('Seconde', $this->targets()->forPage((int) $second->getId(), $this->locale())->title);
    }

    public function testThePageFollowsTheDraftOfTheModelOfItsTypeInTheLanguage(): void
    {
        $this->getService(PageTypeWriter::class)->add('target-model');
        $model = SavedDraft::model($this->writer(), 'target-model', $this->locale(), 'Modèle');
        $this->writer()->saveContent((int) $model->getId(), $this->locale(), Document::richText('<h2>Le modèle</h2>'));
        $this->writer()->saveContent((int) $model->getId(), self::OTHER, Document::richText('<h2>The model</h2>'));
        $page = $this->pageOfType('target-model');

        $here = $this->targets()->forPage((int) $page->getId(), $this->locale())->modelDocument;
        $there = $this->targets()->forPage((int) $page->getId(), self::OTHER)->modelDocument;

        self::assertInstanceOf(Document::class, $here);
        self::assertStringContainsString('Le modèle', $here->toJson());
        self::assertInstanceOf(Document::class, $there);
        self::assertStringContainsString('The model', $there->toJson());
        self::assertNull($this->targets()->forPage((int) $page->getId(), 'yy_YY')->modelDocument, 'A language the model holds nothing in.');
    }

    public function testTheModelItselfAndAnEmptyModelFollowNothing(): void
    {
        $this->getService(PageTypeWriter::class)->add('target-empty');
        $model = SavedDraft::model($this->writer(), 'target-empty', $this->locale(), 'Modèle');
        $page = $this->pageOfType('target-empty');

        self::assertNull($this->targets()->forPage((int) $page->getId(), $this->locale())->modelDocument, 'A model that holds no document.');

        $this->writer()->saveContent((int) $model->getId(), $this->locale(), Document::richText('<h2>Le modèle</h2>'));

        self::assertNull($this->targets()->forPage((int) $model->getId(), $this->locale())->modelDocument, 'The model follows no model.');
        self::assertNotNull($this->targets()->forPage((int) $page->getId(), $this->locale())->modelDocument);
    }

    public function testAModelInTheBinIsNotFollowed(): void
    {
        $this->getService(PageTypeWriter::class)->add('target-binned');
        $model = SavedDraft::model($this->writer(), 'target-binned', $this->locale(), 'Modèle');
        $this->writer()->saveContent((int) $model->getId(), $this->locale(), Document::richText('<h2>Le modèle</h2>'));
        $page = $this->pageOfType('target-binned');
        (new PropelPageRows())->moveToBin([(int) $model->getId()], null);

        self::assertNull($this->targets()->forPage((int) $page->getId(), $this->locale())->modelDocument);
    }

    public function testThePageOfATypeCarriesItsFieldsAndItsBrief(): void
    {
        $writer = $this->getService(PageTypeWriter::class);
        $writer->add('target-fields');
        $writer->describe('target-fields', $this->locale(), 'Recette', null, new Brief('Une recette de saison.'));
        $writer->saveField('target-fields', null, $this->locale(), ['code' => 'servings', 'kind' => 'integer', 'label' => 'Personnes']);
        $page = $this->pageOfType('target-fields');
        $this->writer()->saveFields((int) $page->getId(), $this->locale(), ['servings' => 4]);

        $target = $this->targets()->forPage((int) $page->getId(), $this->locale());

        self::assertSame(['servings' => 4], $target->fieldValues);
        self::assertSame('Recette', $target->typeTitle());
        self::assertSame('Une recette de saison.', $target->typeBrief()?->text);
        self::assertSame('target-fields', $target->pageType);
    }

    public function testTheTranslatedFieldsAreReadInTheLanguageAsked(): void
    {
        $writer = $this->getService(PageTypeWriter::class);
        $writer->add('target-translated');
        $writer->saveField('target-translated', null, $this->locale(), ['code' => 'tip', 'kind' => 'text', 'label' => 'Astuce', 'translated' => true]);
        $page = $this->pageOfType('target-translated');
        $this->writer()->saveFields((int) $page->getId(), $this->locale(), ['tip' => 'Servir tiède.']);

        self::assertSame('Servir tiède.', $this->targets()->forPage((int) $page->getId(), $this->locale())->fieldValues['tip'] ?? null);
        self::assertNull($this->targets()->forPage((int) $page->getId(), self::OTHER)->fieldValues['tip'] ?? null, 'The value of another language is not read.');
    }

    public function testAnEmptyDocumentOfTheModelIsNotFollowed(): void
    {
        $this->getService(PageTypeWriter::class)->add('target-blank');
        $model = SavedDraft::model($this->writer(), 'target-blank', $this->locale(), 'Modèle');
        $this->writer()->saveContent((int) $model->getId(), $this->locale(), new Document([]));
        $page = $this->pageOfType('target-blank');

        self::assertNull($this->targets()->forPage((int) $page->getId(), $this->locale())->modelDocument);
    }

    public function testAContentOfAKindFollowsNoModel(): void
    {
        $this->getService(PageTypeWriter::class)->add('target-kind');
        $model = SavedDraft::model($this->writer(), 'target-kind', $this->locale(), 'Modèle');
        $this->writer()->saveContent((int) $model->getId(), $this->locale(), Document::richText('<h2>Le modèle</h2>'));
        $content = (new PropelPageRows())->create(new NewPage(pageType: 'target-kind', model: 2, contentKind: 'target-kind'));

        self::assertNull($this->targets()->forPage($content, $this->locale())->modelDocument);
    }

    private function pageOfType(string $type): CmsPage
    {
        $page = $this->createPage('Une page', published: false);
        $page->setPageType($type);
        SavedDraft::of($this->writer(), $page, $this->locale(), new PageDraft(title: 'Une page'));

        return $page;
    }

    private function texts(int $pageId, StoredPageTexts $texts): void
    {
        (new PropelPageRows())->writeTexts($pageId, $texts, null);
    }

    private function targets(): GenerationTargets
    {
        return $this->getService(GenerationTargets::class);
    }
}

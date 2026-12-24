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

use OpenStudio\CmsBundle\Catalogue\CatalogueItem;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Catalogue\ItemFields;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\GenerationTarget;
use OpenStudio\CmsBundle\Generation\GenerationTargets;
use OpenStudio\CmsBundle\Generation\PromptBuilder;
use OpenStudio\CmsBundle\Page\Field\FieldDefinition;
use OpenStudio\CmsBundle\Page\PageTypeTargets;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use TheliaCMS\Catalogue\PropelItemTemplateRows;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Integration\Page\SavedDraft;

/**
 * What the generator is told of the page template a catalogue item follows: its brief, its writing instructions and
 * the sections of its model, in the words of an item. A page is told of its type as before, to the byte.
 */
final class ItemTemplateGenerationTest extends CmsIntegrationTestCase
{
    private const string TYPE = 'item-sheet';
    private const int ITEM = 900101;

    protected function setUp(): void
    {
        parent::setUp();

        $types = $this->getService(PageTypeWriter::class);
        $types->add(self::TYPE);
        $types->describe(self::TYPE, $this->locale(), 'Fiche', null, new Brief('Une fiche technique.', 'posé', 'artisans'), instructions: 'Deux sections au plus.');
        $types->saveField(self::TYPE, null, $this->locale(), ['code' => 'weight', 'kind' => 'integer', 'label' => 'Poids']);
        $types->applyTo(self::TYPE, PageTypeTargets::fromArray(['page', 'product']));
        $model = SavedDraft::model($this->writer(), self::TYPE, $this->locale(), 'Modèle');
        $this->writer()->saveContent((int) $model->getId(), $this->locale(), new Document([new Section('usage', 'cms:richtext', ['html' => '<h2>Usage</h2>'])]));
    }

    public function testABriefOnAnItemFollowsItsTemplate(): void
    {
        $this->follow();

        $message = $this->message($this->brief());

        self::assertStringContainsString(<<<'TEXT'
            # The template this product follows: Fiche

            Every document of this template is written from this brief, before the brief of this product itself:

            Une fiche technique.

            Rules for every document of this template, read as a skill: follow them in everything you write for this product, and where a brief says otherwise, these rules win.

            Deux sections au plus.

            The model of the template, the demo its documents start from. Follow its structure
            TEXT, $message);
        self::assertStringContainsString('"id":"usage"', str_replace(' ', '', $message), 'The sections of the model are given.');
        self::assertStringContainsString('Tone asked for: posé', $message);
        self::assertStringContainsString('Audience: artisans', $message);
        self::assertStringContainsString('# The product this document is shown on', $message, 'The item is still described.');
        self::assertStringContainsString('The template carries these fields, shown apart from the document of this product.', $message);
        self::assertStringContainsString('- `weight`: Poids', $message);
        self::assertStringNotContainsString('Pages of this type', $message);
    }

    public function testTheFieldsAreAskedAsForAPageWithTheValuesOfTheDraft(): void
    {
        $this->getService(PageTypeWriter::class)->saveField(self::TYPE, null, $this->locale(), ['code' => 'tip', 'kind' => 'text', 'label' => 'Conseil', 'translated' => true]);
        $this->follow();
        $this->getService(ItemFields::class)->saveDraft(CatalogueItemType::Product, self::ITEM, $this->locale(), ['weight' => 12]);
        $target = $this->targets()->forItem($this->item());
        $draft = Document::richText('<h2>Avant</h2>');
        $codes = static fn (GenerationRequest $request): array => array_map(static fn (FieldDefinition $field): string => $field->code, $request->fieldsAsked()->fields);

        self::assertSame(['weight' => 12, 'tip' => null], $target->fieldValues);
        self::assertSame(['weight', 'tip'], $codes(GenerationRequest::fromBrief($target, $this->locale(), new Brief('Présente.'))));
        self::assertSame(['weight', 'tip'], $codes(GenerationRequest::revision($target, $this->locale(), $draft, new Brief('Plus court.'))));
        self::assertSame(['tip'], $codes(GenerationRequest::translation($target, $this->locale(), $draft, 'xx_XX')));
        self::assertSame([], $codes(GenerationRequest::section($target, $this->locale(), $draft, $draft->sections[0]->id, new Brief('Plus court.'))));
        self::assertMatchesRegularExpression('/`weight`: Poids.*12/', $this->message($this->brief()));
    }

    public function testAChangeFollowsTheRulesWithoutTheModel(): void
    {
        $this->follow();
        $target = $this->targets()->forItem($this->item());

        $message = $this->message(GenerationRequest::revision($target, $this->locale(), Document::richText('<h2>Avant</h2>'), new Brief('Plus court.')));

        self::assertStringContainsString('Deux sections au plus.', $message);
        self::assertStringNotContainsString('The model of the template', $message);
    }

    public function testAnItemWithoutATemplateIsAskedForAsBefore(): void
    {
        self::assertSame($this->plainMessage(), $this->message($this->brief()));
    }

    public function testATemplateTheSiteNoLongerHasIsNotFollowed(): void
    {
        (new PropelItemTemplateRows())->assign('product', self::ITEM, 'gone');

        self::assertNull($this->targets()->forItem($this->item())->typeDetails);
        self::assertSame($this->plainMessage(), $this->message($this->brief()));
    }

    public function testTheModelIsReadInTheLanguageOfTheItem(): void
    {
        $this->follow();
        $item = $this->item('xx_XX');

        $target = $this->targets()->forItem($item);

        self::assertNotNull($this->targets()->forItem($this->item())->modelDocument);
        self::assertNull($target->modelDocument, 'The model holds nothing in this language.');
        self::assertSame('Une fiche technique.', $target->typeBrief()?->text);
    }

    public function testAPageIsStillToldOfItsTypeInTheSameWords(): void
    {
        $page = $this->createPage('Vernis', published: false);
        $page->setPageType(self::TYPE)->save();

        $message = $this->message(GenerationRequest::fromBrief($this->targets()->forPage((int) $page->getId(), $this->locale()), $this->locale(), new Brief('Présente le vernis.')));

        self::assertStringContainsString(<<<'TEXT'
            # The type of the page: Fiche

            Every page of this type is written from this brief, before the brief of the page itself:

            Une fiche technique.

            Rules for every page of this type, read as a skill: follow them in everything you write for this page, and where a brief says otherwise, these rules win.

            Deux sections au plus.

            The model of the type, the demo every page of it starts from. Follow its structure — the kinds of sections and their order — and write everything in it again for this page: its texts, images and references are examples, not content of this page.

            ```json
            TEXT, $message);
        self::assertStringContainsString('- `weight`: Poids', $message);
    }

    private function follow(): void
    {
        (new PropelItemTemplateRows())->assign('product', self::ITEM, self::TYPE);
    }

    private function item(?string $locale = null): CatalogueItem
    {
        return new CatalogueItem(CatalogueItemType::Product, self::ITEM, $locale ?? $this->locale(), 'Vernis mat', null, null, null, null);
    }

    private function brief(): GenerationRequest
    {
        return GenerationRequest::fromBrief($this->targets()->forItem($this->item()), $this->locale(), new Brief('Présente le vernis.'));
    }

    private function plainMessage(): string
    {
        return $this->message(GenerationRequest::fromBrief(GenerationTarget::item($this->item()), $this->locale(), new Brief('Présente le vernis.')));
    }

    private function message(GenerationRequest $request): string
    {
        return $this->getService(PromptBuilder::class)->userMessage($request);
    }

    private function targets(): GenerationTargets
    {
        return $this->getService(GenerationTargets::class);
    }
}

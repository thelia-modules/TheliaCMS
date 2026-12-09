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
use OpenStudio\CmsBundle\Content\DocumentSchema;
use OpenStudio\CmsBundle\Content\DocumentValidator;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayResponse;
use OpenStudio\CmsBundle\Generation\Ai\GatewayFailures;
use OpenStudio\CmsBundle\Generation\Ai\GeneratorToolDefinitions;
use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Generation\DocumentChecker;
use OpenStudio\CmsBundle\Generation\GenerationLog;
use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\GenerationTargets;
use OpenStudio\CmsBundle\Generation\GeneratorSettings;
use OpenStudio\CmsBundle\Generation\PageGenerator;
use OpenStudio\CmsBundle\Generation\PromptBuilder;
use OpenStudio\CmsBundle\Generation\Tool\GeneratorTools;
use OpenStudio\CmsBundle\Generation\Tool\MakeComponentTool;
use OpenStudio\CmsBundle\Generation\Tool\ReadUrlTool;
use OpenStudio\CmsBundle\Generation\TranslationGraft;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Tests\Support\ScriptedGateway;
use Psr\Log\NullLogger;
use Symfony\Contracts\Translation\TranslatorInterface;
use TheliaCMS\Generation\Ai\TheliaCallCosts;
use TheliaCMS\Generation\Tool\TheliaPublicWebClient;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\Tests\Integration\Page\SavedDraft;

/**
 * The generator for a page whose type is a template: it reads the brief of
 * the type, follows its model, and writes the fields of the page in the
 * envelope, corrected like the document when they are wrong.
 */
final class TypedPageGenerationTest extends CmsIntegrationTestCase
{
    private ScriptedGateway $api;

    protected function setUp(): void
    {
        parent::setUp();

        $this->api = new ScriptedGateway();

        $writer = $this->getService(PageTypeWriter::class);
        $writer->add('recipe-generated');
        $writer->describe('recipe-generated', $this->locale(), 'Recette', null, new Brief('Une recette de saison, pas à pas.', audience: 'des cuisiniers pressés'));
        $writer->saveField('recipe-generated', null, $this->locale(), ['code' => 'servings', 'kind' => 'integer', 'label' => 'Personnes', 'required' => true, 'min' => 1]);
        $writer->saveField('recipe-generated', null, $this->locale(), ['code' => 'tip', 'kind' => 'text', 'label' => 'Astuce', 'translated' => true]);
    }

    public function testABriefFollowsTheModelAndWritesTheFields(): void
    {
        $model = SavedDraft::model($this->writer(), 'recipe-generated', $this->locale(), 'Recette (modèle)');
        $this->writer()->saveContent((int) $model->getId(), $this->locale(), Document::richText('<h1>Recette</h1><p>Le modèle de la recette.</p>'));
        $page = $this->givenARecipe('Tarte aux pommes');

        $this->api->answer(self::answer(['servings' => 6, 'tip' => 'Servir tiède.']));

        $result = $this->generator()->generate(GenerationRequest::fromBrief($this->targets()->forPage((int) $page->getId(), $this->locale()), $this->locale(), new Brief('La tarte de grand-mère.')));

        self::assertSame(['servings' => 6, 'tip' => 'Servir tiède.'], $result->fields);

        $message = $this->api->requests[0]->messages[0]->content;
        self::assertStringContainsString('# The type of the page: Recette', $message);
        self::assertStringContainsString('Une recette de saison, pas à pas.', $message);
        self::assertStringContainsString('Audience: des cuisiniers pressés', $message, 'The audience of the type stands when the page names none.');
        self::assertStringContainsString('Le modèle de la recette', $message, 'The model of the type is followed.');
        self::assertStringContainsString('- `tip`: Astuce (one line of plain text)', $message);
    }

    public function testTheInstructionsOfTheTypeAreReadAsRulesAfterItsBrief(): void
    {
        $this->getService(PageTypeWriter::class)->describe('recipe-generated', $this->locale(), 'Recette', null, new Brief('Une recette de saison, pas à pas.'), instructions: "- 300 mots au plus.\n- Mentionner les allergènes.");
        $page = $this->givenARecipe('Tarte aux pommes');

        $this->api->answer(self::answer(['servings' => 6]));

        $this->generator()->generate(GenerationRequest::fromBrief($this->targets()->forPage((int) $page->getId(), $this->locale()), $this->locale(), new Brief('La tarte de grand-mère.')));

        $message = $this->api->requests[0]->messages[0]->content;
        self::assertStringContainsString("Rules for every page of this type, read as a skill: follow them in everything you write for this page, and where a brief says otherwise, these rules win.\n\n- 300 mots au plus.\n- Mentionner les allergènes.", $message);
        self::assertGreaterThan(strpos($message, 'Une recette de saison, pas à pas.'), strpos($message, 'Rules for every page of this type'), 'The rules come after what the pages are about.');
    }

    public function testATypeWithoutInstructionsAddsNoRules(): void
    {
        $page = $this->givenARecipe('Tarte aux pommes');

        $this->api->answer(self::answer(['servings' => 6]));

        $this->generator()->generate(GenerationRequest::fromBrief($this->targets()->forPage((int) $page->getId(), $this->locale()), $this->locale(), new Brief('La tarte de grand-mère.')));

        self::assertStringNotContainsString('Rules for every page of this type', $this->api->requests[0]->messages[0]->content);
    }

    public function testWrongFieldsGoBackToTheModelWithTheDocument(): void
    {
        $page = $this->givenARecipe('Tarte aux pommes');

        $this->api
            ->answer(self::answer(['servings' => 'six']))
            ->answer(self::answer(['servings' => 6]));

        $result = $this->generator()->generate(GenerationRequest::fromBrief($this->targets()->forPage((int) $page->getId(), $this->locale()), $this->locale(), new Brief('La tarte de grand-mère.')));

        self::assertSame(['servings' => 6], $result->fields);
        self::assertCount(2, $this->api->requests);
        self::assertStringContainsString('Field Personnes: The value is not a whole number.', $this->api->requests[1]->messages[2]->content);
    }

    public function testARequiredFieldTheAnswerLeavesEmptyIsAskedAgain(): void
    {
        $page = $this->givenARecipe('Tarte aux pommes');

        $this->api
            ->answer(self::answer(['tip' => 'Servir tiède.']))
            ->answer(self::answer(['servings' => 4]));

        $this->generator()->generate(GenerationRequest::fromBrief($this->targets()->forPage((int) $page->getId(), $this->locale()), $this->locale(), new Brief('La tarte de grand-mère.')));

        self::assertStringContainsString('The field `servings` is required.', $this->api->requests[1]->messages[2]->content);
    }

    public function testOneSectionWrittenAgainAsksForNoField(): void
    {
        $page = $this->givenARecipe('Tarte aux pommes');
        $current = Document::richText('<h1>Tarte</h1>');

        $this->api->answer(ScriptedGateway::response(json_encode(['id' => $current->sections[0]->id, 'component' => 'cms:richtext', 'props' => json_encode(['html' => '<h2>Tarte</h2><p>Encore.</p>'], \JSON_THROW_ON_ERROR)], \JSON_THROW_ON_ERROR)));

        $result = $this->generator()->generate(GenerationRequest::section($this->targets()->forPage((int) $page->getId(), $this->locale()), $this->locale(), $current, $current->sections[0]->id, new Brief('Plus long.')));

        self::assertNull($result->fields);
        self::assertSame(['id', 'component', 'props'], $this->api->requests[0]->schema?->jsonSchema['required'], 'A section alone is asked for: no envelope, so no `fields` either.');
    }

    private function givenARecipe(string $title): CmsPage
    {
        $page = $this->createPage($title, published: false);
        $page->setPageType('recipe-generated');
        SavedDraft::of($this->writer(), $page, $this->locale(), new PageDraft(title: $title));

        return $page;
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private static function answer(array $fields): GatewayResponse
    {
        return ScriptedGateway::response(json_encode([
            'version' => 1,
            'sections' => [['id' => 'recipe', 'component' => 'cms:richtext', 'props' => json_encode(['html' => '<h2>Tarte aux pommes</h2><p>Une tarte.</p>'], \JSON_THROW_ON_ERROR)]],
            'fields' => json_encode($fields, \JSON_THROW_ON_ERROR),
        ], \JSON_THROW_ON_ERROR));
    }

    private function targets(): GenerationTargets
    {
        return $this->getService(GenerationTargets::class);
    }

    private function generator(): PageGenerator
    {
        return new PageGenerator(
            $this->api,
            $this->getService(GeneratorSettings::class),
            $this->getService(PromptBuilder::class),
            $this->getService(GeneratorTools::class),
            $this->getService(GeneratorToolDefinitions::class),
            new ReadUrlTool(new TheliaPublicWebClient()),
            $this->getService(MakeComponentTool::class),
            $this->getService(DocumentSchema::class),
            $this->getService(DocumentValidator::class),
            $this->getService(GenerationLog::class),
            new NullLogger(),
            new GatewayFailures($this->getService(TranslatorInterface::class), new TheliaCallCosts(), new \TheliaCMS\Generation\TheliaAiSettingsWording()),
            $this->getService(TranslationGraft::class),
            $this->getService(DocumentChecker::class),
            $this->getService(\OpenStudio\CmsBundle\Generation\EditorValues::class),
        );
    }
}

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

use OpenStudio\CmsBundle\Content\DocumentSchema;
use OpenStudio\CmsBundle\Content\DocumentValidator;
use OpenStudio\CmsBundle\Generation\Ai\GatewayFailures;
use OpenStudio\CmsBundle\Generation\Ai\GeneratorToolDefinitions;
use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Generation\DocumentChecker;
use OpenStudio\CmsBundle\Generation\EditorValues;
use OpenStudio\CmsBundle\Generation\GenerationLog;
use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\GenerationResult;
use OpenStudio\CmsBundle\Generation\GenerationTargets;
use OpenStudio\CmsBundle\Generation\GeneratorSettings;
use OpenStudio\CmsBundle\Generation\PageGenerator;
use OpenStudio\CmsBundle\Generation\PromptBuilder;
use OpenStudio\CmsBundle\Generation\Tool\GeneratorTools;
use OpenStudio\CmsBundle\Generation\Tool\MakeComponentTool;
use OpenStudio\CmsBundle\Generation\Tool\ReadUrlTool;
use OpenStudio\CmsBundle\Generation\TranslationGraft;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Tests\Contract\Generation\PageGenerationContract;
use OpenStudio\CmsBundle\Tests\Support\ScriptedGateway;
use Psr\Log\NullLogger;
use Symfony\Contracts\Translation\TranslatorInterface;
use TheliaCMS\Generation\Ai\TheliaCallCosts;
use TheliaCMS\Generation\TheliaAiSettingsWording;
use TheliaCMS\Generation\Tool\TheliaPublicWebClient;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The generator of pages of a typed page, on Thelia: the contract of the core, with the generator mounted by hand on
 * the adapters of Thelia and a scripted gateway (`TypedPageGenerationTest` keeps the cases that go further). A new
 * test rather than `use` in the source test: its two cases bear the names of the contract's, and a method of the class
 * would silently replace the one of the trait.
 */
final class PageGenerationContractTest extends CmsIntegrationTestCase
{
    use PageGenerationContract;

    private ScriptedGateway $api;

    protected function pageTypeWriter(): PageTypeWriter
    {
        return $this->getService(PageTypeWriter::class);
    }

    protected function pageWriter(): CmsPageWriter
    {
        return $this->writer();
    }

    protected function startTheGenerator(): void
    {
        $this->api = new ScriptedGateway();
    }

    protected function scriptTheModelToAnswer(string $text): void
    {
        $this->api->answer(ScriptedGateway::response($text));
    }

    protected function generateThePage(int $pageId, Brief $brief): GenerationResult
    {
        $target = $this->getService(GenerationTargets::class)->forPage($pageId, $this->locale());

        return $this->generator()->generate(GenerationRequest::fromBrief($target, $this->locale(), $brief));
    }

    protected function firstMessageSentToTheModel(): string
    {
        return $this->api->requests[0]->messages[0]->content;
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
            new GatewayFailures($this->getService(TranslatorInterface::class), new TheliaCallCosts(), new TheliaAiSettingsWording()),
            $this->getService(TranslationGraft::class),
            $this->getService(DocumentChecker::class),
            $this->getService(EditorValues::class),
        );
    }
}

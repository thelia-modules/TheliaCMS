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

namespace TheliaCMS\Tests\Integration\Generation\Text;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\FinishReason;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayRefusal;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GatewayResponse;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\GeneratorUsages;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\MessageRole;
use OpenStudio\CmsBundle\Generation\Ai\Gateway\ToolCall;
use OpenStudio\CmsBundle\Generation\Ai\GatewayFailures;
use OpenStudio\CmsBundle\Generation\Ai\GeneratorToolDefinitions;
use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Generation\GenerationException;
use OpenStudio\CmsBundle\Generation\GenerationLog;
use OpenStudio\CmsBundle\Generation\GenerationRefusedException;
use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\GenerationTarget;
use OpenStudio\CmsBundle\Generation\GeneratorSettings;
use OpenStudio\CmsBundle\Generation\InvalidGenerationException;
use OpenStudio\CmsBundle\Generation\ShopContext;
use OpenStudio\CmsBundle\Generation\Text\TextField;
use OpenStudio\CmsBundle\Generation\Text\TextGenerator;
use OpenStudio\CmsBundle\Generation\Text\TextPrompt;
use OpenStudio\CmsBundle\Generation\Text\TextRequest;
use OpenStudio\CmsBundle\Generation\Text\TextSanitizer;
use OpenStudio\CmsBundle\Generation\Tool\GeneratorTools;
use OpenStudio\CmsBundle\Skill\SkillRepository;
use OpenStudio\CmsBundle\Tests\Support\ScriptedGateway;
use Psr\Log\NullLogger;
use Symfony\Contracts\Translation\TranslatorInterface;
use Thelia\Model\AiUsageLog;
use TheliaCMS\Generation\Ai\TheliaCallCosts;
use TheliaCMS\Model\CmsPageGenerationQuery;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The text of one rich-text field, written from a brief: formatted text only,
 * with the tools of the catalogue and the pages, and the settings of the texts
 * rather than the ones of the pages. Nothing is saved but the row of the
 * ledger.
 */
final class TextGeneratorTest extends CmsIntegrationTestCase
{
    private ScriptedGateway $api;

    protected function setUp(): void
    {
        parent::setUp();

        $this->api = new ScriptedGateway();
    }

    public function testABriefBecomesFormattedTextAndTheCallIsLogged(): void
    {
        $this->api->answer(self::answer('<p>Un <strong>bol</strong> en grès, tourné à la main.</p><ul><li>Passe au four</li></ul>'));

        $result = $this->generator()->generate($this->request('Présente le bol en deux phrases.', TextField::Summary, '<p>Ancien résumé.</p>'));

        self::assertSame('<p>Un <strong>bol</strong> en grès, tourné à la main.</p><ul><li>Passe au four</li></ul>', $result->html);

        $sent = $this->api->requests[0];
        $settings = $this->getService(GeneratorSettings::class);
        self::assertSame(TextGenerator::USAGE, $sent->usage);
        self::assertSame('fake-model', $result->model, 'The model is the one the gateway used.');
        self::assertSame($settings->textMaxTokens(), $sent->maxOutputTokens);
        self::assertNull($sent->effort, 'No effort of its own: the core applies the one of the usage, else of its range.');
        self::assertSame(TextPrompt::schema(), $sent->schema?->jsonSchema, 'The answer is constrained to the envelope of a text.');
        self::assertSame(TextGenerator::TOOLS, array_column($sent->tools, 'name'), 'The catalogue, the pages and the skills: no picture, no section.');
        self::assertNotContains('web_fetch', array_column($sent->tools, 'name'), 'No page of the web is read for a text.');

        $user = $sent->messages[0]->content;
        self::assertStringContainsString('Bol en grès', $user, 'The object is named.');
        self::assertStringContainsString('The summary', $user, 'The field is named.');
        self::assertStringContainsString('<p>Ancien résumé.</p>', $user, 'What the field holds is sent, to rewrite or complete.');
        self::assertStringContainsString('Présente le bol', $user);
        self::assertStringContainsString('# Skills', (string) $sent->system);

        $row = CmsPageGenerationQuery::create()->findPk($result->logId);
        self::assertNotNull($row);
        self::assertSame(['product', 42, GenerationRequest::KIND_TEXT, GenerationLog::STATUS_DONE], [$row->getTargetType(), (int) $row->getTargetId(), $row->getKind(), $row->getStatus()]);
        self::assertSame($result->html, $row->getDocument());
        self::assertSame('fake-model', $row->getModel(), 'The ledger keeps the model of the answer.');
        self::assertSame(FinishReason::Completed->value, $row->getStopReason());
        self::assertSame(10, (int) $row->getInputTokens());
        self::assertSame(5, (int) $row->getOutputTokens());
        self::assertEqualsWithDelta(0.001, $result->costUsd, 0.0000001, 'The cost is the one the gateway computed.');
    }

    public function testWhatIsNotFormattedTextIsTakenOutAndItsTextKept(): void
    {
        $this->api->answer(self::answer('<div class="x"><h1>Le bol</h1><p style="color:red" onclick="alert(1)">Grès <img src="https://example.com/a.png"> clair.</p><script>alert(1)</script><table><tr><td>Taille</td></tr></table><a href="javascript:alert(1)">lien</a></div>'));

        $html = $this->generator()->generate($this->request('Décris le bol.'))->html;

        self::assertStringNotContainsString('<div', $html);
        self::assertStringNotContainsString('<h1', $html);
        self::assertStringContainsString('Le bol', $html, 'The text of a heading outside the set is kept.');
        self::assertStringNotContainsString('style', $html);
        self::assertStringNotContainsString('onclick', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('<table', $html);
        self::assertStringNotContainsString('javascript:', $html);
        self::assertStringContainsString('Grès', $html);
    }

    public function testACallOfAToolIsAnsweredAndTheTextFollows(): void
    {
        $this->api
            ->answer(ScriptedGateway::response('', null, [new ToolCall('toolu_1', 'search_products', ['query' => 'bol'])]))
            ->answer(self::answer('<p>Voir aussi nos bols.</p>'));

        $result = $this->generator()->generate($this->request('Décris le bol.'));

        self::assertSame(2, $result->turns);
        self::assertSame('<p>Voir aussi nos bols.</p>', $result->html);
        $second = $this->api->requests[1]->messages;
        self::assertSame([MessageRole::User, MessageRole::Assistant, MessageRole::Tool], array_column(array_map(static fn ($message): array => ['role' => $message->role], $second), 'role'));
        self::assertSame('toolu_1', $second[2]->callId, 'The call is answered by the site.');
        self::assertEqualsWithDelta(0.002, $result->costUsd, 0.0000001, 'The cost sums the turns.');
        self::assertSame(20, $result->usage->inputTokens, 'The tokens sum the turns.');
    }

    public function testAToolOutsideTheOnesOfferedIsNotRun(): void
    {
        $this->api
            ->answer(ScriptedGateway::response('', null, [new ToolCall('toolu_1', 'search_media', ['query' => 'bol'])]))
            ->answer(self::answer('<p>Un bol.</p>'));

        $this->generator()->generate($this->request('Décris le bol.'));

        self::assertSame('There is no tool called "search_media".', $this->api->requests[1]->messages[2]->content);
    }

    public function testAnAnswerThatCannotBeUsedGoesBackOnceThenFails(): void
    {
        $this->api
            ->answer(ScriptedGateway::response('Voici le texte.'))
            ->answer(self::answer('<p>  </p>'));

        try {
            $this->generator()->generate($this->request('Décris le bol.'));
            self::fail('A text that cannot be used was handed back.');
        } catch (InvalidGenerationException $exception) {
            self::assertStringContainsString('cannot be used', $this->api->requests[1]->messages[2]->content, 'The first answer went back with its problem.');
            self::assertSame(GenerationLog::STATUS_INVALID, CmsPageGenerationQuery::create()->findPk($exception->logId)?->getStatus());
        }
    }

    public function testARefusalIsLoggedAndThrown(): void
    {
        $this->api->answer(ScriptedGateway::response(finishReason: FinishReason::ContentFilter));

        try {
            $this->generator()->generate($this->request('Décris le bol.'));
            self::fail('A refusal was handed back as a text.');
        } catch (GenerationRefusedException $exception) {
            self::assertSame(GenerationLog::STATUS_REFUSED, CmsPageGenerationQuery::create()->findPk($exception->logId)?->getStatus());
        }
    }

    public function testAnAnswerCutByTheOutputLimitIsLoggedAndThrown(): void
    {
        $this->api->answer(ScriptedGateway::response('{"html":"<p>Un bol en gr', finishReason: FinishReason::MaxTokens, outputTokens: $this->getService(GeneratorSettings::class)->textMaxTokens()));

        try {
            $this->generator()->generate($this->request('Décris le bol.'));
            self::fail('A cut answer was handed back as a text.');
        } catch (GenerationException $exception) {
            self::assertStringContainsString(\sprintf('cut at %d tokens', $this->getService(GeneratorSettings::class)->textMaxTokens()), $exception->getMessage());
            $row = CmsPageGenerationQuery::create()->findPk($exception->logId);
            self::assertSame(GenerationLog::STATUS_FAILED, $row?->getStatus());
            self::assertSame(FinishReason::MaxTokens->value, $row->getStopReason());
        }

        self::assertSame(0, $this->api->remaining());
    }

    public function testACallTheGatewayRefusesIsLoggedAsFailedWithItsReason(): void
    {
        $this->api->answer(GatewayRefusal::budget());

        try {
            $this->generator()->generate($this->request('Décris le bol.'));
            self::fail('A call the gateway refused was handed back as a text.');
        } catch (GenerationException $exception) {
            self::assertStringContainsString('The AI budget of the site is spent for now', $exception->getMessage());
            self::assertSame(GenerationLog::STATUS_FAILED, CmsPageGenerationQuery::create()->findPk($exception->logId)?->getStatus());
        }
    }

    public function testTheModelNeverEndsTheLoopOfToolsEndlessly(): void
    {
        for ($turn = 0; $turn < 9; ++$turn) {
            $this->api->answer(ScriptedGateway::response('', null, [new ToolCall('toolu_'.$turn, 'search_products', ['query' => 'bol'])]));
        }

        $this->expectException(GenerationException::class);
        $this->generator()->generate($this->request('Décris le bol.'));
    }

    public function testATextIsAskedUnderItsUsageWithTheToolsOfAShopAndItsRowNamesItsCall(): void
    {
        $this->api->answer(ScriptedGateway::response(json_encode(['html' => '<p>Un bol.</p>'], \JSON_THROW_ON_ERROR), logId: 4242));

        $result = $this->generator()->generate($this->request('Décris le bol.'));

        $sent = $this->api->requests[0];
        self::assertSame(GeneratorUsages::TEXT, $sent->usage, 'The usage Thelia knows as theliacms.text.');
        self::assertSame(['read_skill', 'search_categories', 'search_pages', 'search_products'], array_column($sent->tools, 'name'));
        self::assertSame(4242, CmsPageGenerationQuery::create()->findPk($result->logId)?->getLogId(), 'The row names the line of the usage log of its call.');
    }

    public function testARefusedCallIsPaidAtTheCostTheLogOfTheHostKeeps(): void
    {
        $line = (new AiUsageLog())
            ->setUsageId(GeneratorUsages::TEXT)
            ->setModule('theliacms')
            ->setKind('completion')
            ->setConnectionCode('fake')
            ->setProvider('fake')
            ->setModel('fake-model')
            ->setCost('0.00420000')
            ->setCurrency('USD')
            ->setActorType('admin')
            ->setActorHash(str_repeat('0', 64))
            ->setStatus('error');
        $line->save();
        $this->api->answer(GatewayRefusal::providerDown(false, (int) $line->getId()));

        try {
            $this->generator()->generate($this->request('Décris le bol.'));
            self::fail('A refused call was handed back as a text.');
        } catch (GenerationException $exception) {
            $row = CmsPageGenerationQuery::create()->findPk($exception->logId);
            self::assertSame((int) $line->getId(), (int) $row?->getLogId());
            self::assertEqualsWithDelta(0.0042, (float) $row?->getCostUsd(), 0.0000001, 'The cost of the refused call, read from the log of Thelia.');
        }
    }

    private function request(string $brief, TextField $field = TextField::Description, string $current = ''): TextRequest
    {
        $target = GenerationTarget::field('product', 42, 'Bol en grès', $this->locale());

        return new TextRequest(GenerationRequest::text($target, $this->locale(), new Brief($brief)), $field, $current);
    }

    private static function answer(string $html): GatewayResponse
    {
        return ScriptedGateway::response(json_encode(['html' => $html], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE));
    }

    private function generator(): TextGenerator
    {
        return new TextGenerator(
            $this->api,
            $this->getService(GeneratorSettings::class),
            new TextPrompt($this->getService(SkillRepository::class), $this->getService(ShopContext::class)),
            $this->getService(GeneratorTools::class),
            new GeneratorToolDefinitions($this->getService(GeneratorTools::class)),
            new TextSanitizer(),
            $this->getService(GenerationLog::class),
            new NullLogger(),
            new GatewayFailures($this->getService(TranslatorInterface::class), new TheliaCallCosts(), new \TheliaCMS\Generation\TheliaAiSettingsWording()),
        );
    }
}

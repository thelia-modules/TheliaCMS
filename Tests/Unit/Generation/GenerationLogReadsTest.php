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

namespace TheliaCMS\Tests\Unit\Generation;

use OpenStudio\CmsBundle\Generation\Ai\GatewayFailures;
use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Generation\GenerationHistory;
use OpenStudio\CmsBundle\Generation\GenerationLog;
use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\GenerationTarget;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerValues;
use OpenStudio\CmsBundle\Generation\Usage;
use OpenStudio\CmsBundle\Tests\Support\InMemoryAdministratorAccess;
use OpenStudio\CmsBundle\Tests\Support\InMemoryAdministratorNames;
use OpenStudio\CmsBundle\Tests\Support\InMemoryCallCosts;
use OpenStudio\CmsBundle\Tests\Support\InMemoryGenerationLedger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * The generator's log keeps the write side of the ledger and hands the reads to the history of the core: what it
 * writes is what the history reads, its constants are the history's, and no caller of the write side had to change.
 */
final class GenerationLogReadsTest extends TestCase
{
    use ClockSensitiveTrait;

    private InMemoryGenerationLedger $ledger;

    private GenerationLog $log;

    protected function setUp(): void
    {
        $this->ledger = new InMemoryGenerationLedger();
        $access = new InMemoryAdministratorAccess(3);
        $this->log = new GenerationLog($access, $this->ledger, new GatewayFailures(new IdentityTranslator(), new InMemoryCallCosts(), new \TheliaCMS\Generation\TheliaAiSettingsWording()), new InMemoryAdministratorNames(), new GenerationHistory($access, $this->ledger));
    }

    public function testTheConstantsAreTheOnesOfTheHistory(): void
    {
        self::assertSame(GenerationHistory::STATUS_DONE, GenerationLog::STATUS_DONE);
        self::assertSame(GenerationHistory::STATUS_REFUSED, GenerationLog::STATUS_REFUSED);
        self::assertSame(GenerationHistory::STATUS_INVALID, GenerationLog::STATUS_INVALID);
        self::assertSame(GenerationHistory::STATUS_FAILED, GenerationLog::STATUS_FAILED);
        self::assertSame(GenerationHistory::STATUS_RUNNING, GenerationLog::STATUS_RUNNING);
        self::assertSame(GenerationHistory::STATUS_INTERRUPTED, GenerationLog::STATUS_INTERRUPTED);
        self::assertSame(GenerationHistory::STALE_AFTER, GenerationLog::STALE_AFTER);
        self::assertSame(GenerationHistory::KIND_MANUAL, GenerationLog::KIND_MANUAL);
    }

    public function testACallRecordedByTheLogIsReadBackByItsReadsAndByTheHistory(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $target = GenerationTarget::field(GenerationTarget::TYPE_PAGE, 41, 'A page', 'fr_FR');
        $request = GenerationRequest::fromBrief($target, 'fr_FR', new Brief('Le brief.', 'sobre'));
        $id = $this->log->record($request, GenerationLog::STATUS_DONE, 'prompt', 'model', new Usage(), 1, 10, 0.0, null);
        $manual = $this->log->recordManual($target, 'fr_FR', '{"sections":[]}', 'By hand.');

        $history = new GenerationHistory(new InMemoryAdministratorAccess(3), $this->ledger);

        self::assertSame([$manual, $id], array_map(static fn ($row): int => $row->id, $this->log->history($target, 'fr_FR')));
        self::assertSame(array_map(static fn ($row): int => $row->id, $history->history($target, 'fr_FR')), array_map(static fn ($row): int => $row->id, $this->log->history($target, 'fr_FR')));
        self::assertSame($id, $this->log->find($id, $target, 'fr_FR')?->id);
        self::assertNull($this->log->find($id, $target, 'en_US'));
        self::assertSame('Le brief.', $this->log->latestBrief($target, 'fr_FR')?->text);
        self::assertNull($this->log->latestBriefReference($target, 'fr_FR'));
        self::assertSame(3, $this->ledger->find($manual)?->values->createdBy);
    }

    public function testASilentCallIsFoundDeadByTheReadsOfTheLog(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $target = GenerationTarget::field(GenerationTarget::TYPE_PAGE, 42, 'A page', 'fr_FR');
        $id = $this->ledger->add(new LedgerValues(GenerationTarget::TYPE_PAGE, 42, 'fr_FR', 'brief', GenerationLog::STATUS_RUNNING, costUsd: '0.000000'));
        self::mockTime(date('Y-m-d H:i:s', strtotime('2026-06-01 10:00:00') + GenerationLog::STALE_AFTER + 60));

        self::assertSame(GenerationLog::STATUS_INTERRUPTED, $this->log->history($target, 'fr_FR')[0]->values->status);
        self::assertSame($id, $this->log->history($target, 'fr_FR')[0]->id);
    }

    public function testTheHelpersOfARowAreTheOnesOfTheHistory(): void
    {
        $id = $this->ledger->add(new LedgerValues(GenerationTarget::TYPE_PAGE, 43, 'fr_FR', 'brief', 'done', costUsd: '0.000000', webPages: '[{"url":"https://example.com/a","error":null,"tokens":120}]', leftOut: '["a"]', tools: '{"read_url":1}'));
        $row = $this->ledger->find($id);
        self::assertNotNull($row);

        self::assertSame(['a'], GenerationLog::leftOutOf($row));
        self::assertSame(['read_url' => 1], GenerationLog::toolsOf($row));
        self::assertCount(1, GenerationLog::webPagesOf($row));
        self::assertEquals(GenerationHistory::webPagesOf($row), GenerationLog::webPagesOf($row));
    }

    public function testTheFileOfTheLatestBriefIsReadByTheLogAsByTheHistory(): void
    {
        $target = GenerationTarget::field(GenerationTarget::TYPE_PAGE, 44, 'A page', 'fr_FR');
        $this->ledger->add(new LedgerValues(GenerationTarget::TYPE_PAGE, 44, 'fr_FR', GenerationRequest::KIND_BRIEF, 'done', costUsd: '0.000000', brief: '{"text":"B","reference":{"name":"fiche.pdf","length":1234,"fingerprint":"abc"}}'));

        self::assertSame(['name' => 'fiche.pdf', 'length' => 1234], $this->log->latestBriefReference($target, 'fr_FR'));
    }
}

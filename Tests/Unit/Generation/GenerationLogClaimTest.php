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
use OpenStudio\CmsBundle\Generation\GenerationUnavailableException;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Generation\Usage;
use OpenStudio\CmsBundle\Tests\Support\InMemoryAdministratorAccess;
use OpenStudio\CmsBundle\Tests\Support\InMemoryAdministratorNames;
use OpenStudio\CmsBundle\Tests\Support\InMemoryCallCosts;
use OpenStudio\CmsBundle\Tests\Support\InMemoryGenerationLedger;
use OpenStudio\CmsBundle\Tests\Support\RefusingGenerationLedger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * What the service does around the claim of the ledger: the read of a running
 * call first, the refusal message with or without the call that holds the
 * page. The guarantee of the claim itself is the contract of the ledger.
 */
final class GenerationLogClaimTest extends TestCase
{
    use ClockSensitiveTrait;

    private const string STARTED_AT = '/^A generation is already running for this page in this language \(started at \d\d:\d\d by another editor\)\.$/';

    public function testASecondClaimOnTheSamePageAndLanguageIsRefusedWithTheCallThatRuns(): void
    {
        $log = $this->log(new InMemoryGenerationLedger());
        $first = $log->claim($this->request(7, 'fr_FR'), 'prompt');

        $refusal = $this->refused(fn () => $log->claim($this->request(7, 'fr_FR'), 'prompt'));

        self::assertMatchesRegularExpression(self::STARTED_AT, $refusal->getMessage());
        self::assertSame($first, $log->runningFor($this->request(7, 'fr_FR')->target, 'fr_FR')?->id, 'A refusal writes no row.');
        self::assertCount(1, $log->history($this->request(7, 'fr_FR')->target, 'fr_FR'));
    }

    public function testAnotherLanguageOrAnotherPageIsNotRefused(): void
    {
        $log = $this->log(new InMemoryGenerationLedger());
        $log->claim($this->request(7, 'fr_FR'), 'prompt');

        self::assertGreaterThan(0, $log->claim($this->request(7, 'en_US'), 'prompt'));
        self::assertGreaterThan(0, $log->claim($this->request(8, 'fr_FR'), 'prompt'));
    }

    public function testARunningCallWrittenWithoutAHoldRefusesTheClaimAllTheSame(): void
    {
        $ledger = new InMemoryGenerationLedger();
        $log = $this->log($ledger);
        $log->begin($this->request(7, 'fr_FR'), 'prompt');

        $refusal = $this->refused(fn () => $log->claim($this->request(7, 'fr_FR'), 'prompt'));

        self::assertMatchesRegularExpression(self::STARTED_AT, $refusal->getMessage());
        self::assertCount(1, $log->history($this->request(7, 'fr_FR')->target, 'fr_FR'), 'A refusal writes no row.');
    }

    public function testAClaimRefusedByTheLedgerWhenTheHolderHasEndedGivesNoDetail(): void
    {
        $log = $this->log(new RefusingGenerationLedger(new InMemoryGenerationLedger(), seenAfterRefusal: false));

        $refusal = $this->refused(fn () => $log->claim($this->request(7, 'fr_FR'), 'prompt'));

        self::assertSame('A generation is already running for this page in this language.', $refusal->getMessage());
    }

    public function testAClaimRefusedByTheLedgerGivesTheCallThatHoldsThePage(): void
    {
        $log = $this->log(new RefusingGenerationLedger(new InMemoryGenerationLedger(), seenAfterRefusal: true));

        $refusal = $this->refused(fn () => $log->claim($this->request(7, 'fr_FR'), 'prompt'));

        self::assertMatchesRegularExpression(self::STARTED_AT, $refusal->getMessage());
    }

    public function testTheCallThatEndsGivesThePageBack(): void
    {
        $log = $this->log(new InMemoryGenerationLedger());
        $request = $this->request(7, 'fr_FR');
        $id = $log->claim($request, 'prompt');

        $log->record($request, GenerationLog::STATUS_DONE, 'prompt', 'model', new Usage(), 1, 10, 0.0, null, rowId: $id);

        self::assertGreaterThan($id, $log->claim($request, 'prompt'));
    }

    public function testACallFoundDeadGivesThePageBack(): void
    {
        $ledger = new InMemoryGenerationLedger();
        $log = $this->log($ledger);
        self::mockTime('2026-06-01 10:00:00');
        $id = $log->claim($this->request(7, 'fr_FR'), 'prompt');
        self::mockTime(date('Y-m-d H:i:s', strtotime('2026-06-01 10:00:00') + GenerationLog::STALE_AFTER + 60));

        // runningFor() interrupts the silent call, then reads: the page is free.
        self::assertGreaterThan($id, $log->claim($this->request(7, 'fr_FR'), 'prompt'));
    }

    private function log(GenerationLedger $ledger): GenerationLog
    {
        $access = new InMemoryAdministratorAccess();

        return new GenerationLog($access, $ledger, new GatewayFailures(new IdentityTranslator(), new InMemoryCallCosts(), new \TheliaCMS\Generation\TheliaAiSettingsWording()), new InMemoryAdministratorNames(), new GenerationHistory($access, $ledger));
    }

    private function request(int $page, string $locale): GenerationRequest
    {
        return GenerationRequest::fromBrief(GenerationTarget::field(GenerationTarget::TYPE_PAGE, $page, 'Title', $locale), $locale, new Brief('A page.'));
    }

    private function refused(\Closure $claim): GenerationUnavailableException
    {
        try {
            $claim();
        } catch (GenerationUnavailableException $exception) {
            return $exception;
        }

        self::fail('The claim should have been refused.');
    }
}

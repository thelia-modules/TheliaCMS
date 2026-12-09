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

namespace TheliaCMS\Tests\Integration\Generation\Ai;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\KeptPrompts;
use OpenStudio\CmsBundle\Tests\Contract\Generation\KeptPromptsContract;
use Thelia\Domain\Ai\Gateway\AiGateway;
use TheliaCMS\Generation\Ai\TheliaKeptPrompts;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The prompts the usage log of the AI layer of Thelia still keeps, on the database of the tests.
 */
final class TheliaKeptPromptsTest extends CmsIntegrationTestCase
{
    use KeptPromptsContract;

    protected function keptPrompts(): KeptPrompts
    {
        $prompts = $this->getService(KeptPrompts::class);
        self::assertInstanceOf(TheliaKeptPrompts::class, $prompts);

        return $prompts;
    }

    protected function hostLogged(?string $prompt): int
    {
        $connection = $this->getPropelConnection();
        $statement = $connection->prepare("INSERT INTO ai_usage_log (usage_id, module, kind, actor_type, actor_hash, status, prompt, created_at) VALUES ('theliacms.page_generation', 'TheliaCMS', 'completion', 'system', 'x', 'success', :prompt, NOW())");
        $statement->execute([':prompt' => $prompt]);

        return (int) $connection->lastInsertId();
    }

    protected function missingLogId(): int
    {
        return (int) $this->getPropelConnection()->query('SELECT COALESCE(MAX(id), 0) FROM ai_usage_log')->fetchColumn() + 1000000;
    }

    protected function hostRetentionDays(): int
    {
        return AiGateway::DEFAULT_PROMPT_RETENTION_DAYS;
    }
}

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

namespace TheliaCMS\Generation\Ai;

use OpenStudio\CmsBundle\Generation\Ai\Gateway\KeptPrompts;
use Propel\Runtime\Propel;
use Thelia\Domain\Ai\Gateway\AiGateway;

/**
 * The prompts the usage log of the AI layer of Thelia still keeps (`ai_usage_log.prompt`), and the default retention
 * of that layer.
 */
final readonly class TheliaKeptPrompts implements KeptPrompts
{
    /** How many ids one statement names. */
    private const int IDS_PER_STATEMENT = 500;

    public function keptAmong(array $logIds): array
    {
        $kept = [];

        foreach (array_chunk(array_values(array_unique(array_map(intval(...), $logIds))), self::IDS_PER_STATEMENT) as $chunk) {
            $statement = Propel::getConnection('TheliaMain')->prepare('SELECT `id` FROM `ai_usage_log` WHERE `prompt` IS NOT NULL AND `id` IN ('.implode(', ', $chunk).')');
            $statement->execute();

            foreach ($statement->fetchAll(\PDO::FETCH_COLUMN) as $id) {
                $kept[] = (int) $id;
            }
        }

        return $kept;
    }

    public function retentionDays(): int
    {
        return AiGateway::DEFAULT_PROMPT_RETENTION_DAYS;
    }

    public function logName(): string
    {
        return 'the AI log of the core';
    }
}

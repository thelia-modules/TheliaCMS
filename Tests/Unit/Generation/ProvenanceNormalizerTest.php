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

use OpenStudio\CmsBundle\Content\ProvenanceMark;
use OpenStudio\CmsBundle\Generation\ProvenanceNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Thelia\Domain\Ai\AiProvenance;
use TheliaCMS\Tests\Support\FakeAiGateway;

/**
 * What an import reads back of a mark is a valid mark or nothing, and written as the generator of the shop writes it.
 * The core reads it without the generator's classes: this test holds the two readings together on every shape.
 */
final class ProvenanceNormalizerTest extends TestCase
{
    public function testWhatIsReadBackIsAValidMarkOrNothing(): void
    {
        $json = (string) ProvenanceMark::encode(FakeAiGateway::provenance()->toArray());

        self::assertSame($json, ProvenanceNormalizer::normalize($json));
        self::assertSame($json, ProvenanceNormalizer::normalize(json_decode($json, true)), 'An array read from a file.');
        self::assertSame($json, ProvenanceNormalizer::normalize($json."\n"), 'Written again in the form the core gives it.');
        self::assertNull(ProvenanceNormalizer::normalize('not json'));
        self::assertNull(ProvenanceNormalizer::normalize('{"ai_generated":false,"usage":"x","model":"y","generated_at":"2026-10-28T10:00:00+00:00","log_id":1}'));
        self::assertNull(ProvenanceNormalizer::normalize('{"ai_generated":true,"usage":"theliacms.page_generation","model":"m"}'), 'A field of the core is missing.');
        self::assertNull(ProvenanceNormalizer::normalize(null));
        self::assertNull(ProvenanceNormalizer::normalize(42));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function stored(): iterable
    {
        $valid = ['ai_generated' => true, 'usage' => 'theliacms.page_generation', 'model' => 'm-1', 'generated_at' => '2026-10-28T10:00:00+00:00', 'log_id' => 7];

        yield 'valid' => [$valid];
        yield 'valid json' => [json_encode($valid)];
        yield 'valid in another offset' => [['generated_at' => '2026-10-28T12:00:00+02:00'] + $valid];
        yield 'a date the way a column prints it' => [['generated_at' => '2026-10-28 10:00:00'] + $valid];
        yield 'extra key planted' => [$valid + ['onload' => 'alert(1)']];
        yield 'ai_generated false' => [['ai_generated' => false] + $valid];
        yield 'ai_generated as a string' => [['ai_generated' => 'true'] + $valid];
        yield 'no usage' => [array_diff_key($valid, ['usage' => 1])];
        yield 'usage with a capital' => [['usage' => 'Theliacms.page'] + $valid];
        yield 'usage without a dot' => [['usage' => 'theliacms'] + $valid];
        yield 'usage too long' => [['usage' => str_repeat('a', 56).'.page'] + $valid];
        yield 'usage numeric' => [['usage' => 12] + $valid];
        yield 'model blank' => [['model' => '  '] + $valid];
        yield 'model empty' => [['model' => ''] + $valid];
        yield 'model not a string' => [['model' => 3] + $valid];
        yield 'date not a date' => [['generated_at' => 'someday'] + $valid];
        yield 'date not a string' => [['generated_at' => 1793797512] + $valid];
        yield 'log id zero' => [['log_id' => 0] + $valid];
        yield 'log id negative' => [['log_id' => -4] + $valid];
        yield 'log id a string' => [['log_id' => '7'] + $valid];
        yield 'log id missing' => [array_diff_key($valid, ['log_id' => 1])];
        yield 'not json' => ['not json'];
        yield 'json scalar' => ['"text"'];
        yield 'json list' => ['[1,2]'];
        yield 'empty string' => [''];
        yield 'null' => [null];
        yield 'int' => [42];
        yield 'bool' => [true];
    }

    #[DataProvider('stored')]
    public function testTheCoreReadsAMarkAsTheGeneratorOfTheShopDoes(mixed $stored): void
    {
        $provenance = \is_string($stored) || \is_array($stored) ? AiProvenance::fromStored($stored) : null;

        self::assertSame(ProvenanceMark::encode($provenance?->toArray()), ProvenanceNormalizer::normalize($stored));
    }
}

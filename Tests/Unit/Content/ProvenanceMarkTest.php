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

namespace TheliaCMS\Tests\Unit\Content;

use OpenStudio\CmsBundle\Content\ProvenanceMark;
use PHPUnit\Framework\TestCase;
use TheliaCMS\Tests\Support\FakeAiGateway;

final class ProvenanceMarkTest extends TestCase
{
    public function testTheMarkIsStoredAsTheCoreWritesIt(): void
    {
        $json = ProvenanceMark::encode(FakeAiGateway::provenance()->toArray());

        self::assertSame('{"ai_generated":true,"usage":"theliacms.page_generation","model":"fake-model","generated_at":"2026-10-28T10:00:00+00:00","log_id":1}', $json);
        self::assertNull(ProvenanceMark::encode(null));
    }

    public function testSlashesAndAccentsOfTheMarkAreStoredAsTheyAre(): void
    {
        self::assertSame('{"model":"mistral/modèle-é"}', ProvenanceMark::encode(['model' => 'mistral/modèle-é']));
    }
}

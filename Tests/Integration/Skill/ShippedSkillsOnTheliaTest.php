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

namespace TheliaCMS\Tests\Integration\Skill;

use OpenStudio\CmsBundle\Skill\Skill;
use OpenStudio\CmsBundle\Skill\SkillFiles;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The skills a Thelia shop ships are the nine it always had, to the byte and to the rank: `catalogue` and
 * `page-structure` come from the folder of the adapter (`Skill/skills`), the other seven from the core.
 */
final class ShippedSkillsOnTheliaTest extends CmsIntegrationTestCase
{
    public function testTheContainerShipsTheNineSkillsOfTodayInTheirOrder(): void
    {
        $skills = $this->getService(SkillFiles::class)->all();

        self::assertSame(
            ['accessibility', 'catalogue', 'content-migration', 'copywriting', 'design-system', 'motion', 'page-structure', 'seo', 'translation'],
            array_column($skills, 'code'),
        );
        self::assertSame(range(1, 9), array_column($skills, 'position'), 'catalogue keeps rank 2 and page-structure rank 7: the order of the prompt does not change.');
        self::assertSame(array_fill(0, 9, Skill::ORIGIN_MODULE), array_column($skills, 'origin'));
    }

    public function testCatalogueAndPageStructureCarryTheTextOfTheAdapterNotTheNeutralOneOfTheCore(): void
    {
        $byCode = [];

        foreach ($this->getService(SkillFiles::class)->all() as $skill) {
            $byCode[$skill->code] = $skill;
        }

        foreach (['catalogue' => 2, 'page-structure' => 7] as $code => $position) {
            $file = \dirname(__DIR__, 3).'/Skill/skills/'.$code.'/SKILL.md';
            $parsed = SkillFiles::parse((string) file_get_contents($file), $file);

            self::assertSame($parsed['body'], $byCode[$code]->body, $code.' is the text of the adapter.');
            self::assertSame($parsed['body'], $byCode[$code]->shippedBody);
            self::assertSame($position, $byCode[$code]->position);
            self::assertStringContainsString('search_products', $byCode[$code]->body, $code.' still tells the generator to look products up.');
        }

        self::assertTrue($byCode['catalogue']->always, 'catalogue is still read on every generation.');
    }
}

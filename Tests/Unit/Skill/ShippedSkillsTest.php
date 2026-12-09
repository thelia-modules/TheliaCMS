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

namespace TheliaCMS\Tests\Unit\Skill;

use OpenStudio\CmsBundle\Tests\Support\BundleFiles;
use PHPUnit\Framework\TestCase;

/**
 * The skills of the core say nothing of a shop: a Symfony host has none. The
 * Thelia adapter ships its own text for two of them, and the two texts differ
 * by the lines about a shop only.
 */
final class ShippedSkillsTest extends TestCase
{
    private const string SHOP_WORDS = '/search_products|search_categories|product|categor/i';

    /** The skills of the adapter, each replacing the core's skill of the same code. */
    private const array ADAPTER_CODES = ['catalogue', 'page-structure'];

    /** Skills allowed to name a product: `translation` tells what stays untranslated (names of products, references), in any shop or none. */
    private const array MAY_NAME_A_PRODUCT = ['translation'];

    public function testTheSkillsOfTheCoreNameNeitherAProductNorACategoryNorTheirSearchTools(): void
    {
        $files = glob(BundleFiles::path('skills/*/SKILL.md')) ?: [];
        self::assertCount(9, $files);

        foreach ($files as $file) {
            $code = basename(\dirname($file));

            if (\in_array($code, self::MAY_NAME_A_PRODUCT, true)) {
                self::assertSame(1, preg_match(self::SHOP_WORDS, (string) file_get_contents($file)), 'The exception is still one: drop it from the list if the text no longer names a product.');

                continue;
            }

            self::assertSame(0, preg_match(self::SHOP_WORDS, (string) file_get_contents($file), $found), \sprintf('skills/%s names "%s".', $code, $found[0] ?? ''));
        }
    }

    public function testTheAdapterShipsTheTwoSkillsThatTalkOfAShop(): void
    {
        self::assertSame(
            self::ADAPTER_CODES,
            array_map(static fn (string $file): string => basename(\dirname($file)), glob(\dirname(__DIR__, 3).'/Skill/skills/*/SKILL.md') ?: []),
        );

        foreach (self::ADAPTER_CODES as $code) {
            self::assertSame(1, preg_match(self::SHOP_WORDS, $this->adapterText($code)), $code.' of the adapter talks of a shop.');
        }
    }

    public function testACopyOfTheAdapterAndTheTextOfTheCoreDifferByTheLinesOfAShopOnly(): void
    {
        foreach (self::ADAPTER_CODES as $code) {
            $hunks = self::hunks($this->coreText($code), $this->adapterText($code));

            self::assertNotSame([], $hunks, $code.': the two texts are not the same.');

            foreach ($hunks as $adapterLines) {
                self::assertSame(
                    1,
                    preg_match(self::SHOP_WORDS, implode("\n", $adapterLines)),
                    \sprintf("%s: a rule of the adapter that names no product, no category and no search tool differs from the core's, so a common rule was changed on one side only:\n%s", $code, implode("\n", $adapterLines)),
                );
            }
        }
    }

    public function testTheComparisonSeesARuleChangedOnOneSideOnly(): void
    {
        $core = "One.\nTwo rule.\nThree.";

        self::assertSame([], self::hunks($core, $core));
        self::assertSame([['Two rule, retouched.']], self::hunks($core, "One.\nTwo rule, retouched.\nThree."), 'The retouched line is the adapter side of a hunk, and it names no shop.');
    }

    private function coreText(string $code): string
    {
        return (string) file_get_contents(BundleFiles::path('skills/'.$code.'/SKILL.md'));
    }

    private function adapterText(string $code): string
    {
        return (string) file_get_contents(\dirname(__DIR__, 3).'/Skill/skills/'.$code.'/SKILL.md');
    }

    /**
     * The runs of lines the adapter text holds and the core text does not (longest common subsequence of lines).
     *
     * @return list<list<string>> for each run, the lines of the adapter side
     */
    private static function hunks(string $core, string $adapter): array
    {
        $left = explode("\n", $core);
        $right = explode("\n", $adapter);
        $length = [];

        for ($i = \count($left); $i >= 0; --$i) {
            for ($j = \count($right); $j >= 0; --$j) {
                $length[$i][$j] = ($i === \count($left) || $j === \count($right))
                    ? 0
                    : ($left[$i] === $right[$j] ? $length[$i + 1][$j + 1] + 1 : max($length[$i + 1][$j], $length[$i][$j + 1]));
            }
        }

        $hunks = [];
        $current = null;
        $i = $j = 0;

        while ($i < \count($left) || $j < \count($right)) {
            if ($i < \count($left) && $j < \count($right) && $left[$i] === $right[$j]) {
                if (null !== $current) {
                    $hunks[] = $current;
                    $current = null;
                }

                ++$i;
                ++$j;

                continue;
            }

            $current ??= [];

            if ($j < \count($right) && ($i === \count($left) || $length[$i][$j + 1] >= $length[$i + 1][$j])) {
                $current[] = $right[$j++];
            } else {
                ++$i;
            }
        }

        if (null !== $current) {
            $hunks[] = $current;
        }

        return array_values(array_filter($hunks, static fn (array $lines): bool => [] !== $lines));
    }
}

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

namespace TheliaCMS\Content\Pipeline;

/**
 * How deep a piece of markup nests, read without building a tree.
 *
 * The HTML parser behind the sanitizer costs more than the square of the
 * depth and ends by crashing PHP a few tens of thousands of levels down, well
 * inside the length limit of a page. This is a single pass over the bytes, so
 * the depth can be refused before the parser is asked anything.
 *
 * The count never falls short of what the parser builds. Void elements are not
 * counted; a closing tag only lowers the count of its own element, so stray
 * closing tags cannot hide a nest; and an element nobody closes (an `<svg>`,
 * whose content the parser keeps nested) counts for good. Elements whose end
 * tag is optional count once at most: `<p>a<p>b` is two siblings.
 */
final class MarkupDepth
{
    private const array VOID_ELEMENTS = [
        'area' => true, 'base' => true, 'br' => true, 'col' => true, 'embed' => true, 'hr' => true,
        'img' => true, 'input' => true, 'link' => true, 'meta' => true, 'param' => true,
        'source' => true, 'track' => true, 'wbr' => true,
    ];

    private const array OPTIONAL_END_TAG = [
        'p' => true, 'li' => true, 'dt' => true, 'dd' => true, 'tr' => true, 'td' => true, 'th' => true,
        'thead' => true, 'tbody' => true, 'tfoot' => true, 'option' => true, 'optgroup' => true,
        'colgroup' => true, 'rb' => true, 'rt' => true, 'rp' => true, 'rtc' => true,
    ];

    /**
     * The deepest the markup goes.
     */
    public static function of(string $html): int
    {
        $length = \strlen($html);
        $open = [];
        $depth = 0;
        $deepest = 0;
        $position = 0;

        while (false !== ($start = strpos($html, '<', $position))) {
            $cursor = $start + 1;
            $closing = '/' === ($html[$cursor] ?? '');
            $cursor += $closing ? 1 : 0;
            $position = $start + 1;

            if (!ctype_alpha($html[$cursor] ?? '')) {
                continue;
            }

            $nameLength = strcspn($html, " \t\n\r\f/>", $cursor);
            $name = strtolower(substr($html, $cursor, $nameLength));
            $end = self::endOfTag($html, $cursor + $nameLength, $length);
            $position = $end;

            if ($closing) {
                if (($open[$name] ?? 0) > 0) {
                    --$open[$name];
                    --$depth;
                }

                continue;
            }

            $foreign = ($open['svg'] ?? 0) + ($open['math'] ?? 0) > 0 || 'svg' === $name || 'math' === $name;

            if (isset(self::VOID_ELEMENTS[$name]) || ($foreign && '/>' === substr($html, $end - 2, 2))) {
                continue;
            }

            if (isset(self::OPTIONAL_END_TAG[$name]) && ($open[$name] ?? 0) > 0) {
                continue;
            }

            $open[$name] = ($open[$name] ?? 0) + 1;
            $deepest = max($deepest, ++$depth);
        }

        return $deepest;
    }

    /**
     * The offset after the `>` that ends the tag. A quote opens a value only
     * right after `=`, as the parser reads it; elsewhere it is an ordinary
     * character, so no quote can swallow the tags that follow.
     */
    private static function endOfTag(string $html, int $cursor, int $length): int
    {
        while ($cursor < $length) {
            $cursor += strcspn($html, '>"\'', $cursor);

            if ($cursor >= $length) {
                break;
            }

            if ('>' === $html[$cursor]) {
                return $cursor + 1;
            }

            $before = $cursor - 1;

            while ($before >= 0 && ctype_space($html[$before])) {
                --$before;
            }

            if ($before < 0 || '=' !== $html[$before]) {
                ++$cursor;

                continue;
            }

            $close = strpos($html, $html[$cursor], $cursor + 1);
            $cursor = false === $close ? $length : $close + 1;
        }

        return $length;
    }
}

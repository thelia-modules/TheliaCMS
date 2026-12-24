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

namespace TheliaCMS\ImportExport\Step;

/**
 * Values of fields as the file carries them, stored as they are: they are
 * read through the definition of the type, which leaves out what it does not
 * take.
 */
final readonly class ImportedFields
{
    public static function json(mixed $values): ?string
    {
        if (!\is_array($values) || [] === $values || array_is_list($values)) {
            return null;
        }

        return json_encode($values, \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION | \JSON_THROW_ON_ERROR);
    }
}

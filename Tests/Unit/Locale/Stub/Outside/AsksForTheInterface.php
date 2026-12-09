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

namespace TheliaCMS\Tests\Unit\Locale\Stub\Outside;

use Symfony\Contracts\Translation\TranslatorInterface;

/** A service that is not the core's (the adapter, a module): it keeps the translator of Thelia. */
final readonly class AsksForTheInterface
{
    public function __construct(private TranslatorInterface $translator)
    {
    }

    public function translator(): TranslatorInterface
    {
        return $this->translator;
    }
}

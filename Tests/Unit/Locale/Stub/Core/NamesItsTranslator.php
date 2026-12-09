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

namespace TheliaCMS\Tests\Unit\Locale\Stub\Core;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

/** A service of the "core" of the test that names the translator it wants (like `SectionChoices`). */
final readonly class NamesItsTranslator
{
    public function __construct(#[Autowire(service: 'translator')] private TranslatorInterface $translator)
    {
    }

    public function translator(): TranslatorInterface
    {
        return $this->translator;
    }
}

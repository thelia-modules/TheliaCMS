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

namespace TheliaCMS\Tests\Integration\Generation\Admin;

use OpenStudio\CmsBundle\Tests\Contract\Generation\GenerationRunnerContract;
use Symfony\Contracts\Translation\TranslatorInterface;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * What the screens of the back office of Thelia answer once the generator of pages has run, on the translator of Thelia.
 */
final class GenerationRunnerTest extends CmsIntegrationTestCase
{
    use GenerationRunnerContract;

    protected function hostTranslator(): TranslatorInterface
    {
        return $this->getService(TranslatorInterface::class);
    }
}

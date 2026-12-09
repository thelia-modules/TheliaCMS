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

use OpenStudio\CmsBundle\Generation\AiSettingsWording;
use OpenStudio\CmsBundle\Tests\Contract\Generation\AiSettingsWordingContract;
use OpenStudio\CmsBundle\Tests\Support\BundleFiles;
use PHPUnit\Framework\TestCase;
use TheliaCMS\Generation\TheliaAiSettingsWording;

/**
 * A shop sets its AI up in the AI settings of Thelia: the sentences the module has always said.
 */
final class TheliaAiSettingsWordingTest extends TestCase
{
    use AiSettingsWordingContract;

    protected function wording(): AiSettingsWording
    {
        return new TheliaAiSettingsWording();
    }

    protected function placeOfTheAi(): string
    {
        return 'AI settings';
    }

    protected function placeOfAnotherHost(): string
    {
        return 'openstudio_cms.ai';
    }

    protected function catalogues(): array
    {
        $root = BundleFiles::root();

        return ['en_US' => require $root.'/translations/openstudio_cms.en_US.php', 'fr_FR' => require $root.'/translations/openstudio_cms.fr_FR.php'];
    }
}

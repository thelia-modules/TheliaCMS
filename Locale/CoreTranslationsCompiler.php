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

namespace TheliaCMS\Locale;

use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\OpenStudioCmsBundle;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Hands the catalogues of the core (`translations/openstudio_cms.<locale>.php`) to the translator of Thelia under the
 * domain `openstudio_cms`: Thelia finds the files of a module under its own domain only (`theliacms`, `I18n/`), and
 * the Symfony hosts load the folder `translations/` of the bundle by themselves.
 */
final class CoreTranslationsCompiler implements CompilerPassInterface
{
    public const string TRANSLATOR = 'Thelia\Core\Translation\Translator';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(self::TRANSLATOR)) {
            return;
        }

        $translator = $container->getDefinition(self::TRANSLATOR);
        $files = glob(\dirname((new \ReflectionClass(OpenStudioCmsBundle::class))->getFileName(), 2).'/translations/'.TranslationDomain::NAME.'.*.php');

        foreach (false === $files ? [] : $files as $file) {
            $locale = substr(basename($file), \strlen(TranslationDomain::NAME) + 1, -\strlen('.php'));
            $translator->addMethodCall('addResource', ['php', $file, $locale, TranslationDomain::NAME]);
        }
    }
}

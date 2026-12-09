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

namespace TheliaCMS\Compat;

use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\OpenStudioCmsBundle;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use TheliaCMS\Locale\CoreTranslationsCompiler;

/**
 * Hands the catalogues of the core to the translator of Thelia under the old domain too (`theliacms`, where 2.x held every text),
 * so `'…'|trans({}, 'theliacms')` in a theme of 2.x finds the keys that moved.
 *
 * The files go in front of the resources of the module itself: for one key, the translator keeps the resource added last, so the
 * sixteen texts the module still owns keep theirs.
 */
final readonly class LegacyTranslationDomainCompiler implements CompilerPassInterface
{
    public function __construct(private ?string $directory = null)
    {
    }

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(CoreTranslationsCompiler::TRANSLATOR)) {
            return;
        }

        $translator = $container->getDefinition(CoreTranslationsCompiler::TRANSLATOR);
        $directory = $this->directory ?? \dirname((new \ReflectionClass(OpenStudioCmsBundle::class))->getFileName(), 2).'/translations';
        $files = glob($directory.'/'.TranslationDomain::NAME.'.*.php');
        $added = [];

        foreach (false === $files ? [] : $files as $file) {
            $locale = substr(basename($file), \strlen(TranslationDomain::NAME) + 1, -\strlen('.php'));
            $added[] = ['addResource', ['php', $file, $locale, Legacy2x::TRANSLATION_DOMAIN]];
        }

        $calls = $translator->getMethodCalls();
        $before = \count($calls);

        foreach ($calls as $position => $call) {
            if ('addResource' === $call[0] && Legacy2x::TRANSLATION_DOMAIN === ($call[1][3] ?? null)) {
                $before = $position;

                break;
            }
        }

        array_splice($calls, $before, 0, $added);
        $translator->setMethodCalls($calls);
    }
}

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

namespace TheliaCMS\Tests\Unit\Compat;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;
use TheliaCMS\Compat\LegacyTranslationDomainCompiler;
use TheliaCMS\Locale\CoreTranslationsCompiler;

final class LegacyTranslationDomainCompilerTest extends TestCase
{
    private string $folder = '';

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir().'/cms-legacy-translations-'.bin2hex(random_bytes(4));
        $files = new Filesystem();
        $files->dumpFile($this->folder.'/module/en_US.php', "<?php return ['Edit this page' => 'The text of the module'];");
        $files->dumpFile($this->folder.'/bundle/openstudio_cms.en_US.php', "<?php return ['Edit this page' => 'The text of the core', 'Add a tag' => 'The core adds a tag'];");
        $files->dumpFile($this->folder.'/bundle/openstudio_cms.fr_FR.php', "<?php return ['Add a tag' => 'Le coeur ajoute un tag'];");
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->folder);
    }

    public function testTheKeysOfTheCoreAreFoundUnderTheOldDomainAndTheTextsTheModuleKeepsAreItsOwn(): void
    {
        $translator = $this->translatorAfterThePass();

        self::assertSame('The core adds a tag', $translator->trans('Add a tag', [], 'theliacms', 'en_US'));
        self::assertSame('Le coeur ajoute un tag', $translator->trans('Add a tag', [], 'theliacms', 'fr_FR'));
        self::assertSame('The text of the module', $translator->trans('Edit this page', [], 'theliacms', 'en_US'), 'A key both own is the module\'s.');
    }

    public function testTheFilesGoInFrontOfTheFirstResourceOfTheModule(): void
    {
        $calls = $this->definitionAfterThePass()->getMethodCalls();
        $domains = array_map(static fn (array $call): string => $call[1][3], $calls);

        self::assertSame(['theliacms', 'theliacms', 'theliacms', 'other'], $domains);
        self::assertSame($this->folder.'/module/en_US.php', $calls[2][1][1], 'The resource of the module is added last of the three.');
    }

    public function testWithoutTheTranslatorNothingHappens(): void
    {
        $container = new ContainerBuilder();

        (new LegacyTranslationDomainCompiler($this->folder.'/bundle'))->process($container);

        self::assertFalse($container->hasDefinition(CoreTranslationsCompiler::TRANSLATOR));
    }

    private function definitionAfterThePass(): Definition
    {
        $container = new ContainerBuilder();
        $definition = new Definition(Translator::class);
        $definition->addMethodCall('addResource', ['php', $this->folder.'/module/en_US.php', 'en_US', 'theliacms']);
        $definition->addMethodCall('addResource', ['php', 'elsewhere.php', 'en_US', 'other']);
        $container->setDefinition(CoreTranslationsCompiler::TRANSLATOR, $definition);

        (new LegacyTranslationDomainCompiler($this->folder.'/bundle'))->process($container);

        return $container->getDefinition(CoreTranslationsCompiler::TRANSLATOR);
    }

    private function translatorAfterThePass(): Translator
    {
        $translator = new Translator('en_US');
        $translator->addLoader('php', new PhpFileLoader());

        foreach ($this->definitionAfterThePass()->getMethodCalls() as [, $arguments]) {
            if ('other' !== $arguments[3]) {
                $translator->addResource(...$arguments);
            }
        }

        return $translator;
    }
}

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
use TheliaCMS\Compat\LegacyModuleTemplatesCompiler;
use Twig\Loader\FilesystemLoader;

final class LegacyModuleTemplatesCompilerTest extends TestCase
{
    private string $folder = '';

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir().'/cms-legacy-templates-'.bin2hex(random_bytes(4));
        $files = new Filesystem();
        $files->dumpFile($this->folder.'/module/front/kept.html.twig', 'module');
        $files->dumpFile($this->folder.'/bundle/front/kept.html.twig', 'bundle');
        $files->dumpFile($this->folder.'/bundle/front/moved.html.twig', 'bundle');
        $files->dumpFile($this->folder.'/core/front/moved.html.twig', 'core');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->folder);
    }

    public function testThePathOfTheBundleComesRightAfterTheLastPathOfTheModuleAndBeforeWhatLoadsLater(): void
    {
        $definition = $this->loaderWith([
            ['addPath', [$this->folder.'/core', 'OpenStudioCms']],
            ['addPath', [$this->folder.'/module', 'TheliaCMSModule']],
            ['addPath', [$this->folder.'/core', 'Other']],
        ]);

        $calls = $definition->getMethodCalls();

        self::assertSame(['addPath', [$this->folder.'/module', 'TheliaCMSModule']], $calls[1]);
        self::assertSame(['addPath', [$this->folder.'/bundle', 'TheliaCMSModule']], $calls[2]);
        self::assertSame('Other', $calls[3][1][1]);
        self::assertCount(4, $calls);
    }

    public function testATemplateTheModuleKeepsIsItsOwnAndOneThatMovedComesFromTheBundle(): void
    {
        $loader = new FilesystemLoader();

        foreach ($this->loaderWith([['addPath', [$this->folder.'/module', 'TheliaCMSModule']]])->getMethodCalls() as [, $arguments]) {
            $loader->addPath(...$arguments);
        }

        self::assertSame('module', $loader->getSourceContext('@TheliaCMSModule/front/kept.html.twig')->getCode());
        self::assertSame('bundle', $loader->getSourceContext('@TheliaCMSModule/front/moved.html.twig')->getCode());
    }

    public function testWithNoPathOfTheModuleYetTheBundleIsAddedLast(): void
    {
        $calls = $this->loaderWith([['addPath', [$this->folder.'/core', 'OpenStudioCms']]])->getMethodCalls();

        self::assertSame(['addPath', [$this->folder.'/bundle', 'TheliaCMSModule']], $calls[1]);
    }

    public function testWithoutTheLoaderNothingHappens(): void
    {
        $container = new ContainerBuilder();

        (new LegacyModuleTemplatesCompiler($this->folder.'/bundle'))->process($container);

        self::assertFalse($container->hasDefinition('twig.loader.native_filesystem'));
    }

    /**
     * @param list<array{0: string, 1: array<int, string>}> $calls
     */
    private function loaderWith(array $calls): Definition
    {
        $container = new ContainerBuilder();
        $definition = new Definition(FilesystemLoader::class);
        $definition->setMethodCalls($calls);
        $container->setDefinition('twig.loader.native_filesystem', $definition);

        (new LegacyModuleTemplatesCompiler($this->folder.'/bundle'))->process($container);

        return $container->getDefinition('twig.loader.native_filesystem');
    }
}

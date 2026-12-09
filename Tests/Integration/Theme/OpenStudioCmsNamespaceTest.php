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

namespace TheliaCMS\Tests\Integration\Theme;

use OpenStudio\CmsBundle\Tests\Support\BundleFiles;
use Thelia\Test\IntegrationTestCase;
use Twig\Environment;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

/**
 * On Thelia two namespaces read two folders: `@OpenStudioCms`, the one the templates of the core are named by on every
 * host, is the `templates/` folder of the bundle; `@TheliaCMSModule`, the one Thelia gives the module for its own
 * templates, is the `templates/` folder of the module. Neither serves the other's files.
 */
final class OpenStudioCmsNamespaceTest extends IntegrationTestCase
{
    public function testEachNamespaceIsOnItsOwnTemplatesFolder(): void
    {
        $bundle = realpath(BundleFiles::path('templates'));
        $module = realpath(\dirname(__DIR__, 3).'/templates');
        self::assertNotFalse($bundle);
        self::assertNotFalse($module);
        self::assertNotSame($bundle, $module);

        self::assertContains($bundle, $this->folders('OpenStudioCms'), '`@OpenStudioCms` is on the templates folder of the bundle.');
        self::assertContains($module, $this->folders('TheliaCMSModule'), '`@TheliaCMSModule` is on the templates folder of the module.');
        self::assertNotContains($module, $this->folders('OpenStudioCms'), '`@OpenStudioCms` does not read the module.');
        self::assertContains($bundle, $this->folders('TheliaCMSModule'), '`@TheliaCMSModule` reads the bundle after the module: 2.x fallback, deprecated until 4.0.');
    }

    public function testEachNameServesItsOwnFilesOnly(): void
    {
        $loader = $this->twig()->getLoader();
        $core = $loader->getSourceContext('@OpenStudioCms/front/consent.html.twig');
        $module = $loader->getSourceContext('@TheliaCMSModule/front/cms-item-preview.html.twig');

        self::assertSame(realpath(BundleFiles::path('templates/front/consent.html.twig')), realpath($core->getPath()));
        self::assertStringEndsWith('/templates/front/consent.html.twig', $core->getPath());
        self::assertSame(realpath(\dirname(__DIR__, 3).'/templates/front/cms-item-preview.html.twig'), realpath($module->getPath()));
        self::assertTrue($loader->exists('@TheliaCMSModule/front/consent.html.twig'), 'A template of the bundle is served by the name of the module: 2.x fallback, deprecated until 4.0.');
        self::assertFalse($loader->exists('@OpenStudioCms/front/cms-item-preview.html.twig'), 'A template of the module is not served by the name of the bundle.');
    }

    public function testAScreenOfTheCoreIsFoundUnderTheNewName(): void
    {
        self::assertTrue($this->twig()->getLoader()->exists('@OpenStudioCms/backOffice/default-twig/pages/list.html.twig'));
    }

    /**
     * @return list<string|false>
     */
    private function folders(string $namespace): array
    {
        $folders = [];

        foreach ($this->filesystemLoaders() as $loader) {
            foreach ($loader->getPaths($namespace) as $path) {
                $folders[] = realpath($path);
            }
        }

        return $folders;
    }

    /**
     * @return list<FilesystemLoader>
     */
    private function filesystemLoaders(): array
    {
        $loader = $this->twig()->getLoader();
        $loaders = $loader instanceof ChainLoader ? $loader->getLoaders() : [$loader];

        return array_values(array_filter($loaders, static fn (object $candidate): bool => $candidate instanceof FilesystemLoader));
    }

    private function twig(): Environment
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig;
    }
}

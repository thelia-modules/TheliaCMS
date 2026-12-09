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

use OpenStudio\CmsBundle\Tests\Contract\Theme\FrontThemeContract;
use OpenStudio\CmsBundle\Theme\FrontTheme;
use Thelia\Core\Template\Parser\ParserResolver;
use Thelia\Core\Template\TemplateDefinition;
use Thelia\Core\Template\TemplateHelperInterface;
use Thelia\Test\IntegrationTestCase;
use TheliaCMS\Theme\TheliaFrontTheme;

/**
 * The front theme on Thelia: the active front template of the shop, the
 * templates it inherits from, and the parser the core resolves for them.
 *
 * The contract runs on themes written under `templates/frontOffice/` of the
 * host, each naming the next as its parent, and removed after the test; the
 * shop is pointed at the first one for the length of the test, as the
 * transaction of the test puts it back.
 */
final class TheliaFrontThemeTest extends IntegrationTestCase
{
    use FrontThemeContract;
    use WritesFrontThemes;

    /** @var array<string, string> the directory name of each folder given, by its name */
    private array $directoryNames = [];

    protected function tearDown(): void
    {
        $this->forgetWrittenThemes();

        parent::tearDown();
    }

    protected function themeShipping(array $folders, bool $headingLooks = false): FrontTheme
    {
        $suffix = bin2hex(random_bytes(3));
        $this->directoryNames = [];

        foreach ($folders as $folder) {
            $this->directoryNames[$folder['name']] = 'cmsfx'.$suffix.'-'.$folder['name'];
        }

        $names = array_values($this->directoryNames);

        foreach ($folders as $index => $folder) {
            $parent = $names[$index + 1] ?? ($headingLooks ? 'flexy' : null);

            $this->writeTheme($names[$index], $parent, $folder['files']);
        }

        $this->activateTheme($names[0]);

        return $this->adapter();
    }

    protected function hostServesViewsByName(): bool
    {
        return true;
    }

    protected function pathOf(string $folder): string
    {
        return THELIA_TEMPLATE_DIR.'frontOffice/'.$this->directoryNames[$folder];
    }

    protected function namespacedTemplate(): array
    {
        return [
            'template' => '@OpenStudioCms/front/component-preview-refusal.html.twig',
            'context' => ['locale' => 'fr_FR', 'title' => 'Refused', 'problems' => ['First problem', 'Second problem']],
            'contains' => ['<title>Refused</title>', '<li>First problem</li>', '<li>Second problem</li>'],
        ];
    }

    protected function expectedComponentNamespace(): string
    {
        return 'Flexy';
    }

    public function testTheFlexyThemeOfTheShopIsReadWithTheTemplatesTheModuleGivesIt(): void
    {
        $this->activateTheme('flexy');
        $theme = $this->adapter();

        $helper = $this->getService(TemplateHelperInterface::class);
        $active = $helper->getActiveFrontTemplate();

        self::assertSame(
            array_map(static fn (TemplateDefinition $definition): string => $definition->getAbsolutePath(), [$active, ...array_values($active->getParentList() ?? [])]),
            $theme->directories(),
            'The folders are the active template then its parents, as the core lists them.',
        );
        self::assertStringEndsWith('/templates/frontOffice/flexy', $theme->directories()[0]);
        self::assertSame('Flexy', $theme->componentNamespace());
        self::assertTrue($theme->shipsHeadingLooks());
        self::assertSame('cmspage.html.twig', $theme->templateFile('cmspage'), 'The page template the module ships for Flexy.');
        self::assertNull($theme->templateFile('cmspage-nobody-ships-this'));
    }

    public function testTheHeadingsOfAThemeNamedLikeFlexyButNotInheritingFromItAreItsOwn(): void
    {
        $theme = $this->themeShipping([$this->folder('flexy')]);

        self::assertStringEndsWith('-flexy', $theme->directories()[0], 'The name is a suffix of the directory name only.');
        self::assertFalse($theme->shipsHeadingLooks());
    }

    public function testAThemeThatShipsNoIndexHasNoParserAndNoTemplate(): void
    {
        $theme = $this->themeShipping([['name' => 'child', 'files' => [$this->fixture('band').'.html.twig' => 'band']]]);

        self::assertNull($theme->templateFile($this->fixture('band')), 'The parser is the one that drives `index`, which every theme ships: with none, nothing is found.');
    }

    public function testAskingForAFileLeavesTheParserOfTheRequestAlone(): void
    {
        $theme = $this->themeShipping([$this->folder('child')]);
        $resolver = $this->getService(ParserResolver::class);
        $resolver->reset();

        $theme->templateFile('index');
        self::assertNull(ParserResolver::getCurrentParser(), 'Configuring the parser from a back-office screen would add the theme to its loader.');

        $theme->render('index.html.twig');
        self::assertNotNull(ParserResolver::getCurrentParser());
    }

    private function adapter(): TheliaFrontTheme
    {
        return new TheliaFrontTheme($this->getService(ParserResolver::class), $this->getService(TemplateHelperInterface::class));
    }

    /*
     * @param array<string, string> $files
     */
}

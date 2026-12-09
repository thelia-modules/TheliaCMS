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

namespace TheliaCMS\Theme;

use OpenStudio\CmsBundle\Theme\FrontTheme;
use Thelia\Core\Template\Exception\ResourceNotFoundException;
use Thelia\Core\Template\Parser\ParserResolver;
use Thelia\Core\Template\ParserInterface;
use Thelia\Core\Template\TemplateDefinition;
use Thelia\Core\Template\TemplateHelperInterface;

/**
 * The front theme of Thelia: the active front template, the templates it
 * inherits from, and the parser the core resolves for them.
 *
 * The core resolves a parser from the *active theme root*, so asking it for a
 * template the theme does not ship finds no parser at all and the request dies
 * with a 500. Probing the parser on `index`, a template every theme ships, then
 * asking it whether a file exists, is what lets a theme take over the layout of
 * a page or of a block while the module still works on a theme that knows
 * nothing about it.
 *
 * Not `readonly`: the parser is resolved once per request rather than once per
 * template, because configuring it appends the theme and module directories to
 * the template loader every time.
 */
final class TheliaFrontTheme implements FrontTheme
{
    /** The components of the Flexy theme, which its children inherit, are read as `@Flexy/…`. */
    private const string COMPONENT_NAMESPACE = 'Flexy';

    /** The directory name of the Flexy theme, which its children name as their parent. */
    private const string HEADING_LOOKS_THEME = 'flexy';

    private ?ParserInterface $parser = null;

    public function __construct(
        private readonly ParserResolver $parserResolver,
        private readonly TemplateHelperInterface $templateHelper,
    ) {
    }

    public function directories(): array
    {
        $theme = $this->templateHelper->getActiveFrontTemplate();

        return array_map(
            static fn (TemplateDefinition $template): string => $template->getAbsolutePath(),
            [$theme, ...array_values($theme->getParentList() ?? [])],
        );
    }

    /**
     * The parser that drives the theme is found the way the core finds it, the
     * first one able to render `index`, without going through
     * ParserResolver::getParser(), which also makes the parser found the
     * current one of the request and configures nothing: configuring the
     * shared Twig parser on the front theme adds the theme directories to the
     * loader of the back-office screens, which is where the page types screen
     * runs.
     */
    public function templateFile(string $name): ?string
    {
        $themePath = $this->templateHelper->getActiveFrontTemplate()->getAbsolutePath();

        foreach ($this->parserResolver->getParsers() as $parser) {
            if ($parser->supportTemplateRender($themePath, 'index')) {
                return $parser->supportTemplateRender($themePath, $name) ? $name.'.'.$parser->getFileExtension() : null;
            }
        }

        return null;
    }

    public function render(string $template, array $context = []): string
    {
        return $this->parser()->render($template, $context);
    }

    public function componentNamespace(): string
    {
        return self::COMPONENT_NAMESPACE;
    }

    public function shipsHeadingLooks(): bool
    {
        foreach ($this->directories() as $directory) {
            if (self::HEADING_LOOKS_THEME === basename(rtrim($directory, '/\\'))) {
                return true;
            }
        }

        return false;
    }

    /**
     * The route `flexy_view` of the theme serves a view by its name: the
     * template exists, and the theme does not declare it internal, which the
     * core answers with a 404. Asked the way the checker of a generated
     * document asked it before the port (ParserResolver::getParser()).
     */
    public function servesView(string $view): bool
    {
        try {
            $theme = $this->templateHelper->getActiveFrontTemplate();

            if (\in_array($view, $theme->getInternalViews(), true)) {
                return false;
            }

            $this->parserResolver->getParser($theme->getAbsolutePath(), $view);

            return true;
        } catch (ResourceNotFoundException) {
            return false;
        }
    }

    private function parser(): ParserInterface
    {
        if (null !== $this->parser) {
            return $this->parser;
        }

        $templateDefinition = $this->templateHelper->getActiveFrontTemplate();

        // 'index' is the one template a theme is guaranteed to ship, so it is a
        // safe probe for "which parser drives this theme".
        $parser = $this->parserResolver->getParser($templateDefinition->getAbsolutePath(), 'index');
        $parser->setTemplateDefinition($templateDefinition, true);

        return $this->parser = $parser;
    }
}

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

namespace TheliaCMS\Generation\Admin;

use FlexyBundle\Toolkit\StoryProviderInterface;
use OpenStudio\CmsBundle\Component\Admin\ToolkitAddresses;
use OpenStudio\UxShowcaseBundle\Access\ShowcaseAccessInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use TheliaCMS\Content\Section\FlexyShowcase;
use TheliaCMS\Content\Section\SectionPages;

/**
 * Where to see every section the generator can use: the page the module
 * hangs in the toolkit of the Flexy theme. The toolkit answers where the
 * kernel runs in debug or where the theme opens it (THEME_TOOLKIT, the same
 * rule as the controller of the toolkit), and only when the theme is there;
 * elsewhere there is nothing to link to.
 *
 * The page is a story of the toolkit (SectionStories), declared only when
 * the theme brings the stories of Flexy. A theme with a toolkit of its own
 * (a fork of Flexy from before them) answers the route but has no such page,
 * and reading SectionStories there would load an interface that does not
 * exist.
 *
 * Where the theme has no toolkit left (FlexyShowcase), the module gives its pages to the component showcase and the
 * links point there: the page of every section, and for a component the bare preview of that page at its section (the
 * showcase draws a page in a frame, which an anchor on its address would not scroll). They follow the access rule of
 * the showcase, not THEME_TOOLKIT, and are null where the showcase does not answer. A theme that still has its toolkit
 * keeps the links above.
 */
final readonly class ToolkitLink implements ToolkitAddresses
{
    private bool $storiesAvailable;

    private bool $showcasePages;

    public function __construct(
        private UrlGeneratorInterface $urls,
        #[Autowire('%kernel.debug%')]
        private bool $debug,
        ?bool $storiesAvailable = null,
        #[Autowire('%env(bool:default::THEME_TOOLKIT)%')]
        private bool $themeToolkit = false,
        private ?RequestStack $requests = null,
        private ?ShowcaseAccessInterface $access = null,
        ?bool $showcasePages = null,
    ) {
        $this->storiesAvailable = $storiesAvailable ?? interface_exists(StoryProviderInterface::class);
        $this->showcasePages = $showcasePages ?? FlexyShowcase::givesPagesToShowcase();
    }

    public function url(): ?string
    {
        if ($this->showcasePages) {
            return $this->showcaseAddress('ux_showcase_doc');
        }

        if (!($this->debug || $this->themeToolkit) || !$this->storiesAvailable) {
            return null;
        }

        try {
            return $this->urls->generate('toolkit_show', ['slug' => SectionPages::ALL_SECTIONS]);
        } catch (RouteNotFoundException) {
            return null;
        }
    }

    /**
     * The section of one component on that page. The page draws the
     * components offered to pages only: the caller links to it for those.
     * The anchor is the id `templates/front/sections/toolkit/all.html.twig`
     * gives the section.
     */
    public function component(string $name): ?string
    {
        $url = $this->showcasePages ? $this->showcaseAddress('ux_showcase_doc_preview') : $this->url();

        return null === $url ? null : $url.'#'.str_replace(':', '-', mb_strtolower($name));
    }

    /**
     * The page of every section in the showcase, or its bare preview. Null where the showcase is not registered in this
     * environment (no access service), has no request to judge, refuses it (it answers 404 to whoever it refuses), or
     * has not imported its routes.
     */
    private function showcaseAddress(string $route): ?string
    {
        $request = $this->requests?->getMainRequest();

        if (null === $request || null === $this->access || !$this->access->isGranted($request)) {
            return null;
        }

        try {
            return $this->urls->generate($route, ['library' => FlexyShowcase::LIBRARY, 'slug' => SectionPages::ALL_SECTIONS]);
        } catch (RouteNotFoundException|MissingMandatoryParametersException|InvalidParameterException) {
            return null;
        }
    }
}

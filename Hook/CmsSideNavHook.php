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

namespace TheliaCMS\Hook;

use OpenStudio\CmsBundle\Http\Admin\AdminNavigation;
use OpenStudio\CmsBundle\Http\Admin\NavigationEntry;
use OpenStudio\CmsBundle\Locale\TranslationDomain;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\AdministratorAccess;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Thelia\Core\Event\Hook\HookRenderEvent;
use Thelia\Core\Hook\BaseHook;
use Thelia\Core\Security\Resource\AdminResources;
use Thelia\Core\Template\Parser\ParserResolver;
use TheliaCMS\TheliaCMS;
use Twig\Environment;

/**
 * Adds the "CMS" section to the back-office sidebar.
 *
 * Dependencies are injected through the constructor: with #[Required] setters
 * the hook renders empty without ever reporting an error.
 */
class CmsSideNavHook extends BaseHook
{
    /**
     * The folder and content screens of the shop, linked from this section
     * since it replaces the folder section of the theme.
     *
     * @var list<string>
     */
    private const array FOLDER_PATHS = ['/admin/folder', '/admin/content'];

    /**
     * The entries drawn before the folders of the shop, which come right after the header zone.
     *
     * @var list<string>
     */
    private const array BEFORE_FOLDERS = ['pages', 'page-templates', 'tags', 'header-zone'];

    public function __construct(
        private readonly AdministratorAccess $access,
        private readonly Environment $twig,
        private readonly CmsSettings $settings,
        private readonly AdminNavigation $navigation,
        // Read on every rendering: BaseHook keeps the first request it is given.
        private readonly RequestStack $requests,
        ?EventDispatcherInterface $dispatcher = null,
        ?ParserResolver $parserResolver = null,
    ) {
        parent::__construct($dispatcher, $parserResolver);
    }

    public static function getSubscribedHooks(): array
    {
        return [
            'main.in-top-menu-items' => [
                ['type' => 'back', 'method' => 'onMainInTopMenuItems'],
            ],
        ];
    }

    public function onMainInTopMenuItems(HookRenderEvent $event): void
    {
        $maySeePages = $this->access->isGranted(CmsResources::PAGE, AccessLevel::View);

        // The folders used to have a section of their own: a profile allowed on
        // them and on nothing of the CMS still finds them here.
        if (!$maySeePages && !$this->access->isGranted(AdminResources::FOLDER, AccessLevel::View)) {
            return;
        }

        $entries = $this->navigation->entries();

        // Rendered through the Twig environment rather than BaseHook::render():
        // the parser only knows the module template directories registered for
        // the *active* template, so a namespaced name is the reliable form.
        // The scripts and site styles screens are not offered: they are closed
        // by CmsAdminGuard, which says why.
        $event->add($this->twig->render('@TheliaCMSModule/backOffice/default-twig/side-nav.html.twig', [
            'entries_before_folders' => array_values(array_filter($entries, static fn (NavigationEntry $entry): bool => \in_array($entry->key, self::BEFORE_FOLDERS, true))),
            'entries_after_folders' => array_values(array_filter($entries, static fn (NavigationEntry $entry): bool => !\in_array($entry->key, self::BEFORE_FOLDERS, true))),
            'is_active' => $this->navigation->onASection() || $this->isOnAFolderScreen(),
            // On a showcase site the content *is* the site, so its section comes
            // before the shop ones. The sidebar is a flex column, so ordering it
            // is a matter of one property rather than of a theme override.
            'is_first' => $this->settings->isShowcase(),
            'section_label' => $this->trans('CMS', [], TranslationDomain::NAME),
            'folders_label' => $this->trans('Folders', [], TheliaCMS::DOMAIN_NAME),
        ]));
    }

    /**
     * Whether the screen on display is one of the folder and content screens of the shop, linked from this section.
     * Matched the way the theme matches its own folder section, as a prefix: the folder screens answer on
     * `/admin/folders` and `/admin/folder/...`.
     */
    private function isOnAFolderScreen(): bool
    {
        $path = (string) $this->requests->getMainRequest()?->getPathInfo();

        foreach (self::FOLDER_PATHS as $folderPath) {
            if (str_starts_with($path, $folderPath)) {
                return true;
            }
        }

        return false;
    }
}

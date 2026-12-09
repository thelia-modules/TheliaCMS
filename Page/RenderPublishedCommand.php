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

namespace TheliaCMS\Page;

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Catalogue\Storage\ItemContentRows;
use OpenStudio\CmsBundle\Content\Editing\ContentWriter;
use OpenStudio\CmsBundle\Content\Editing\PublishedRendering;
use OpenStudio\CmsBundle\Content\Kind\ContentKinds;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TheliaCMS\Catalogue\Admin\ContentTargets;
use TheliaCMS\Http\ConsoleRequest;

/**
 * Renders what is online again from the published documents.
 *
 * The published HTML is written when a page is published: a change of the
 * module since (the `sizes` of the images, the markup of a section) reaches a
 * page only at its next publication. This brings what is online up to date at
 * once, without publishing anything: the drafts, the kept versions, the date
 * of the publication, the activity log and the checks of a publication are left
 * as they are, and a page that renders the same is not written. The cache of a
 * page that changed is purged the way a publication purges it.
 *
 * It is the published counterpart of `thelia_cms:render`, which does the same
 * for the drafts.
 *
 * `--page` names pages; `--all` is every page and every content of the
 * catalogue (products, categories, brands, folders, contents) that is online.
 * `--dry-run` counts what would change and writes nothing.
 */
#[AsCommand(
    name: 'thelia_cms:render-published',
    description: 'Renders what is online again from the published documents, without publishing anything.',
)]
final class RenderPublishedCommand extends Command
{
    public function __construct(
        private readonly CmsPageWriter $pages,
        private readonly ContentWriter $content,
        private readonly ContentTargets $targets,
        private readonly ConsoleRequest $request,
        private readonly ContentKinds $kinds,
        private readonly ItemContentRows $itemContents,
        private readonly PageContentRows $contents,
        private readonly PageRows $rows,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('page', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'A page to render, by id. Repeatable.')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Every page that is not in the bin, and every content of the catalogue, that is online.')
            ->addOption('locale', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Restricts to these locales. Defaults to every locale that is online.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Counts what would change, and writes nothing.')
            ->addOption('url', null, InputOption::VALUE_REQUIRED, 'The address of the shop the links of a page point at, over the url_site setting.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        /** @var list<string> $pageIds */
        $pageIds = $input->getOption('page');
        /** @var list<string> $locales */
        $locales = $input->getOption('locale');
        $all = (bool) $input->getOption('all');
        $dryRun = (bool) $input->getOption('dry-run');
        $url = $input->getOption('url');

        if ([] === $pageIds && !$all) {
            $io->error('Name the pages with --page, or ask for everything that is online with --all.');

            return Command::INVALID;
        }

        $rendered = 0;
        $unchanged = 0;
        $kept = [];
        $failed = [];

        // A page and a content of the catalogue are told apart by their label.
        $work = [];

        foreach ($this->pages($pageIds) as $pageId) {
            foreach ($this->pageLocales($pageId, $locales) as $locale) {
                $label = \sprintf('page #%d %s', $pageId, $locale);
                $work[] = [$label, fn (): PublishedRendering => $this->pages->renderPublishedAgain($pageId, $locale, !$dryRun)];
            }
        }

        if ($all) {
            foreach ($this->itemLocales($locales) as [$type, $id, $locale]) {
                $label = \sprintf('%s #%d %s', $type->value, $id, $locale);
                $work[] = [$label, fn (): PublishedRendering => $this->content->renderPublishedAgain($this->targets->forItemKey($type, $id, $locale), !$dryRun)];
            }
        }

        if ([] === $work) {
            $io->warning('Nothing online matched.');

            return Command::SUCCESS;
        }

        foreach ($work as [$label, $render]) {
            try {
                match ($this->request->around($render, \is_string($url) ? $url : null)) {
                    PublishedRendering::Rendered => $this->changed($io, $label, $rendered, $dryRun),
                    PublishedRendering::Unchanged, PublishedRendering::NotOnline => ++$unchanged,
                    PublishedRendering::KeptForCustomCode => $kept[] = \sprintf('%s: its custom code would be taken out; publish it again from the back office with the right to custom code', $label),
                };
            } catch (\Throwable $throwable) {
                $failed[] = \sprintf('%s: %s', $label, $throwable->getMessage());
            }
        }

        foreach (['Kept as they are' => $kept, 'Failed' => $failed] as $heading => $lines) {
            if ([] !== $lines) {
                $io->section($heading);
                $io->listing($lines);
            }
        }

        $io->success(\sprintf(
            '%d online version(s) %s, %d unchanged.%s',
            $rendered,
            $dryRun ? 'would change' : 'rendered again',
            $unchanged,
            [] === $kept && [] === $failed ? '' : \sprintf(' %d kept, %d failed.', \count($kept), \count($failed)),
        ));

        return [] === $failed ? Command::SUCCESS : Command::FAILURE;
    }

    private function changed(SymfonyStyle $io, string $label, int &$rendered, bool $dryRun): void
    {
        ++$rendered;

        if ($dryRun) {
            $io->writeln('  '.$label);
        }
    }

    /**
     * @param list<string> $pageIds
     *
     * @return list<int>
     */
    private function pages(array $pageIds): array
    {
        $ids = $this->rows->idsOutOfTheBin(array_map('intval', $pageIds));

        // Every page leaves out the hidden contents whose kind no active module declares: a module that is off is no failure.
        return [] === $pageIds ? array_values(array_filter($ids, function (int $id): bool {
            $page = $this->rows->find($id);

            return null !== $page && !$this->kinds->isOrphan($page);
        })) : $ids;
    }

    /**
     * The locales a page is online in.
     *
     * @param list<string> $wanted
     *
     * @return list<string>
     */
    private function pageLocales(int $pageId, array $wanted): array
    {
        return $this->contents->localesWithPublishedDocument($pageId, $wanted);
    }

    /**
     * @param list<string> $wanted
     *
     * @return list<array{0: CatalogueItemType, 1: int, 2: string}>
     */
    private function itemLocales(array $wanted): array
    {
        $rows = [];

        foreach ($this->itemContents->withPublishedDocument($wanted) as $key) {
            $type = CatalogueItemType::tryFrom($key->kind);

            if (null !== $type) {
                $rows[] = [$type, $key->id, $key->locale];
            }
        }

        return $rows;
    }
}

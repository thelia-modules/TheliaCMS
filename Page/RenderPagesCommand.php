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

use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\DraftRendering;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TheliaCMS\Http\ConsoleRequest;

/**
 * Renders drafts again from their documents, without publishing them.
 *
 * The HTML of a draft is written when the draft is saved: a change of the
 * module or of the theme since — the classes a theme gives free text, the
 * markup of a component — reaches a page only at its next save. This brings
 * every draft up to date at once; what is online moves when the page is
 * published, here or with `thelia_cms:publish`.
 *
 * A draft holding custom code its new rendering would lose is left alone and
 * listed: the command runs with nobody's right to it.
 */
#[AsCommand(
    name: 'thelia_cms:render',
    description: 'Renders the drafts of CMS pages again from their documents, without publishing them.',
)]
final class RenderPagesCommand extends Command
{
    public function __construct(
        private readonly CmsPageWriter $writer,
        private readonly ConsoleRequest $request,
        private readonly PageContentRows $contents,
        private readonly PageRows $rows,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('page', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'A page to render, by id. Repeatable.')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Every page that is not in the bin.')
            ->addOption('locale', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Restricts to these locales. Defaults to every locale the page has a draft in.')
            ->addOption('url', null, InputOption::VALUE_REQUIRED, 'The address of the shop the links of a page point at, over the url_site setting.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        /** @var list<string> $pageIds */
        $pageIds = $input->getOption('page');
        /** @var list<string> $locales */
        $locales = $input->getOption('locale');
        $url = $input->getOption('url');

        if ([] === $pageIds && !$input->getOption('all')) {
            $io->error('Name the pages with --page, or ask for every page with --all.');

            return Command::INVALID;
        }

        $pages = $this->pages($pageIds);

        if ([] === $pages) {
            $io->warning('No page matched.');

            return Command::SUCCESS;
        }

        $rendered = 0;
        $unchanged = 0;
        $kept = [];
        $failed = [];

        foreach ($pages as $pageId) {
            foreach ($this->localesOf($pageId, $locales) as $locale) {
                try {
                    match ($this->request->around(fn (): DraftRendering => $this->writer->renderDraftAgain($pageId, $locale), \is_string($url) ? $url : null)) {
                        DraftRendering::Rendered => ++$rendered,
                        DraftRendering::Unchanged, DraftRendering::NoDraft, DraftRendering::ChangedMeanwhile => ++$unchanged,
                        DraftRendering::KeptForCustomCode => $kept[] = \sprintf('#%d %s: its custom code would be taken out; save it from the back office with the right to custom code', $pageId, $locale),
                    };
                } catch (\Throwable $throwable) {
                    $failed[] = \sprintf('#%d %s: %s', $pageId, $locale, $throwable->getMessage());
                }
            }
        }

        foreach (['Kept as they are' => $kept, 'Failed' => $failed] as $heading => $lines) {
            if ([] !== $lines) {
                $io->section($heading);
                $io->listing($lines);
            }
        }

        $io->success(\sprintf(
            '%d draft(s) rendered again, %d unchanged.%s',
            $rendered,
            $unchanged,
            [] === $kept && [] === $failed ? '' : \sprintf(' %d kept, %d failed.', \count($kept), \count($failed)),
        ));

        return [] === $failed ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * @param list<string> $pageIds
     *
     * @return list<int>
     */
    private function pages(array $pageIds): array
    {
        return $this->rows->idsOutOfTheBin(array_map('intval', $pageIds));
    }

    /**
     * @param list<string> $wanted
     *
     * @return list<string>
     */
    private function localesOf(int $pageId, array $wanted): array
    {
        return $this->contents->localesWithDraft($pageId, $wanted);
    }
}

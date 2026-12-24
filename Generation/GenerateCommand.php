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

namespace TheliaCMS\Generation;

use OpenStudio\CmsBundle\Catalogue\CatalogueItem;
use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;
use OpenStudio\CmsBundle\Catalogue\ItemContentRepository;
use OpenStudio\CmsBundle\Catalogue\ItemFields;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\Editing\ContentWriter;
use OpenStudio\CmsBundle\Content\Editing\TranslationFreshness;
use OpenStudio\CmsBundle\Content\Editing\TranslationSource;
use OpenStudio\CmsBundle\Content\ProvenanceMark;
use OpenStudio\CmsBundle\Generation\Admin\TranslationSources;
use OpenStudio\CmsBundle\Generation\Brief;
use OpenStudio\CmsBundle\Generation\GenerationException;
use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\GenerationTarget;
use OpenStudio\CmsBundle\Generation\GenerationTargets;
use OpenStudio\CmsBundle\Generation\PageGenerator;
use OpenStudio\CmsBundle\Page\Admin\CmsPageAdminRepository;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Thelia\Domain\Ai\AiEffort;
use TheliaCMS\Catalogue\Admin\ContentTargets;
use TheliaCMS\Catalogue\CatalogueItems;
use TheliaCMS\Http\ConsoleRequest;

/**
 * Writes the draft of a page, or the document of an item of the catalogue,
 * from a brief, from the command line: what a script, a demo, a test of the
 * real API or the evaluation of the generator uses. Publishing stays a
 * separate step, through `thelia_cms:publish`.
 */
#[AsCommand(
    name: 'thelia_cms:generate',
    description: 'Writes the draft of a CMS page or the document of a catalogue item from a brief, or a language from another, with the generator.',
)]
final class GenerateCommand extends Command
{
    public function __construct(
        private readonly PageGenerator $generator,
        private readonly CmsPageWriter $writer,
        private readonly ConsoleRequest $request,
        private readonly GenerationTargets $targets,
        private readonly CatalogueItems $items,
        private readonly ItemContentRepository $itemContents,
        private readonly ContentWriter $contentWriter,
        private readonly ContentTargets $contentTargets,
        private readonly TranslationSources $translationSources,
        private readonly TranslationFreshness $freshness,
        private readonly PageRows $pageRows,
        private readonly PageContentRows $pageContents,
        private readonly CmsPageAdminRepository $pages,
        private readonly ItemFields $itemFields,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('page', null, InputOption::VALUE_REQUIRED, 'The page to write, by id.')
            ->addOption('item', null, InputOption::VALUE_REQUIRED, 'The item of the catalogue to write the document of, as <type>:<id> (product, category, content, folder or dealer), instead of a page.')
            ->addOption('locale', null, InputOption::VALUE_REQUIRED, 'The language of the page, such as fr_FR.')
            ->addOption('brief', null, InputOption::VALUE_REQUIRED, 'The brief, or a path to a file holding it.')
            ->addOption('revise', null, InputOption::VALUE_NONE, 'Reads the brief as a change asked on the document the page holds.')
            ->addOption('translate-from', null, InputOption::VALUE_REQUIRED, 'Writes the language from the draft the target holds in this one, such as fr_FR. Takes no brief.')
            ->addOption('effort', null, InputOption::VALUE_REQUIRED, \sprintf('The effort of this call (%s), sent over the one of the AI settings of Thelia.', implode(', ', array_column(AiEffort::cases(), 'value'))))
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Prints the document and saves nothing.')
            ->addOption('url', null, InputOption::VALUE_REQUIRED, 'The address of the shop the links of the page point at, over the url_site setting.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $pageId = (int) $input->getOption('page');
        $itemOption = (string) $input->getOption('item');
        $locale = (string) $input->getOption('locale');
        $briefOption = (string) $input->getOption('brief');
        $sourceLocale = (string) $input->getOption('translate-from');
        $effort = $input->getOption('effort');
        $url = $input->getOption('url');
        $url = \is_string($url) ? $url : null;

        if (($pageId > 0) === ('' !== $itemOption) || '' === $locale || ('' === $briefOption) === ('' === $sourceLocale)) {
            $io->error('Name the page with --page or the item with --item, the language with --locale, and either the brief with --brief or the language to write from with --translate-from.');

            return Command::INVALID;
        }

        if (null !== $effort && null === AiEffort::tryFrom((string) $effort)) {
            $io->error(\sprintf('The effort is one of: %s.', implode(', ', array_column(AiEffort::cases(), 'value'))));

            return Command::INVALID;
        }

        if ('' !== $itemOption) {
            $item = $this->item($itemOption, $locale, $url);

            if (null === $item) {
                $io->error(\sprintf('No item %s: name it as <type>:<id>, the type being one of product, category, content or folder.', $itemOption));

                return Command::FAILURE;
            }

            $pageId = 0;
            $target = $this->targets->forItem($item);
        } else {
            $stored = $this->pageRows->find($pageId);

            if (null === $stored || null !== $stored->deletedAt) {
                $io->error(\sprintf('No page #%d.', $pageId));

                return Command::FAILURE;
            }

            $item = null;
            $target = $this->targets->forPage($pageId, $locale);
        }

        // Read before the model writes: the translation is later compared with
        // the source as it was when it was read.
        $source = '' === $sourceLocale ? null : $this->translationSource($sourceLocale, $pageId, $item);

        try {
            $request = $this->generationRequest($input, $target, $locale, $briefOption, $sourceLocale, $source, $pageId, $item);
        } catch (\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        if (\is_string($effort)) {
            $request = $request->withEffort($effort);
        }

        try {
            $result = $this->generator->generate($request);
        } catch (GenerationException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->writeln($result->document->toJson());

        if (null !== $result->fields) {
            $io->writeln(json_encode($result->fields, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR));
        }

        if ([] !== $result->seo) {
            $io->writeln(json_encode($result->seo, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR));
        }

        if (null !== $result->header) {
            $io->writeln(json_encode($result->header->words(), \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR));
        }

        $io->newLine();
        // One line whatever the width of the terminal: `compare-runs` reads
        // the cost of a run from it, and SymfonyStyle wraps a comment at 80
        // columns when the output is not a terminal.
        $output->writeln(\sprintf(
            '<comment>// %s, %d turn(s), %d in / %d out tokens (%d cached), %.4f USD, %.1f s</comment>',
            $result->model,
            $result->turns,
            $result->usage->inputTokens,
            $result->usage->outputTokens,
            $result->usage->cacheReadTokens,
            $result->costUsd,
            $result->durationMs / 1000,
        ));

        if ([] !== $result->leftOut) {
            $io->warning(['The page leaves out part of what the brief asked:', ...$result->leftOut]);
        }

        if ($input->getOption('dry-run')) {
            return Command::SUCCESS;
        }

        if (null !== $item) {
            $this->request->around(function () use ($item, $result, $sourceLocale, $source): void {
                $contentTarget = $this->contentTargets->forItem($item);
                // The draft the answer replaces is kept first: it can be put back.
                $this->contentWriter->keepDraft($contentTarget);
                $this->contentWriter->saveContent($contentTarget, $result->document, ProvenanceMark::encode($result->provenance?->toArray()));

                if (null !== $source) {
                    $this->freshness->record($contentTarget, $sourceLocale, $source);
                }

                if (null !== $result->fields && [] !== $result->fields) {
                    $this->itemFields->saveDraft($item->type, $item->id, $item->locale, $result->fields);
                }
            }, $url);
            $io->success(\sprintf('Draft of %s #%d saved in %s.', $item->type->value, $item->id, $locale));

            return Command::SUCCESS;
        }

        $this->request->around(function () use ($pageId, $locale, $result, $sourceLocale, $source): void {
            // A page that is not there fails with nothing written, before the first write.
            if (((null !== $result->fields && [] !== $result->fields) || [] !== $result->seo) && null === $this->pages->findOutOfTheBin($pageId)) {
                throw new \LogicException(\sprintf('No page #%d.', $pageId));
            }

            $contentTarget = $this->contentTargets->forPage($pageId, $locale);
            // The draft the answer replaces is kept first: it can be put back.
            $this->contentWriter->keepDraft($contentTarget);
            $this->writer->saveContent($pageId, $locale, $result->document, ProvenanceMark::encode($result->provenance?->toArray()));

            if (null !== $source) {
                $this->freshness->record($contentTarget, $sourceLocale, $source);
            }

            if (null !== $result->fields && [] !== $result->fields) {
                $this->writer->saveFields($pageId, $locale, $result->fields);
            }

            if ([] !== $result->seo) {
                $this->writer->saveSeo($pageId, $locale, $result->seo);
            }

            // Only the columns the page holds nothing in, and an address only
            // where the language has none.
            if (null !== $result->header) {
                $this->writer->saveTranslatedHeader($pageId, $locale, $result->header);
            }
        }, $url);
        $io->success(\sprintf('Draft of page #%d saved in %s. Publish it with thelia_cms:publish --page %d.', $pageId, $locale, $pageId));

        return Command::SUCCESS;
    }

    /**
     * @throws \InvalidArgumentException when there is nothing to revise or to translate from
     */
    private function generationRequest(
        InputInterface $input,
        GenerationTarget $target,
        string $locale,
        string $briefOption,
        string $sourceLocale,
        ?TranslationSource $source,
        int $pageId,
        ?CatalogueItem $item,
    ): GenerationRequest {
        if ('' !== $sourceLocale) {
            return GenerationRequest::translation($target, $locale, $source->document ?? new Document([]), $sourceLocale, 0 === $pageId ? null : $this->translationSources->pageHeader($pageId, $sourceLocale));
        }

        $brief = new Brief(is_file($briefOption) ? (string) file_get_contents($briefOption) : $briefOption);

        if (!$input->getOption('revise')) {
            return GenerationRequest::fromBrief($target, $locale, $brief);
        }

        $current = null !== $item
            ? $this->itemContents->draftDocument($item->type, $item->id, $locale)
            : Document::fromJson($this->pageContents->find($pageId, $locale)?->draftDocument);

        if (null === $current) {
            throw new \InvalidArgumentException('The target holds no document to revise in this language.');
        }

        return GenerationRequest::revision($target, $locale, $current, $brief);
    }

    private function translationSource(string $sourceLocale, int $pageId, ?CatalogueItem $item): ?TranslationSource
    {
        return null !== $item
            ? $this->translationSources->itemSource($item->type, $item->id, $sourceLocale)
            : $this->translationSources->pageSource($pageId, $sourceLocale);
    }

    /**
     * Read inside a made-up request: the address of an item is built by the
     * URL service, which has none on the command line.
     */
    private function item(string $option, string $locale, ?string $url): ?CatalogueItem
    {
        if (1 !== preg_match('/^([a-z]+):(\d+)$/', $option, $match)) {
            return null;
        }

        $type = CatalogueItemType::tryFrom($match[1]);

        if (null === $type) {
            return null;
        }

        return $this->request->around(fn (): ?CatalogueItem => $this->items->find($type, (int) $match[2], $locale), $url);
    }
}

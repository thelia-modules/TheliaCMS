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

namespace TheliaCMS\Page\Document;

use OpenStudio\CmsBundle\Page\Document\PageDocuments;
use OpenStudio\CmsBundle\Page\Document\PageDocumentText;
use OpenStudio\CmsBundle\Page\Document\StoredPageDocument;
use OpenStudio\CmsBundle\Storage\StoredTime;
use TheliaCMS\Model\CmsPageDocument;
use TheliaCMS\Model\CmsPageDocumentI18n;
use TheliaCMS\Model\CmsPageDocumentI18nQuery;
use TheliaCMS\Model\CmsPageDocumentQuery;

/**
 * The files of the pages in the tables of the module, through Propel: the
 * models spell out four-byte characters on the way in and read them back on
 * the way out (EncodesSupplementaryCharacters), so the core never sees the
 * stored form.
 */
final readonly class PropelPageDocuments implements PageDocuments
{
    public function ofPage(int $pageId): array
    {
        $documents = CmsPageDocumentQuery::create()
            ->filterByPageId($pageId)
            ->orderByPosition()
            ->orderById()
            ->find();

        $texts = $this->textsOf(array_map(static fn (CmsPageDocument $document): int => (int) $document->getId(), iterator_to_array($documents, false)));

        $list = [];

        foreach ($documents as $document) {
            $list[] = $this->stored($document, $texts[(int) $document->getId()] ?? []);
        }

        return $list;
    }

    public function find(int $documentId): ?StoredPageDocument
    {
        $document = CmsPageDocumentQuery::create()->findPk($documentId);

        return null === $document ? null : $this->stored($document, $this->textsOf([$documentId])[$documentId] ?? []);
    }

    public function add(int $pageId, string $file, string $originalName, string $mimeType, int $size, int $position, array $texts = []): int
    {
        $now = StoredTime::now();
        $document = (new CmsPageDocument())
            ->setPageId($pageId)
            ->setFile($file)
            ->setOriginalName($originalName)
            ->setMimeType($mimeType)
            ->setSize($size)
            ->setPosition($position)
            ->setCreatedAt($now)
            ->setUpdatedAt($now);

        foreach ($texts as $locale => $text) {
            $document->addCmsPageDocumentI18n(
                (new CmsPageDocumentI18n())
                    ->setLocale($locale)
                    ->setTitle($text->title)
                    ->setDescription($text->description)
            );
        }

        $document->save();

        return (int) $document->getId();
    }

    public function describe(int $documentId, string $locale, PageDocumentText $text): void
    {
        if (null === CmsPageDocumentQuery::create()->findPk($documentId)) {
            return;
        }

        $translation = CmsPageDocumentI18nQuery::create()->filterById($documentId)->filterByLocale($locale)->findOne()
            ?? (new CmsPageDocumentI18n())->setId($documentId)->setLocale($locale);

        $translation->setTitle($text->title)->setDescription($text->description)->save();
    }

    public function reposition(array $positions): void
    {
        if ([] === $positions) {
            return;
        }

        $now = StoredTime::now();

        foreach (CmsPageDocumentQuery::create()->filterById(array_keys($positions))->find() as $document) {
            $position = $positions[(int) $document->getId()];

            if ($position !== (int) $document->getPosition()) {
                $document->setPosition($position)->setUpdatedAt($now)->save();
            }
        }
    }

    public function delete(int $documentId): void
    {
        CmsPageDocumentQuery::create()->findPk($documentId)?->delete();
    }

    /**
     * @param list<int> $documentIds
     *
     * @return array<int, array<string, PageDocumentText>>
     */
    private function textsOf(array $documentIds): array
    {
        if ([] === $documentIds) {
            return [];
        }

        $texts = [];

        foreach (CmsPageDocumentI18nQuery::create()->filterById($documentIds)->orderByLocale()->find() as $translation) {
            $texts[(int) $translation->getId()][(string) $translation->getLocale()] = new PageDocumentText($translation->getTitle(), $translation->getDescription());
        }

        return $texts;
    }

    /**
     * @param array<string, PageDocumentText> $texts
     */
    private function stored(CmsPageDocument $document, array $texts): StoredPageDocument
    {
        return new StoredPageDocument(
            id: (int) $document->getId(),
            pageId: (int) $document->getPageId(),
            file: (string) $document->getFile(),
            originalName: (string) $document->getOriginalName(),
            mimeType: (string) $document->getMimeType(),
            size: (int) $document->getSize(),
            position: (int) $document->getPosition(),
            texts: $texts,
        );
    }
}

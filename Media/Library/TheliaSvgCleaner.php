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

namespace TheliaCMS\Media\Library;

use OpenStudio\CmsBundle\Media\Library\CleanedSvg;
use OpenStudio\CmsBundle\Media\Library\RemoteStyleReferences;
use OpenStudio\CmsBundle\Media\Library\SvgChange;
use OpenStudio\CmsBundle\Media\Library\SvgChangeKind;
use OpenStudio\CmsBundle\Media\Library\SvgCleaner;
use OpenStudio\CmsBundle\Media\Library\UnreadableSvgException;
use OpenStudio\CmsBundle\Media\Library\UnreadableSvgReason;
use TheliaLibrary\Exception\UnreadableSvgException as LibraryUnreadableSvgException;
use TheliaLibrary\Service\Svg\SvgChange as LibrarySvgChange;
use TheliaLibrary\Service\Svg\SvgSanitizerInterface;

/**
 * The cleaning of a drawing by the sanitizer of TheliaLibrary.
 */
final readonly class TheliaSvgCleaner implements SvgCleaner
{
    public function __construct(
        private SvgSanitizerInterface $sanitizer,
        private RemoteStyleReferences $remoteStyleReferences = new RemoteStyleReferences(),
    ) {
    }

    public function clean(string $document): CleanedSvg
    {
        // The library rewrites some remote styles on its own terms: the core takes them out first, the library cleans what is left.
        return $this->remoteStyleReferences->cleanWith($document, $this->sanitize(...));
    }

    private function sanitize(string $document): CleanedSvg
    {
        try {
            $sanitized = $this->sanitizer->sanitize($document);
        } catch (LibraryUnreadableSvgException $exception) {
            throw new UnreadableSvgException(UnreadableSvgReason::from($exception->reason->value), $exception);
        }

        return new CleanedSvg(
            $sanitized->content,
            array_map(
                static fn (LibrarySvgChange $change): SvgChange => new SvgChange(SvgChangeKind::from($change->kind->value), $change->subject),
                $sanitized->changes,
            ),
            $sanitized->width,
            $sanitized->height,
        );
    }
}

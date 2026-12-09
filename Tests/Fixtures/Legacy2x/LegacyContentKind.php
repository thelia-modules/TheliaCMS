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

namespace TheliaCMS\Tests\Fixtures\Legacy2x;

use TheliaCMS\Content\Kind\ContentKind;

/**
 * A kind of content as a module written for 2.x declares it: it names the old interface.
 */
final readonly class LegacyContentKind implements ContentKind
{
    public function __construct(private string $code = 'legacy2x')
    {
    }

    public function code(): string
    {
        return $this->code;
    }

    public function backUrl(int $contentId, string $locale): string
    {
        return '/admin';
    }

    public function backLabel(): string
    {
        return 'Back';
    }

    public function publishHint(): string
    {
        return 'Publish';
    }

    public function onlineMessage(): string
    {
        return 'Online';
    }

    public function notAPage(): string
    {
        return 'Not a page';
    }

    public function notes(int $contentId, string $locale): array
    {
        return [];
    }

    public function cacheTags(int $contentId): array
    {
        return [];
    }

    public function activityName(): string
    {
        return 'Legacy 2x content';
    }

    public function deletionRefusal(): ?string
    {
        return null;
    }
}

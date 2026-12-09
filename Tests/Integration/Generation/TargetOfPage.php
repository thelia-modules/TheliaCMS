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

namespace TheliaCMS\Tests\Integration\Generation;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Generation\GenerationTarget;
use OpenStudio\CmsBundle\Page\PageTypeDetails;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Page\PropelPageRows;

/**
 * The generation target of a page a test created, read from the table the way the screens read it: the page and its
 * texts in the language, with no type, no field and no model document unless the test gives them.
 */
final class TargetOfPage
{
    /**
     * @param array<string, int|float|string|bool|null> $fieldValues
     */
    public static function of(CmsPage|int $page, string $locale, ?PageTypeDetails $typeDetails = null, array $fieldValues = [], ?Document $modelDocument = null): GenerationTarget
    {
        $id = $page instanceof CmsPage ? (int) $page->getId() : $page;
        $rows = new PropelPageRows();

        return GenerationTarget::page($rows->find($id) ?? throw new \LogicException(\sprintf('No page #%d.', $id)), $rows->textsIn($id, $locale), $typeDetails, $fieldValues, $modelDocument);
    }
}

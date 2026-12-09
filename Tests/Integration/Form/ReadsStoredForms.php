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

namespace TheliaCMS\Tests\Integration\Form;

use OpenStudio\CmsBundle\Form\Storage\StoredForm;
use TheliaCMS\Form\PropelFormRows;

/**
 * A form as the port of the storage reads it, for a test that wrote it through the writer or the port.
 */
trait ReadsStoredForms
{
    protected function storedForm(int $id): StoredForm
    {
        return (new PropelFormRows())->form($id) ?? throw new \LogicException(\sprintf('No form #%d.', $id));
    }
}

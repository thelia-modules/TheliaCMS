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

namespace TheliaCMS\Compat;

use OpenStudio\CmsBundle\Content\Kind\ContentKind;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Form\SubmissionCheckEvent;
use OpenStudio\CmsBundle\Generation\Tool\GeneratorTools;
use OpenStudio\CmsBundle\ImportExport\SiteExporter;
use OpenStudio\CmsBundle\ImportExport\SiteImporter;
use OpenStudio\CmsBundle\Media\Svg\Optimization\SvgOptimizationLevel;
use OpenStudio\CmsBundle\Page\Kind\KindContents;
use OpenStudio\CmsBundle\Page\PageImage;
use OpenStudio\CmsBundle\Page\PublishedPage;
use OpenStudio\CmsBundle\Partial\PartialRegistry;
use OpenStudio\CmsBundle\Theme\Place\PlaceWriter;

/**
 * What a theme or a module written for TheliaCMS 2.x names and this module keeps answering to, deprecated, until 4.0.
 *
 * The five classes the README of 2.43.1 documents are aliased by the files at their old paths (`Content/Kind/ContentKind.php`
 * and the four others, read by the autoloader only when something names the old class), and so are the export and the import of
 * a site, which moved to the bundle in 3.5; the old event, the old
 * service tags, the old template namespace and the old translation domain are served by the passes of this folder.
 * Nothing here is read by a host that names none of the old names.
 */
final class Legacy2x
{
    /** Old class => class of the bundle: the files at the old paths of the module alias them. */
    public const array CLASSES = [
        'TheliaCMS\Content\Kind\ContentKind' => ContentKind::class,
        'TheliaCMS\Page\Kind\KindContents' => KindContents::class,
        'TheliaCMS\Form\SubmissionCheckEvent' => SubmissionCheckEvent::class,
        'TheliaCMS\Page\PublishedPage' => PublishedPage::class,
        'TheliaCMS\Page\PageImage' => PageImage::class,
        'TheliaCMS\ImportExport\SiteExporter' => SiteExporter::class,
        'TheliaCMS\ImportExport\SiteImporter' => SiteImporter::class,
    ];

    /** The container parameter that lists the old class names the wired services of the host mention (found at the compilation). */
    public const string PARAMETER = 'thelia_cms.legacy_classes';

    /** Old event name => name it is dispatched under: the table of event aliases of Symfony applies it to listeners and subscribers. */
    public const array EVENTS = [
        'TheliaCMS\Form\SubmissionCheckEvent' => SubmissionCheckEvent::class,
    ];

    /** Old service tag => tag the bundle collects. */
    public const array TAGS = [
        'thelia_cms.content_kind' => ContentKind::TAG,
        'thelia_cms.section' => SectionCatalog::TAG,
        'thelia_cms.section_provider' => SectionCatalog::PROVIDER_TAG,
        'thelia_cms.partial' => PartialRegistry::TAG,
        'thelia_cms.place_writer' => PlaceWriter::TAG,
        'thelia_cms.generator_tool' => GeneratorTools::TAG,
        'thelia_cms.cache_purger' => 'openstudio_cms.cache_purger',
        'theliacms.svg_optimization_level' => SvgOptimizationLevel::TAG,
    ];

    /** The namespace of Twig the templates of the module were named by, now `templates/` of the module plus those of the bundle. */
    public const string TEMPLATE_NAMESPACE = 'TheliaCMSModule';

    /** The translation domain of the module, which held every text of the core in 2.x. */
    public const string TRANSLATION_DOMAIN = 'theliacms';
}

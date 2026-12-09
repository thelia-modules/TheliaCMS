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

namespace TheliaCMS\Tests\Integration\Page;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\CmsUrlService;
use OpenStudio\CmsBundle\Page\FixedAddressException;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Model\RewritingUrl;
use Thelia\Model\RewritingUrlQuery;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;

/**
 * The address of a page inside the tree.
 *
 * What a visitor and a search engine expect is that a child sits under the path
 * of its parent. That holds only if the prefix is read from the address the
 * parent answers on, and not rebuilt from its title, which is a different
 * string as soon as anyone edits a slug by hand.
 */
final class PageAddressTest extends CmsIntegrationTestCase
{
    public function testAChildSitsUnderTheAddressItsParentAnswersOn(): void
    {
        $parent = $this->pageWithSlug('Le Groupe', 'groupe');

        $child = $this->createPage('Agence web Lyon', parent: (int) $parent->getId());

        self::assertSame('groupe', $parent->getRewrittenUrl($this->locale()));
        self::assertSame('groupe/agence-web-lyon', $child->getRewrittenUrl($this->locale()));
    }

    public function testEveryLevelOfTheTreeFollowsTheLevelAboveIt(): void
    {
        $top = $this->pageWithSlug('Nos métiers', 'metiers');
        $middle = $this->pageWithSlug('Développement web sur mesure', 'developpement-sur-mesure-2025', (int) $top->getId());

        $leaf = $this->createPage('CRM', parent: (int) $middle->getId());

        self::assertSame('metiers/developpement-sur-mesure-2025', $middle->getRewrittenUrl($this->locale()));
        self::assertSame('metiers/developpement-sur-mesure-2025/crm', $leaf->getRewrittenUrl($this->locale()));
    }

    /**
     * The everyday case, where nobody edited a slug: the address is unchanged.
     */
    public function testAnUntouchedSlugStillComposesTheAddressFromTheTitles(): void
    {
        $parent = $this->createPage('Nos engagements');
        $child = $this->createPage('Notre charte', parent: (int) $parent->getId());

        self::assertSame('nos-engagements', $parent->getRewrittenUrl($this->locale()));
        self::assertSame('nos-engagements/notre-charte', $child->getRewrittenUrl($this->locale()));
    }

    /**
     * The edit screen shows the segment the page owns, not its whole path.
     *
     * Whatever it shows comes back on the next save, so if it shows the path,
     * that path is slugified into a single segment and prefixed by the
     * ancestors again: opening a child page and pressing save, changing
     * nothing, moves it to `parent/parent-child` and leaves a 301 behind.
     */
    public function testSavingAPageAgainWithTheAddressTheScreenShowsLeavesItWhereItIs(): void
    {
        $parent = $this->createPage('Nos services');
        $child = $this->createPage('Conseil et accompagnement', parent: (int) $parent->getId());

        self::assertSame('nos-services/conseil-et-accompagnement', $child->getRewrittenUrl($this->locale()));

        $shown = $this->getService(CmsUrlService::class)->slugOf((int) $child->getId(), $this->locale());

        SavedDraft::of($this->writer(), $child, $this->locale(), new PageDraft(title: 'Conseil et accompagnement', slug: $shown));

        self::assertSame(
            'nos-services/conseil-et-accompagnement',
            $child->getRewrittenUrl($this->locale()),
            'Saving a page again with the address its own screen displays does not move it.',
        );
    }

    /**
     * Moving a page takes its whole subtree with it.
     *
     * The address of a descendant is made of the address of its ancestors, so a
     * page that changes parent changes the address of everything under it. Left
     * alone, a grandchild keeps announcing a path that no longer exists in the
     * tree, at any depth.
     */
    public function testMovingAPageMovesTheAddressesOfItsDescendants(): void
    {
        $formerParent = $this->createPage('Ancienne rubrique');
        $newParent = $this->createPage('Nouvelle rubrique');
        $branch = $this->createPage('Notre offre', parent: (int) $formerParent->getId());
        $leaf = $this->createPage('Conseil', parent: (int) $branch->getId());
        $deepest = $this->createPage('Audit', parent: (int) $leaf->getId());

        self::assertSame('ancienne-rubrique/notre-offre/conseil/audit', $deepest->getRewrittenUrl($this->locale()));

        $this->moveUnder($branch, (int) $newParent->getId());

        self::assertSame('nouvelle-rubrique/notre-offre', $branch->getRewrittenUrl($this->locale()));
        self::assertSame('nouvelle-rubrique/notre-offre/conseil', $leaf->getRewrittenUrl($this->locale()));
        self::assertSame(
            'nouvelle-rubrique/notre-offre/conseil/audit',
            $deepest->getRewrittenUrl($this->locale()),
            'A page three levels below the one that moved follows it too.',
        );
    }

    /**
     * The former address of every descendant answers a 301 on the new one.
     *
     * This is what the core rewriting trait does when an address is replaced: it
     * points the old row at the new one, and the rewriting router redirects. It
     * only happens for the pages the module actually re-addresses, which is the
     * whole point of the test.
     */
    public function testTheFormerAddressOfAMovedDescendantRedirects(): void
    {
        $formerParent = $this->createPage('Rubrique de départ');
        $newParent = $this->createPage('Rubrique d’arrivée');
        $branch = $this->createPage('Notre agence', parent: (int) $formerParent->getId());
        $leaf = $this->createPage('Notre équipe', parent: (int) $branch->getId());

        $formerLeafAddress = (string) $leaf->getRewrittenUrl($this->locale());

        $this->moveUnder($branch, (int) $newParent->getId());

        $newLeafAddress = (string) $leaf->getRewrittenUrl($this->locale());

        self::assertNotSame($formerLeafAddress, $newLeafAddress);

        $former = RewritingUrlQuery::create()->findOneByUrl($formerLeafAddress);
        $target = RewritingUrlQuery::create()->findOneByUrl($newLeafAddress);

        self::assertNotNull($former, 'The address a page used to answer on is kept.');
        self::assertNotNull($target);
        self::assertSame(
            (int) $target->getId(),
            (int) $former->getRedirected(),
            'The former address of a moved descendant points at its new one, which is what makes the router answer 301.',
        );
    }

    /**
     * A slug somebody typed survives the move of an ancestor.
     *
     * Re-addressing a descendant recomputes the path of its ancestors and
     * nothing else. Deriving the segment from the title again would rename every
     * address of the subtree, which is the failure the stored slug exists to
     * prevent.
     */
    public function testMovingAPageKeepsTheSlugsItsDescendantsWereGiven(): void
    {
        $formerParent = $this->createPage('Section A');
        $newParent = $this->createPage('Section B');
        $branch = $this->createPage('Nos métiers', parent: (int) $formerParent->getId());
        $leaf = $this->pageWithSlug('Développement web sur mesure', 'dev-2025', (int) $branch->getId());

        $this->moveUnder($branch, (int) $newParent->getId());

        self::assertSame('section-b/nos-metiers/dev-2025', $leaf->getRewrittenUrl($this->locale()));
    }

    /**
     * A page whose parent is one of its own descendants cannot be walked
     * forever.
     *
     * The back office cannot build such a tree: the parent choices leave out the
     * descendants of the page being edited. An import, a restore of an old dump
     * or a hand-written row can, and a walk that follows parents blindly never
     * comes back.
     */
    public function testASegmentNeverStoredIsReadFromTheAddressAndKeptByARebuild(): void
    {
        $urls = $this->getService(CmsUrlService::class);
        $parent = $this->pageWithSlug('Nos ateliers du soir', 'ateliers-soir');
        $page = $this->createPage('Céramique', parent: (int) $parent->getId());
        // A page written before the segment was stored, and retitled since.
        $this->getPropelConnection()->prepare('UPDATE cms_page_i18n SET slug = NULL, title = ? WHERE id = ? AND locale = ?')->execute(['Un tout autre titre', $page->getId(), $this->locale()]);

        self::assertSame('ceramique', $urls->slugOf((int) $page->getId(), $this->locale()), 'The segment is the last one of the address the page answers on.');
        self::assertSame('ateliers-soir/ceramique', $urls->rebuild((int) $page->getId(), $this->locale()), 'A rebuild keeps that segment, it does not derive one from the new title.');
    }

    public function testRebuildingTheDescendantsOfAPageCountsTheirAddressesNotItsOwn(): void
    {
        $urls = $this->getService(CmsUrlService::class);
        $top = $this->createPage('Haut');
        $child = $this->createPage('Milieu', parent: (int) $top->getId());
        $this->createPage('Bas', parent: (int) $child->getId());

        self::assertSame(2, $urls->rebuildDescendants((int) $top->getId(), $this->locale()), 'Two pages under it answer in the language: the page itself is not rewritten.');
        self::assertSame(0, $urls->rebuildDescendants((int) $top->getId(), 'xx_XX'), 'None answers in a language nobody wrote.');
    }

    public function testASubtreeThatContainsItselfStillTerminates(): void
    {
        $top = $this->createPage('Boucle haute');
        $child = $this->createPage('Boucle basse', parent: (int) $top->getId());

        // The tree now holds a cycle: each of the two pages is under the other.
        $top->setParent((int) $child->getId())->save();

        $rewritten = $this->getService(CmsUrlService::class)->rebuildSubtree((int) $child->getId());

        self::assertSame(2, $rewritten, 'Each page of the cycle is addressed once, and the walk stops there.');
    }

    /**
     * A page rebuilt from nothing gets its whole path back, however deep it sits.
     *
     * This is the state a reactivation of the module leaves behind: the addresses
     * it owned are gone, so the path of a page has to be climbed ancestor by
     * ancestor from the stored slugs. The climb used to stop after a fixed number
     * of them, which silently cut the top off the address of a page nested
     * deeper, and put it online somewhere else.
     */
    public function testADeeplyNestedPageRebuiltFromNothingKeepsItsWholePath(): void
    {
        $depth = 24;
        $parent = 0;
        $expected = [];
        $deepest = null;

        for ($level = 1; $level <= $depth; ++$level) {
            $deepest = $this->createPage('Niveau '.$level, parent: $parent);
            $parent = (int) $deepest->getId();
            $expected[] = 'niveau-'.$level;
        }

        self::assertNotNull($deepest);

        // What preDeactivation() does: every address the module owned is dropped,
        // and only the stored slugs are left to rebuild them from.
        RewritingUrlQuery::create()->filterByView($deepest->getRewrittenUrlViewName())->delete();

        $rebuilt = $this->getService(CmsUrlService::class)->rebuild((int) $deepest->getId(), $this->locale());

        self::assertSame(implode('/', $expected), $rebuilt);
    }

    /**
     * A move applies to every language, not to the one being edited.
     *
     * The parent of a page is a single column shared by its translations, so
     * saving the French settings of a page moves its English address too, and the
     * addresses of its descendants in both.
     */
    public function testAMoveFollowsTheAddressesOfEveryLanguageThePagesAnswerIn(): void
    {
        $second = $this->secondLocale();

        $formerParent = $this->bilingualPage('Former area', 'Ancien domaine', $second);
        $newParent = $this->bilingualPage('New area', 'Nouveau domaine', $second);
        $branch = $this->bilingualPage('Our trades', 'Nos métiers', $second, (int) $formerParent->getId());
        $leaf = $this->bilingualPage('Advice', 'Conseil', $second, (int) $branch->getId());

        self::assertSame('ancien-domaine/nos-metiers/conseil', $leaf->getRewrittenUrl($second));

        $this->moveUnder($branch, (int) $newParent->getId());

        self::assertSame('new-area/our-trades', $branch->getRewrittenUrl($this->locale()));
        self::assertSame(
            'nouveau-domaine/nos-metiers',
            $branch->getRewrittenUrl($second),
            'The page that moved is re-addressed in the languages it answers in, not only in the one being edited.',
        );
        self::assertSame('new-area/our-trades/advice', $leaf->getRewrittenUrl($this->locale()));
        self::assertSame('nouveau-domaine/nos-metiers/conseil', $leaf->getRewrittenUrl($second));
    }

    /**
     * A rebuild puts addresses back and never invents one.
     *
     * A page can hold a draft in a language it was never given an address in: a
     * translation started and not saved from the settings screen. Addressing it
     * because an ancestor moved would put a page online under a language nobody
     * wrote it in.
     */
    public function testAMoveDoesNotGiveAnAddressToALanguageThePageHasNone(): void
    {
        $second = $this->secondLocale();

        $formerParent = $this->createPage('Quiet area');
        $newParent = $this->createPage('Louder area');
        $branch = $this->createPage('Trades', parent: (int) $formerParent->getId());
        $leaf = $this->createPage('Support', parent: (int) $branch->getId());

        // Content in the second language, and no address in it: what an import,
        // or a translation written in the builder alone, leaves behind.
        $this->writer()->saveContent((int) $leaf->getId(), $second, Document::richText('<h1>Assistance</h1>'));

        self::assertNull($leaf->getRewrittenUrl($second), 'Saving content in a language does not address the page in it.');

        $this->moveUnder($branch, (int) $newParent->getId());

        self::assertSame('louder-area/trades/support', $leaf->getRewrittenUrl($this->locale()));
        self::assertNull(
            $leaf->getRewrittenUrl($second),
            'A rebuild puts addresses back and never gives one to a language the page did not answer in.',
        );
    }

    /**
     * An address is unique across the languages of the shop, so a page titled
     * alike in two of them answers on `cookies` in one and `cookies-2` in the
     * other. The suffix belongs to the address: stored as the slug, it shows in
     * the field of the screen and comes back on every rebuild, long after the
     * address it dodged is gone.
     */
    public function testTheSuffixThatKeepsAnAddressUniqueIsNotKeptAsTheSlug(): void
    {
        $second = $this->secondLocale();
        $urls = $this->getService(CmsUrlService::class);

        $page = $this->bilingualPage('Témoins de connexion', 'Témoins de connexion', $second);

        self::assertSame('temoins-de-connexion', $page->getRewrittenUrl($this->locale()));
        self::assertSame('temoins-de-connexion-2', $page->getRewrittenUrl($second));
        self::assertSame(
            'temoins-de-connexion',
            $urls->slugOf((int) $page->getId(), $second),
            'The slug is the segment asked for; the suffix is only in the address.',
        );
    }

    /**
     * A child translated before its parent has no parent address to sit under
     * in that language, and answers at the root. Once the parent is translated,
     * the child moves under it, in that language only, and a sibling never
     * written in that language is given no address in it.
     */
    public function testTranslatingAParentAfterItsChildPutsTheChildUnderIt(): void
    {
        $second = $this->secondLocale();

        $parent = $this->createPage('Our workshops');
        $child = $this->bilingualPage('Pottery', 'Poterie', $second, (int) $parent->getId());
        $untranslated = $this->createPage('Weaving', parent: (int) $parent->getId());

        self::assertSame('poterie', $child->getRewrittenUrl($second), 'Before the parent is translated, the child answers at the root.');

        SavedDraft::of($this->writer(), $parent, $second, new PageDraft(title: 'Nos ateliers'));

        self::assertSame('nos-ateliers', $parent->getRewrittenUrl($second));
        self::assertSame(
            'nos-ateliers/poterie',
            $child->getRewrittenUrl($second),
            'A child sits under the address its parent was given in its language.',
        );
        self::assertSame('our-workshops/pottery', $child->getRewrittenUrl($this->locale()));
        self::assertNull(
            $untranslated->getRewrittenUrl($second),
            'Translating a parent gives no address to a child never written in that language.',
        );
    }

    /**
     * What the edit screen offers before the form is saved: the address a new
     * title would give, under the parent, suffixed when another page holds it,
     * and nothing written.
     */
    public function testAProposedAddressIsComputedWithoutBeingWritten(): void
    {
        $urls = $this->getService(CmsUrlService::class);
        $parent = $this->pageWithSlug('Nos ateliers du soir', 'ateliers-soir');
        $page = $this->createPage('Céramique', parent: (int) $parent->getId());
        $this->createPage('Raku', parent: (int) $parent->getId());

        $proposal = $urls->propose((int) $page->getId(), (int) $parent->getId(), $this->locale(), 'Raku');

        self::assertSame('raku', $proposal->segment);
        self::assertSame('ateliers-soir/raku-2', $proposal->address);
        self::assertTrue($proposal->suffixed, 'The address of the sibling is taken: the proposal says so.');
        self::assertSame('ateliers-soir/ceramique', $page->getRewrittenUrl($this->locale()), 'A proposal moves no page.');
        self::assertSame('ceramique', $urls->slugOf((int) $page->getId(), $this->locale()));
        self::assertNull(RewritingUrlQuery::create()->findOneByUrl('ateliers-soir/raku-2'));

        $new = $urls->propose(0, 0, $this->locale(), 'Céramique');

        self::assertSame('ceramique', $new->address, 'A page not created yet is offered an address at the root.');
        self::assertFalse($new->suffixed);
    }

    /**
     * Another active language of the shop, whichever it is.
     */
    private function secondLocale(): string
    {
        $locales = array_map(
            static fn (Lang $lang): string => (string) $lang->getLocale(),
            iterator_to_array(LangQuery::create()->filterByActive(1)->orderByPosition()->find(), false),
        );

        $others = array_values(array_diff($locales, [$this->locale()]));

        if ([] === $others) {
            self::markTestSkipped('The shop has a single active language, so nothing here can be measured.');
        }

        return $others[0];
    }

    private function bilingualPage(string $title, string $otherTitle, string $otherLocale, int $parent = 0): CmsPage
    {
        $page = $this->createPage($title, parent: $parent);
        SavedDraft::of($this->writer(), $page, $otherLocale, new PageDraft(title: $otherTitle));

        return $page;
    }

    /**
     * A site taken over keeps the addresses search engines know: a fixed
     * address is the address, `.html` included, whatever the parent of the
     * page.
     */
    public function testAFixedAddressIsKeptAsTypedUnderAParent(): void
    {
        $parent = $this->pageWithSlug('La société', 'societe');
        $child = $this->pageWithFixedAddress('Notre suivi qualité', 'notre-suivi-qualite-fige.html', (int) $parent->getId());

        self::assertSame('notre-suivi-qualite-fige.html', $child->getRewrittenUrl($this->locale()));
    }

    /**
     * The accents of a fixed address are kept, which the sanitizer of the
     * core folds out of a new row; a fixed address stored in capitals (an
     * import, a site typed before the rule) is written in lowercase, the form
     * of every address of a page.
     */
    public function testAFixedAddressKeepsItsAccentsInLowercase(): void
    {
        $page = $this->createPage('Notre café');
        $locale = $this->locale();
        $page->setLocale($locale)->setFixedUrl('Ancien-Site/Café-Crème.html');
        SavedDraft::of($this->writer(), $page, $locale, new PageDraft(title: 'Notre café'));

        self::assertSame('ancien-site/café-crème.html', $this->getService(CmsUrlService::class)->currentAddress((int) $page->getId(), $locale));
    }

    /**
     * The addresses are rebuilt on every activation of the module, and on every
     * move of an ancestor: a fixed address survives both.
     */
    public function testRebuildingTheAddressesOfABranchKeepsAFixedAddress(): void
    {
        $parent = $this->pageWithSlug('La société', 'societe');
        $child = $this->pageWithFixedAddress('Notre histoire', 'histoire.html', (int) $parent->getId());

        $this->getService(CmsUrlService::class)->rebuildSubtree((int) $parent->getId());
        $this->moveUnder($parent, (int) $this->createPage('Accueil du groupe')->getId());

        self::assertSame('histoire.html', $child->getRewrittenUrl($this->locale()));
    }

    /**
     * The address a page had before it was given a fixed one answers 301 on it.
     */
    public function testTheBuiltAddressOfAPageGivenAFixedOneRedirectsToIt(): void
    {
        $parent = $this->pageWithSlug('La société', 'societe');
        $child = $this->createPage('Notre savoir-faire', parent: (int) $parent->getId());

        $this->fix($child, 'notre-savoir-faire.html');

        $former = RewritingUrlQuery::create()->findOneByUrl('societe/notre-savoir-faire');
        $target = RewritingUrlQuery::create()->findOneByUrl('notre-savoir-faire.html');

        self::assertNotNull($former);
        self::assertNotNull($target, 'The page answers on its fixed address.');
        self::assertSame((int) $target->getId(), (int) $former->getRedirected());
    }

    /**
     * A child of a page with a fixed address sits under the path the parent
     * would have, not under `about-us.html/`.
     */
    public function testAChildOfAPageWithAFixedAddressIsAddressedFromTheSlugOfItsParent(): void
    {
        $parent = $this->pageWithSlug('La société', 'societe');
        $this->fix($parent, 'about-us.html');

        $child = $this->createPage('Nos engagements', parent: (int) $parent->getId());

        self::assertSame('about-us.html', $parent->getRewrittenUrl($this->locale()));
        self::assertSame('societe/nos-engagements', $child->getRewrittenUrl($this->locale()));
    }

    /**
     * An address a redirection holds goes to the page: it is the former address
     * of the content the page replaces.
     */
    public function testAFixedAddressTakesOverARedirection(): void
    {
        $target = $this->createPage('Cible');
        $alias = (new RewritingUrl())
            ->setUrl('ancienne-adresse.html')
            ->setRedirected((int) RewritingUrlQuery::create()->findOneByUrl((string) $target->getRewrittenUrl($this->locale()))?->getId());
        $alias->save();

        $page = $this->pageWithFixedAddress('Ancienne page', 'ancienne-adresse.html');

        self::assertSame('ancienne-adresse.html', $page->getRewrittenUrl($this->locale()));
        self::assertNull(RewritingUrlQuery::create()->findOneByUrl('ancienne-adresse.html')?->getRedirected());
    }

    public function testAFixedAddressAnotherPageAnswersOnIsRefused(): void
    {
        $this->pageWithSlug('Contact', 'nous-contacter');
        $page = $this->createPage('Autre contact');

        $this->expectException(FixedAddressException::class);

        $this->fix($page, 'nous-contacter');
    }

    private function pageWithFixedAddress(string $title, string $address, int $parent = 0): CmsPage
    {
        $page = $this->createPage($title, parent: $parent);
        $this->fix($page, $address);

        return $page;
    }

    private function fix(CmsPage $page, string $address): void
    {
        $locale = $this->locale();
        $urls = $this->getService(CmsUrlService::class);

        $page->setLocale($locale)->setFixedUrl($urls->normalizeFixedAddress($address));
        SavedDraft::of($this->writer(), $page, $locale, new PageDraft(title: (string) $page->getTitle(), slug: $urls->slugOf((int) $page->getId(), $locale)));
    }

    private function pageWithSlug(string $title, string $slug, int $parent = 0): CmsPage
    {
        $page = $this->createPage($title, parent: $parent);
        SavedDraft::of($this->writer(), $page, $this->locale(), new PageDraft(title: $title, slug: $slug));

        return $page;
    }

    /**
     * Re-parents a page the way the edit screen does: the parent is set on the
     * object, then the settings form is saved with the slug the screen shows.
     */
    private function moveUnder(CmsPage $page, int $parent): void
    {
        $urls = $this->getService(CmsUrlService::class);
        $locale = $this->locale();

        $page->setParent($parent);

        SavedDraft::of($this->writer(), $page, $locale, new PageDraft(
            title: (string) $page->setLocale($locale)->getTitle(),
            slug: $urls->slugOf((int) $page->getId(), $locale),
        ));
    }
}

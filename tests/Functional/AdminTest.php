<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CarListing;
use App\Entity\Report;
use App\Entity\User;
use App\Enum\ListingStatus;
use App\Enum\ReportReason;
use App\Enum\ReportStatus;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The back office: moderating listings, handling reports, managing accounts. Real data, real actions.
 */
final class AdminTest extends FunctionalTestCase
{
    // ------------------------------------------------------------------ dashboard

    public function testDashboardShowsTheRealFigures(): void
    {
        $client = $this->start();
        $moderator = $this->user('moderator@example.test', ['ROLE_MODERATOR'], 'Ines', 'Moderatrice');
        $seller = $this->user('seller@example.test');
        $this->listing($seller, 'En attente 1', ListingStatus::PENDING);
        $this->listing($seller, 'En attente 2', ListingStatus::PENDING);
        $published = $this->listing($seller, 'Publiée');
        $this->listing($seller, 'Brouillon', ListingStatus::DRAFT);
        $this->em->persist(new Report($published, $seller, ReportReason::FRAUD));
        $this->em->persist((new Report($published, $seller, ReportReason::OTHER))->setStatus(ReportStatus::RESOLVED));
        $this->em->flush();
        $client->loginUser($moderator);

        $crawler = $client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        // Order of the tiles: to moderate, open reports, published, accounts.
        self::assertSame(['2', '1', '1', '2'], $crawler->filter('.kpi__value')->each(static fn (Crawler $value): string => trim($value->text())));
        self::assertCount(2, $crawler->filter('section[aria-labelledby="pending-title"] .mini-list__item'));
        self::assertCount(2, $crawler->filter('section[aria-labelledby="reports-title"] .mini-list__item'));
    }

    public function testDashboardSaysSoWhenThereIsNothingToDo(): void
    {
        $client = $this->start();
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $crawler = $client->request('GET', '/admin');

        self::assertSame(['0', '0', '0', '1'], $crawler->filter('.kpi__value')->each(static fn (Crawler $value): string => trim($value->text())));
        self::assertSelectorTextContains('section[aria-labelledby="pending-title"] .panel__text', 'Toutes les annonces ont été traitées.');
        self::assertSelectorTextContains('section[aria-labelledby="reports-title"] .panel__text', 'Aucune annonce n\'a été signalée.');
    }

    // ------------------------------------------------------------------ moderation queue

    public function testQueueHoldsOnlyPendingListingsOldestFirst(): void
    {
        $client = $this->start();
        $moderator = $this->user('moderator@example.test', ['ROLE_MODERATOR']);
        $seller = $this->user('seller@example.test');
        $newer = $this->listing($seller, 'Envoyée hier', ListingStatus::PENDING);
        $older = $this->listing($seller, 'Envoyée il y a trois jours', ListingStatus::PENDING);
        $this->listing($seller, 'Déjà publiée');
        $this->listing($seller, 'Brouillon', ListingStatus::DRAFT);
        $this->listing($seller, 'Refusée', ListingStatus::REJECTED);
        // What counts is when the listing was sent, not when it was created: this one is an old draft sent yesterday.
        $this->setCreatedAt($newer, '-30 days');
        $this->setCreatedAt($newer->getModerationLogs()->first(), '-1 day');
        $this->setCreatedAt($older, '-4 days');
        $this->setCreatedAt($older->getModerationLogs()->first(), '-3 days');
        $client->loginUser($moderator);

        $crawler = $client->request('GET', '/admin/moderation');

        self::assertSame(['Envoyée il y a trois jours', 'Envoyée hier'], $crawler->filter('.item__title')->each(static fn (Crawler $title): string => trim($title->text())));
        self::assertSelectorTextContains('.section-heading__intro', '2 annonces en attente');
    }

    public function testQueueSaysSoWhenEmpty(): void
    {
        $client = $this->start();
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $client->request('GET', '/admin/moderation');

        self::assertSelectorTextContains('.empty-state', 'Aucune annonce à modérer');
    }

    public function testQueueShowsWhatTheModeratorNeedsToDecide(): void
    {
        $client = $this->start();
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));
        $this->listing($this->dealer(), 'Annonce du garage', ListingStatus::PENDING);

        $crawler = $client->request('GET', '/admin/moderation');

        $text = $crawler->filter('.item')->text();
        self::assertStringContainsString('Annonce du garage', $text);
        self::assertStringContainsString("32\u{202F}000", $text);
        self::assertStringContainsString('Garage El Amen', $text, 'A dealer listing shows the company.');
        self::assertStringContainsString('Concessionnaire', $text);
        self::assertStringContainsString('1 photo', $text);
    }

    // ------------------------------------------------------------------ publishing and refusing

    public function testModeratorPublishesAPendingListing(): void
    {
        $client = $this->start();
        $moderator = $this->user('moderator@example.test', ['ROLE_MODERATOR'], 'Ines', 'Moderatrice');
        $pending = $this->listing($this->user('seller@example.test'), 'Peugeot 208 Allure', ListingStatus::PENDING);
        $client->loginUser($moderator);

        $crawler = $client->request('GET', '/admin/moderation');
        $client->submit($crawler->filter('form[action="/admin/moderation/'.$pending->getId().'/publier"]')->form());

        self::assertResponseRedirects('/admin/moderation');
        $listing = $this->reload($pending);
        self::assertSame(ListingStatus::PUBLISHED, $listing->getStatus());
        self::assertNotNull($listing->getPublishedAt());
        $lastStep = $listing->getModerationLogs()->last();
        self::assertSame(ListingStatus::PUBLISHED, $lastStep->getNewStatus());
        self::assertSame('moderator@example.test', $lastStep->getActor()?->getEmail(), 'The history says who published it.');

        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'L\'annonce est publiée.');
        self::assertSelectorTextContains('.empty-state', 'Aucune annonce à modérer');
        self::assertStringContainsString('Peugeot 208 Allure', $client->request('GET', '/annonces')->html(), 'It is now in the catalogue.');
    }

    public function testModeratorRefusesAListingWithAMessageTheSellerSees(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $pending = $this->listing($seller, 'Peugeot 208 Allure', ListingStatus::PENDING);
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $this->post($client, '/admin/moderation/'.$pending->getId().'/refuser', ['reason' => '  Les photos sont trop sombres.  ']);

        self::assertResponseRedirects('/admin/moderation');
        $listing = $this->reload($pending);
        self::assertSame(ListingStatus::REJECTED, $listing->getStatus());
        self::assertSame('Les photos sont trop sombres.', $listing->getLastRefusalComment());
        self::assertNull($listing->getPublishedAt());

        // The seller finds the message in "Mes annonces".
        $client->loginUser($seller);
        $client->request('GET', '/compte/annonces');
        self::assertSelectorTextContains('.item__note', 'Les photos sont trop sombres.');
        self::assertSelectorTextContains('.item__status .status', 'Refusée');
    }

    public function testARefusalNeedsAMessageNoLongerThanAThousandCharacters(): void
    {
        $client = $this->start();
        $pending = $this->listing($this->user('seller@example.test'), 'Peugeot 208 Allure', ListingStatus::PENDING);
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        foreach (['', '   ', str_repeat('a', 1001)] as $reason) {
            $this->post($client, '/admin/moderation/'.$pending->getId().'/refuser', ['reason' => $reason]);
            self::assertResponseRedirects('/admin/moderation');
            $client->followRedirect();
            self::assertSelectorTextContains('.flash--error', 'Expliquez au vendeur');
            self::assertSame(ListingStatus::PENDING, $this->reload($pending)->getStatus());
        }

        $this->post($client, '/admin/moderation/'.$pending->getId().'/refuser', ['reason' => str_repeat('a', 1000)]);
        self::assertSame(ListingStatus::REJECTED, $this->reload($pending)->getStatus());
    }

    public function testOnlyAPendingListingCanBePublishedOrRefusedFromTheQueue(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $suspended = $this->listing($seller, 'Suspendue', ListingStatus::SUSPENDED);
        $draft = $this->listing($seller, 'Brouillon', ListingStatus::DRAFT);
        $published = $this->listing($seller, 'Publiée');
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        foreach ([$suspended, $draft, $published] as $listing) {
            $before = $listing->getStatus();
            $this->post($client, '/admin/moderation/'.$listing->getId().'/publier');
            $client->followRedirect();
            self::assertSelectorTextContains('.flash--error', 'pas possible');
            $this->post($client, '/admin/moderation/'.$listing->getId().'/refuser', ['reason' => 'Non.']);
            $client->followRedirect();
            self::assertSelectorTextContains('.flash--error', 'pas possible');
            self::assertSame($before, $this->reload($listing)->getStatus(), 'The status did not change.');
        }
    }

    // ------------------------------------------------------------------ reports and suspension

    public function testReportsPageShowsEachReportWithItsAuthorAndItsListing(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $reporter = $this->user('reporter@example.test', [], 'Leila', 'Trabelsi');
        $listing = $this->listing($seller, 'Peugeot 208 Allure');
        $this->em->persist(new Report($listing, $reporter, ReportReason::MISLEADING_INFORMATION, 'Le kilométrage semble faux.'));
        $this->em->persist(new Report($listing, null, ReportReason::OTHER));
        $this->em->flush();
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $crawler = $client->request('GET', '/admin/signalements');

        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('.data-table tbody tr'));
        $text = $crawler->filter('.data-table tbody')->text();
        self::assertStringContainsString('Informations trompeuses', $text);
        self::assertStringContainsString('Le kilométrage semble faux.', $text);
        self::assertStringContainsString('Leila Trabelsi', $text);
        self::assertStringContainsString('Compte supprimé', $text, 'A report whose author left is still shown.');
        self::assertCount(2, $crawler->filter('a[href="/annonces/'.$listing->getId().'-'.$listing->getSlug().'"]'), 'A published listing links to its page.');
    }

    public function testReportGoesFromOpenToInReviewToResolved(): void
    {
        $client = $this->start();
        $report = $this->report();
        $moderator = $this->user('moderator@example.test', ['ROLE_MODERATOR'], 'Ines', 'Moderatrice');
        $client->loginUser($moderator);

        $this->post($client, '/admin/signalements/'.$report->getId().'/prendre');
        self::assertResponseRedirects('/admin/signalements');
        $reloaded = $this->reload($report);
        self::assertSame(ReportStatus::IN_REVIEW, $reloaded->getStatus());
        self::assertSame('moderator@example.test', $reloaded->getHandledBy()?->getEmail());
        self::assertNotNull($reloaded->getHandledAt());

        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'signalement est mis à jour');
        self::assertSelectorTextContains('.data-table tbody', 'par Ines Moderatrice');

        $this->post($client, '/admin/signalements/'.$report->getId().'/traiter');
        self::assertSame(ReportStatus::RESOLVED, $this->reload($report)->getStatus());

        $crawler = $client->request('GET', '/admin/signalements');
        self::assertCount(0, $crawler->filter('form[action^="/admin/signalements/"]'), 'A closed report has no more report buttons.');
    }

    public function testReportCanBeDismissedAtOnceButNotReopened(): void
    {
        $client = $this->start();
        $report = $this->report();
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $this->post($client, '/admin/signalements/'.$report->getId().'/rejeter');
        self::assertSame(ReportStatus::DISMISSED, $this->reload($report)->getStatus());

        foreach (['prendre', 'traiter', 'rejeter'] as $action) {
            $this->post($client, '/admin/signalements/'.$report->getId().'/'.$action);
            $client->followRedirect();
            self::assertSelectorTextContains('.flash--error', 'pas possible', $action);
        }
        self::assertSame(ReportStatus::DISMISSED, $this->reload($report)->getStatus());
    }

    public function testAModeratorClosesAReportWithANoteThatTheTeamCanRead(): void
    {
        $client = $this->start();
        $report = $this->report();
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $this->post($client, '/admin/signalements/'.$report->getId().'/traiter', ['note' => '  Appelé le vendeur : le kilométrage est corrigé.  ']);

        self::assertResponseRedirects('/admin/signalements');
        $saved = $this->reload($report);
        self::assertSame(ReportStatus::RESOLVED, $saved->getStatus());
        self::assertSame('Appelé le vendeur : le kilométrage est corrigé.', $saved->getResolutionNote());

        $client->request('GET', '/admin/signalements');
        self::assertSelectorTextContains('.report__note', 'le kilométrage est corrigé');
    }

    public function testADismissedReportKeepsItsNoteAndABlankNoteIsNoNote(): void
    {
        $client = $this->start();
        $dismissed = $this->report();
        $resolved = $this->report('-2');
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $this->post($client, '/admin/signalements/'.$dismissed->getId().'/rejeter', ['note' => 'Annonce conforme.']);
        $this->post($client, '/admin/signalements/'.$resolved->getId().'/traiter', ['note' => '   ']);

        self::assertSame('Annonce conforme.', $this->reload($dismissed)->getResolutionNote());
        self::assertNull($this->reload($resolved)->getResolutionNote());
    }

    public function testANoteLongerThanAThousandCharactersChangesNothing(): void
    {
        $client = $this->start();
        $report = $this->report();
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $this->post($client, '/admin/signalements/'.$report->getId().'/traiter', ['note' => str_repeat('a', 1001)]);

        self::assertResponseRedirects('/admin/signalements');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'trop longue');
        $saved = $this->reload($report);
        self::assertSame(ReportStatus::OPEN, $saved->getStatus());
        self::assertNull($saved->getResolutionNote());
    }

    public function testAnOpenReportOffersToTakeItAndToCloseItWithANote(): void
    {
        $client = $this->start();
        $report = $this->report();
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $crawler = $client->request('GET', '/admin/signalements');

        $close = 'form[action="/admin/signalements/'.$report->getId().'/traiter"]';
        self::assertCount(1, $crawler->filter('form[action="/admin/signalements/'.$report->getId().'/prendre"]'));
        self::assertCount(1, $crawler->filter($close.' textarea[name="note"]'));
        self::assertCount(1, $crawler->filter($close.' button[formaction="/admin/signalements/'.$report->getId().'/rejeter"]'));
    }

    public function testModeratorSuspendsAReportedListingAndPutsItBack(): void
    {
        $client = $this->start();
        $report = $this->report();
        $listing = $report->getListing();
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));
        self::assertStringContainsString('Peugeot 208 Allure', $client->request('GET', '/annonces')->html());

        $crawler = $client->request('GET', '/admin/signalements');
        $client->submit($crawler->filter('form[action="/admin/annonces/'.$listing->getId().'/suspendre"]')->form());

        self::assertResponseRedirects('/admin/signalements');
        self::assertSame(ListingStatus::SUSPENDED, $this->reload($listing)->getStatus());
        self::assertStringNotContainsString('Peugeot 208 Allure', $client->request('GET', '/annonces')->html(), 'Suspended: gone from the catalogue.');
        $client->request('GET', '/annonces/'.$listing->getId().'-'.$listing->getSlug());
        self::assertResponseStatusCodeSame(404);

        $crawler = $client->request('GET', '/admin/signalements');
        self::assertCount(0, $crawler->filter('form[action$="/suspendre"]'));
        $client->submit($crawler->filter('form[action="/admin/annonces/'.$listing->getId().'/reactiver"]')->form());

        self::assertSame(ListingStatus::PUBLISHED, $this->reload($listing)->getStatus());
        self::assertStringContainsString('Peugeot 208 Allure', $client->request('GET', '/annonces')->html());
        $steps = [];
        foreach ($this->reload($listing)->getModerationLogs() as $log) {
            $steps[] = $log->getNewStatus();
        }
        self::assertSame([ListingStatus::PENDING, ListingStatus::PUBLISHED, ListingStatus::SUSPENDED, ListingStatus::PUBLISHED], $steps);
    }

    public function testOnlyAPublishedListingCanBeSuspendedAndOnlyASuspendedOneReactivated(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $draft = $this->listing($seller, 'Brouillon', ListingStatus::DRAFT);
        $published = $this->listing($seller, 'Publiée');
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $this->post($client, '/admin/annonces/'.$draft->getId().'/suspendre');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'pas possible');
        $this->post($client, '/admin/annonces/'.$published->getId().'/reactiver');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'pas possible');

        self::assertSame(ListingStatus::DRAFT, $this->reload($draft)->getStatus());
        self::assertSame(ListingStatus::PUBLISHED, $this->reload($published)->getStatus());
    }

    // ------------------------------------------------------------------ accounts

    public function testAdministratorSeesEveryAccountWithItsRoleAndStatus(): void
    {
        $client = $this->start();
        $admin = $this->user('admin@example.test', ['ROLE_ADMIN'], 'Equipe', 'AUTOVISION');
        $this->user('moderator@example.test', ['ROLE_MODERATOR'], 'Ines', 'Mansouri');
        $this->dealer();
        $this->user('sami@example.test');
        $this->user('away@example.test', [], 'Karim', 'Jebali')->setIsActive(false);
        $this->em->flush();
        $client->loginUser($admin);

        $crawler = $client->request('GET', '/admin/utilisateurs');

        self::assertResponseIsSuccessful();
        self::assertCount(5, $crawler->filter('.data-table tbody tr'));
        $text = $crawler->filter('.data-table tbody')->text();
        foreach (['Administrateur', 'Modérateur', 'Concessionnaire', 'Membre', 'Garage El Amen', 'Désactivé', 'karim', 'Vous'] as $expected) {
            self::assertStringContainsStringIgnoringCase($expected, $text);
        }
    }

    public function testDisablingAnAccountHidesItsListingsAndRefusesItsSignIn(): void
    {
        $client = $this->start();
        $admin = $this->user('admin@example.test', ['ROLE_ADMIN']);
        $seller = $this->user('seller@example.test', [], 'Sami', 'Vendeur');
        $listing = $this->listing($seller, 'Peugeot 208 Allure');
        $client->loginUser($admin);

        $crawler = $client->request('GET', '/admin/utilisateurs');
        $client->submit($crawler->filter('form[action="/admin/utilisateurs/'.$seller->getId().'/desactiver"]')->form());

        self::assertResponseRedirects('/admin/utilisateurs');
        self::assertFalse($this->reload($seller)->isActive());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Le compte de Sami Vendeur est désactivé.');

        self::assertStringNotContainsString('Peugeot 208 Allure', $client->request('GET', '/annonces')->html());
        self::assertStringNotContainsString('Peugeot 208 Allure', $client->request('GET', '/')->html());
        $client->request('GET', '/annonces/'.$listing->getId().'-'.$listing->getSlug());
        self::assertResponseStatusCodeSame(404);
        self::assertSame(ListingStatus::PUBLISHED, $this->reload($listing)->getStatus(), 'The listing itself is untouched.');
    }

    public function testReactivatingAnAccountBringsItsListingsBack(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $this->listing($seller, 'Peugeot 208 Allure');
        $seller->setIsActive(false);
        $this->em->flush();
        $client->loginUser($this->user('admin@example.test', ['ROLE_ADMIN']));
        self::assertStringNotContainsString('Peugeot 208 Allure', $client->request('GET', '/annonces')->html());

        $this->post($client, '/admin/utilisateurs/'.$seller->getId().'/reactiver');

        self::assertTrue($this->reload($seller)->isActive());
        self::assertStringContainsString('Peugeot 208 Allure', $client->request('GET', '/annonces')->html());
    }

    public function testAMemberDisabledWhileSignedInIsSignedOutAtOnce(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $client->loginUser($member);
        $client->request('GET', '/compte');
        self::assertResponseIsSuccessful();

        $member->setIsActive(false);
        $this->em->flush();

        $client->request('GET', '/compte');
        self::assertResponseRedirects('/connexion');
    }

    public function testAnAdministratorCannotDisableTheirOwnAccount(): void
    {
        $client = $this->start();
        $admin = $this->user('admin@example.test', ['ROLE_ADMIN']);
        $client->loginUser($admin);

        $this->post($client, '/admin/utilisateurs/'.$admin->getId().'/desactiver');

        self::assertResponseRedirects('/admin/utilisateurs');
        self::assertTrue($this->reload($admin)->isActive());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'propre compte');
    }

    // ------------------------------------------------------------------ roles

    public function testAdministratorMakesAMemberAModeratorAndBack(): void
    {
        $client = $this->start();
        $member = $this->user('member@example.test');
        $client->loginUser($this->user('admin@example.test', ['ROLE_ADMIN']));

        $this->post($client, '/admin/utilisateurs/'.$member->getId().'/role', ['role' => 'moderator']);
        self::assertResponseRedirects('/admin/utilisateurs');
        self::assertContains('ROLE_MODERATOR', $this->reload($member)->getRoles());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'devra se reconnecter');

        $crawler = $client->request('GET', '/admin/utilisateurs');
        self::assertSame('moderator', $crawler->filter('#role-'.$member->getId().' option[selected]')->attr('value'));

        $this->post($client, '/admin/utilisateurs/'.$member->getId().'/role', ['role' => 'admin']);
        self::assertContains('ROLE_ADMIN', $this->reload($member)->getRoles());
        self::assertNotContains('ROLE_MODERATOR', $this->reload($member)->getRoles(), 'One stored role: the highest one.');

        $this->post($client, '/admin/utilisateurs/'.$member->getId().'/role', ['role' => 'user']);
        self::assertSame(['ROLE_USER'], $this->reload($member)->getRoles());
    }

    public function testAnUnknownRoleChangesNothing(): void
    {
        $client = $this->start();
        $member = $this->user('member@example.test');
        $client->loginUser($this->user('admin@example.test', ['ROLE_ADMIN']));

        foreach (['ROLE_ADMIN', 'ROLE_SUPER_ADMIN', 'dealer', ''] as $role) {
            $this->post($client, '/admin/utilisateurs/'.$member->getId().'/role', ['role' => $role]);
            $client->followRedirect();
            self::assertSelectorTextContains('.flash--error', 'pas possible', $role);
        }

        self::assertSame(['ROLE_USER'], $this->reload($member)->getRoles());
    }

    public function testAnAdministratorCannotChangeTheirOwnRole(): void
    {
        $client = $this->start();
        $admin = $this->user('admin@example.test', ['ROLE_ADMIN']);
        $client->loginUser($admin);

        $this->post($client, '/admin/utilisateurs/'.$admin->getId().'/role', ['role' => 'user']);

        self::assertResponseRedirects('/admin/utilisateurs');
        self::assertContains('ROLE_ADMIN', $this->reload($admin)->getRoles());
        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'propre rôle');
        self::assertCount(0, $crawler->filter('#role-'.$admin->getId()), 'There is no role selector on the own row of the administrator.');
    }

    public function testADemotedModeratorLosesTheBackOfficeAtOnce(): void
    {
        $client = $this->start();
        $moderator = $this->user('moderator@example.test', ['ROLE_MODERATOR']);
        $client->loginUser($moderator);
        $client->request('GET', '/admin');
        self::assertResponseIsSuccessful();

        $this->change($moderator, static fn (User $user) => $user->setRoles([]));

        $client->request('GET', '/admin');
        self::assertResponseRedirects('/connexion', null, 'The old session no longer counts: the member must sign in again.');
    }

    public function testModeratorsCannotChangeRoles(): void
    {
        $client = $this->start();
        $member = $this->user('member@example.test');
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $this->post($client, '/admin/utilisateurs/'.$member->getId().'/role', ['role' => 'admin']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(['ROLE_USER'], $this->reload($member)->getRoles());
    }

    // ------------------------------------------------------------------ who may do what

    public function testMembersCannotUseAnyBackOfficeAction(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $pending = $this->listing($seller, 'En attente', ListingStatus::PENDING);
        $published = $this->listing($seller, 'Publiée');
        $report = $this->report();
        $client->loginUser($this->user('intruder@example.test'));
        $token = $this->token($client);

        foreach ([
            '/admin/moderation/'.$pending->getId().'/publier',
            '/admin/moderation/'.$pending->getId().'/refuser',
            '/admin/annonces/'.$published->getId().'/suspendre',
            '/admin/signalements/'.$report->getId().'/prendre',
            '/admin/utilisateurs/'.$seller->getId().'/desactiver',
        ] as $address) {
            $client->request('POST', $address, ['_token' => $token, 'reason' => 'Non.']);
            self::assertResponseStatusCodeSame(403, $address);
        }

        self::assertSame(ListingStatus::PENDING, $this->reload($pending)->getStatus());
        self::assertSame(ListingStatus::PUBLISHED, $this->reload($published)->getStatus());
        self::assertTrue($this->reload($seller)->isActive());
    }

    public function testModeratorsCannotManageAccounts(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $this->post($client, '/admin/utilisateurs/'.$seller->getId().'/desactiver');
        self::assertResponseStatusCodeSame(403);
        $this->post($client, '/admin/utilisateurs/'.$seller->getId().'/reactiver');
        self::assertResponseStatusCodeSame(403);

        self::assertTrue($this->reload($seller)->isActive());
    }

    public function testVisitorsAreSentToSignInWhenTheyPostToTheBackOffice(): void
    {
        $client = $this->start();

        foreach (['/admin/moderation/1/publier', '/admin/annonces/1/suspendre', '/admin/signalements/1/prendre', '/admin/utilisateurs/1/desactiver'] as $address) {
            $client->request('POST', $address);
            self::assertResponseRedirects('/connexion', null, $address);
        }
    }

    public function testBackOfficeActionsNeedTheSecurityTokenAndAPostRequest(): void
    {
        $client = $this->start();
        $pending = $this->listing($this->user('seller@example.test'), 'En attente', ListingStatus::PENDING);
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $client->request('POST', '/admin/moderation/'.$pending->getId().'/publier');
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', '/admin/moderation/'.$pending->getId().'/publier', ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/admin/moderation/'.$pending->getId().'/publier');
        self::assertResponseStatusCodeSame(405);

        self::assertSame(ListingStatus::PENDING, $this->reload($pending)->getStatus());
    }

    public function testUnknownRecordsAreNotFound(): void
    {
        $client = $this->start();
        $client->loginUser($this->user('admin@example.test', ['ROLE_ADMIN']));

        foreach (['/admin/moderation/999999/publier', '/admin/moderation/999999/refuser', '/admin/annonces/999999/suspendre', '/admin/signalements/999999/prendre', '/admin/utilisateurs/999999/desactiver'] as $address) {
            $this->post($client, $address, ['reason' => 'Non.']);
            self::assertResponseStatusCodeSame(404, $address);
        }
    }

    public function testNavigationLeadsToTheBackOfficeOnlyForModerators(): void
    {
        $client = $this->start();
        $client->loginUser($this->user('sami@example.test'));
        $crawler = $client->request('GET', '/compte');
        self::assertCount(0, $crawler->filter('.space-nav a[href="/admin"]'));
        self::assertCount(0, $crawler->filter('.site-header__actions a[href="/admin"]'), 'No "Administration" button for a member.');
        self::assertCount(0, $crawler->filter('.site-header--staff'));

        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));
        $crawler = $client->request('GET', '/compte');
        self::assertCount(1, $crawler->filter('.space-nav a[href="/admin"]'));
        self::assertCount(1, $crawler->filter('.account__actions a[href="/admin"]'));
        self::assertCount(1, $crawler->filter('.mobile-menu a[href="/admin"]'));
        self::assertCount(1, $crawler->filter('.site-header--staff .site-header__actions a[href="/admin"]'), 'The header carries the "Administration" button.');
        self::assertCount(1, $client->request('GET', '/admin')->filter('.space-nav a[href="/compte"]'), 'And the way back.');

        // The button is on every page, the catalogue included, not only on the account page.
        self::assertCount(1, $client->request('GET', '/annonces')->filter('.site-header__actions a[href="/admin"]'));
    }

    // ------------------------------------------------------------------ helpers

    /**
     * An open report about a published listing.
     */
    private function report(string $suffix = ''): Report
    {
        $listing = $this->listing($this->user('seller-of-report'.$suffix.'@example.test'));
        $report = new Report($listing, $this->user('reporter-of-report'.$suffix.'@example.test'), ReportReason::FRAUD);
        $this->currentEm()->persist($report);
        $this->currentEm()->flush();

        return $report;
    }
}

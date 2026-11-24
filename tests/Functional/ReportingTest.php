<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Report;
use App\Enum\ListingStatus;
use App\Enum\ReportReason;
use App\Enum\ReportStatus;

/**
 * A member reports a listing; the moderators find the report in the back office.
 */
final class ReportingTest extends FunctionalTestCase
{
    public function testMemberReportsAListing(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));
        $reporter = $this->user('reporter@example.test');
        $client->loginUser($reporter);

        $this->post($client, '/annonces/'.$listing->getId().'/signaler', ['reason' => 'fraud', 'details' => '  Le vendeur demande un acompte.  ']);

        self::assertResponseRedirects('/annonces/'.$listing->getId().'-'.$listing->getSlug());
        $reports = $this->em()->getRepository(Report::class)->findAll();
        self::assertCount(1, $reports);
        self::assertSame(ReportReason::FRAUD, $reports[0]->getReason());
        self::assertSame('Le vendeur demande un acompte.', $reports[0]->getDetails());
        self::assertSame(ReportStatus::OPEN, $reports[0]->getStatus());
        self::assertSame($reporter->getId(), $reports[0]->getReporter()?->getId());
        self::assertSame($listing->getId(), $reports[0]->getListing()->getId());

        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'signalement est transmis');
    }

    public function testDetailsAreOptional(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));
        $client->loginUser($this->user('reporter@example.test'));

        $this->post($client, '/annonces/'.$listing->getId().'/signaler', ['reason' => 'already_sold', 'details' => '']);

        $reports = $this->em()->getRepository(Report::class)->findAll();
        self::assertCount(1, $reports);
        self::assertNull($reports[0]->getDetails());
    }

    public function testModeratorFindsTheReportInTheBackOffice(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'), 'Peugeot 208 Allure');
        $client->loginUser($this->user('reporter@example.test', [], 'Leila', 'Trabelsi'));
        $this->post($client, '/annonces/'.$listing->getId().'/signaler', ['reason' => 'duplicate']);

        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));
        $crawler = $client->request('GET', '/admin/signalements');

        $text = $crawler->filter('.data-table tbody')->text();
        self::assertStringContainsString('Peugeot 208 Allure', $text);
        self::assertStringContainsString('Annonce en double', $text);
        self::assertStringContainsString('Leila Trabelsi', $text);
        self::assertSame('1', trim($client->request('GET', '/admin')->filter('.kpi__value')->eq(1)->text()), 'The dashboard counts it.');
    }

    public function testAReasonIsRequiredAndMustBeOneOfTheKnownOnes(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));
        $client->loginUser($this->user('reporter@example.test'));

        foreach (['', 'nimporte-quoi'] as $reason) {
            $this->post($client, '/annonces/'.$listing->getId().'/signaler', ['reason' => $reason]);
            $client->followRedirect();
            self::assertSelectorTextContains('.flash--error', 'Choisissez un motif');
        }

        self::assertSame(0, $this->em()->getRepository(Report::class)->count([]));
    }

    public function testDetailsCannotExceedTwoThousandCharacters(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));
        $client->loginUser($this->user('reporter@example.test'));

        $this->post($client, '/annonces/'.$listing->getId().'/signaler', ['reason' => 'other', 'details' => str_repeat('a', 2001)]);
        $client->followRedirect();

        self::assertSelectorTextContains('.flash--error', 'trop longues');
        self::assertSame(0, $this->em()->getRepository(Report::class)->count([]));

        $this->post($client, '/annonces/'.$listing->getId().'/signaler', ['reason' => 'other', 'details' => str_repeat('a', 2000)]);
        self::assertSame(1, $this->em()->getRepository(Report::class)->count([]));
    }

    public function testAMemberCannotReportTheSameListingTwiceWhileItIsBeingHandled(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));
        $reporter = $this->user('reporter@example.test');
        $client->loginUser($reporter);

        $this->post($client, '/annonces/'.$listing->getId().'/signaler', ['reason' => 'fraud']);
        $this->post($client, '/annonces/'.$listing->getId().'/signaler', ['reason' => 'other']);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'déjà signalé');
        self::assertSame(1, $this->em()->getRepository(Report::class)->count([]));

        // Still refused while a moderator looks at it, accepted again once the report is closed.
        $em = $this->em();
        $moderator = $this->user('moderator@example.test', ['ROLE_MODERATOR']);
        $report = $em->getRepository(Report::class)->findAll()[0];
        $report->changeStatus(ReportStatus::IN_REVIEW, $em->find($moderator::class, $moderator->getId()));
        $em->flush();
        $this->post($client, '/annonces/'.$listing->getId().'/signaler', ['reason' => 'other']);
        self::assertSame(1, $this->em()->getRepository(Report::class)->count([]), 'Refused while in review.');

        $em = $this->em();
        $report = $em->getRepository(Report::class)->findAll()[0];
        $report->changeStatus(ReportStatus::DISMISSED, $em->find($moderator::class, $moderator->getId()));
        $em->flush();
        $this->post($client, '/annonces/'.$listing->getId().'/signaler', ['reason' => 'other']);
        self::assertSame(2, $this->em()->getRepository(Report::class)->count([]), 'Accepted once the first report is closed.');
    }

    public function testTwoMembersCanReportTheSameListing(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));

        foreach (['first@example.test', 'second@example.test'] as $email) {
            $client->loginUser($this->user($email));
            $this->post($client, '/annonces/'.$listing->getId().'/signaler', ['reason' => 'fraud']);
        }

        self::assertSame(2, $this->em()->getRepository(Report::class)->count([]));
    }

    public function testASellerCannotReportTheirOwnListing(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $listing = $this->listing($seller);
        $client->loginUser($seller);

        $this->post($client, '/annonces/'.$listing->getId().'/signaler', ['reason' => 'fraud']);
        $client->followRedirect();

        self::assertSelectorTextContains('.flash--error', 'propre annonce');
        self::assertSame(0, $this->em()->getRepository(Report::class)->count([]));
    }

    public function testOnlyAPublishedListingCanBeReported(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $draft = $this->listing($seller, 'Brouillon', ListingStatus::DRAFT);
        $client->loginUser($this->user('reporter@example.test'));

        $this->post($client, '/annonces/'.$draft->getId().'/signaler', ['reason' => 'fraud']);
        self::assertResponseStatusCodeSame(404);
        $this->post($client, '/annonces/999999/signaler', ['reason' => 'fraud']);
        self::assertResponseStatusCodeSame(404);

        self::assertSame(0, $this->em()->getRepository(Report::class)->count([]));
    }

    public function testVisitorsMustSignInToReport(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));

        $client->request('POST', '/annonces/'.$listing->getId().'/signaler', ['reason' => 'fraud']);

        self::assertResponseRedirects('/connexion');
        self::assertSame(0, $this->em()->getRepository(Report::class)->count([]));
    }

    public function testReportNeedsTheSecurityTokenAndAPostRequest(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));
        $client->loginUser($this->user('reporter@example.test'));

        $client->request('POST', '/annonces/'.$listing->getId().'/signaler', ['reason' => 'fraud']);
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/annonces/'.$listing->getId().'/signaler');
        self::assertResponseStatusCodeSame(405);

        self::assertSame(0, $this->em()->getRepository(Report::class)->count([]));
    }

    public function testTheReportFormOfTheListingPageWorksEndToEnd(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));
        $client->loginUser($this->user('reporter@example.test'));

        $crawler = $client->request('GET', '/annonces/'.$listing->getId().'-'.$listing->getSlug());
        $form = $crawler->filter('.report form')->form(['reason' => 'misleading_information', 'details' => 'Les photos ne sont pas celles de la voiture.']);
        $client->submit($form);

        self::assertResponseRedirects('/annonces/'.$listing->getId().'-'.$listing->getSlug());
        $reports = $this->em()->getRepository(Report::class)->findAll();
        self::assertCount(1, $reports);
        self::assertSame(ReportReason::MISLEADING_INFORMATION, $reports[0]->getReason());
    }
}

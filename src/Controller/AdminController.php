<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\CarListing;
use App\Entity\ListingModerationLog;
use App\Entity\Report;
use App\Entity\User;
use App\Enum\ListingStatus;
use App\Enum\ReportStatus;
use App\Exception\InvalidListingStatusTransitionException;
use App\Exception\InvalidReportStatusTransitionException;
use App\Repository\CarListingRepository;
use App\Repository\ReportRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The back office: moderating listings, handling reports, managing accounts.
 *
 * Who may enter is decided in config/packages/security.yaml (access_control): /admin needs ROLE_MODERATOR,
 * /admin/utilisateurs needs ROLE_ADMIN. The actions are POST requests that also check the security token.
 * Every change of status of a listing goes through CarListing::changeStatus(), which keeps the moderation
 * history; the member sees a refusal message in "Mes annonces".
 */
final class AdminController extends AbstractController
{
    /** Longest message a moderator can give to explain a refusal. */
    private const MAX_REASON_LENGTH = 1000;

    /** The roles an administrator can give (what is stored; ROLE_USER is always there, ROLE_DEALER comes from the profile). */
    private const ROLES = [
        'user' => [],
        'moderator' => ['ROLE_MODERATOR'],
        'admin' => ['ROLE_ADMIN'],
    ];

    // ------------------------------------------------------------------ pages

    #[Route('/admin', name: 'admin_dashboard', methods: ['GET'])]
    public function dashboard(CarListingRepository $listings, ReportRepository $reports, UserRepository $users, EntityManagerInterface $entityManager): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'stats' => [
                'pending' => $listings->count(['status' => ListingStatus::PENDING]),
                'reports' => $reports->count(['status' => ReportStatus::OPEN]),
                'published' => $listings->count(['status' => ListingStatus::PUBLISHED]),
                'users' => $users->count([]),
            ],
            'pending' => $listings->findPending(3),
            'reports' => $reports->findNewestFirst(3),
            'by_status' => $this->statusCounts($listings->countByStatus()),
            // The last decisions of the moderators, whoever took them.
            'decisions' => $entityManager->getRepository(ListingModerationLog::class)->findBy([], ['id' => 'DESC'], 6),
        ]);
    }

    #[Route('/admin/annonces', name: 'admin_listings', methods: ['GET'])]
    public function listings(Request $request, CarListingRepository $listings): Response
    {
        // An unknown status in the address shows every listing.
        $status = ListingStatus::tryFrom($request->query->getString('status'));
        $word = trim($request->query->getString('q'));

        return $this->render('admin/listings.html.twig', [
            'listings' => $listings->searchForAdmin($status, $word),
            'status' => $status,
            'word' => $word,
            'statuses' => ListingStatus::cases(),
        ]);
    }

    #[Route('/admin/moderation', name: 'admin_moderation', methods: ['GET'])]
    public function moderation(CarListingRepository $listings): Response
    {
        return $this->render('admin/moderation.html.twig', ['pending' => $listings->findPending()]);
    }

    #[Route('/admin/signalements', name: 'admin_reports', methods: ['GET'])]
    public function reports(ReportRepository $reports): Response
    {
        return $this->render('admin/reports.html.twig', ['reports' => $reports->findNewestFirst()]);
    }

    #[Route('/admin/utilisateurs', name: 'admin_users', methods: ['GET'])]
    public function users(UserRepository $users): Response
    {
        return $this->render('admin/users.html.twig', ['users' => $users->findNewestFirst(), 'roles' => array_keys(self::ROLES)]);
    }

    // ------------------------------------------------------------------ moderation of a listing

    #[Route('/admin/moderation/{id}/publier', name: 'admin_listing_approve', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function approve(int $id, Request $request, CarListingRepository $listings, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        $listing = $this->listing($id, $request, $listings);

        // Only a listing that waits for review is published here: a suspended one is reactivated elsewhere.
        if (ListingStatus::PENDING !== $listing->getStatus()) {
            $this->addFlash('error', $translator->trans('admin_flash.action_impossible'));
        } else {
            $listing->changeStatus(ListingStatus::PUBLISHED, $this->currentUser());
            $entityManager->flush();
            $this->addFlash('success', $translator->trans('admin_flash.listing_published'));
        }

        return $this->redirectToRoute('admin_moderation');
    }

    #[Route('/admin/moderation/{id}/refuser', name: 'admin_listing_reject', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function reject(int $id, Request $request, CarListingRepository $listings, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        $listing = $this->listing($id, $request, $listings);
        $reason = trim($request->request->getString('reason'));

        if ('' === $reason || mb_strlen($reason) > self::MAX_REASON_LENGTH) {
            $this->addFlash('error', $translator->trans('admin_flash.reason_required', ['%max%' => self::MAX_REASON_LENGTH]));
        } elseif (ListingStatus::PENDING !== $listing->getStatus()) {
            $this->addFlash('error', $translator->trans('admin_flash.action_impossible'));
        } else {
            $listing->changeStatus(ListingStatus::REJECTED, $this->currentUser(), $reason);
            $entityManager->flush();
            $this->addFlash('success', $translator->trans('admin_flash.listing_rejected'));
        }

        return $this->redirectToRoute('admin_moderation');
    }

    #[Route('/admin/annonces/{id}/suspendre', name: 'admin_listing_suspend', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function suspend(int $id, Request $request, CarListingRepository $listings, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        return $this->moveListing($id, $request, $listings, $entityManager, $translator, ListingStatus::SUSPENDED, 'admin_flash.listing_suspended');
    }

    #[Route('/admin/annonces/{id}/reactiver', name: 'admin_listing_reactivate', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function reactivate(int $id, Request $request, CarListingRepository $listings, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        return $this->moveListing($id, $request, $listings, $entityManager, $translator, ListingStatus::PUBLISHED, 'admin_flash.listing_reactivated');
    }

    // ------------------------------------------------------------------ reports

    #[Route('/admin/signalements/{id}/prendre', name: 'admin_report_take', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function takeReport(int $id, Request $request, ReportRepository $reports, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        return $this->moveReport($id, $request, $reports, $entityManager, $translator, ReportStatus::IN_REVIEW);
    }

    #[Route('/admin/signalements/{id}/traiter', name: 'admin_report_resolve', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function resolveReport(int $id, Request $request, ReportRepository $reports, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        return $this->moveReport($id, $request, $reports, $entityManager, $translator, ReportStatus::RESOLVED);
    }

    #[Route('/admin/signalements/{id}/rejeter', name: 'admin_report_dismiss', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function dismissReport(int $id, Request $request, ReportRepository $reports, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        return $this->moveReport($id, $request, $reports, $entityManager, $translator, ReportStatus::DISMISSED);
    }

    // ------------------------------------------------------------------ accounts (administrators only)

    #[Route('/admin/utilisateurs/{id}/desactiver', name: 'admin_user_disable', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function disableUser(int $id, Request $request, UserRepository $users, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        $user = $this->account($id, $request, $users);

        if ($user->isSameAs($this->currentUser())) {
            $this->addFlash('error', $translator->trans('admin_flash.own_account'));
        } else {
            $user->setIsActive(false);
            $entityManager->flush();
            $this->addFlash('success', $translator->trans('admin_flash.user_disabled', ['%name%' => $user->getFullName()]));
        }

        return $this->redirectToRoute('admin_users');
    }

    #[Route('/admin/utilisateurs/{id}/reactiver', name: 'admin_user_enable', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function enableUser(int $id, Request $request, UserRepository $users, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        $user = $this->account($id, $request, $users);

        $user->setIsActive(true);
        $entityManager->flush();
        $this->addFlash('success', $translator->trans('admin_flash.user_enabled', ['%name%' => $user->getFullName()]));

        return $this->redirectToRoute('admin_users');
    }

    #[Route('/admin/utilisateurs/{id}/role', name: 'admin_user_role', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function changeRole(int $id, Request $request, UserRepository $users, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        $user = $this->account($id, $request, $users);
        $role = $request->request->getString('role');

        if ($user->isSameAs($this->currentUser())) {
            // An administrator who removed his own rights could leave the site without any administrator.
            $this->addFlash('error', $translator->trans('admin_flash.own_role'));
        } elseif (!isset(self::ROLES[$role])) {
            $this->addFlash('error', $translator->trans('admin_flash.action_impossible'));
        } else {
            $user->setRoles(self::ROLES[$role]);
            $entityManager->flush();
            $this->addFlash('success', $translator->trans('admin_flash.role_changed', ['%name%' => $user->getFullName()]));
        }

        return $this->redirectToRoute('admin_users');
    }

    #[Route('/admin/utilisateurs/{id}/verifier', name: 'admin_user_verify', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function verifyDealer(int $id, Request $request, UserRepository $users, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        $user = $this->account($id, $request, $users);
        $profile = $user->getDealerProfile();

        if (null === $profile) {
            $this->addFlash('error', $translator->trans('admin_flash.not_a_dealer'));
        } else {
            // One button for both directions: the badge "verified by AUTOVISION" is given, or taken back.
            $profile->setVerifiedAt($profile->isVerified() ? null : new \DateTimeImmutable());
            $entityManager->flush();
            $this->addFlash('success', $translator->trans($profile->isVerified() ? 'admin_flash.dealer_verified' : 'admin_flash.dealer_unverified', ['%name%' => $profile->getCompanyName()]));
        }

        return $this->redirectToRoute('admin_users');
    }

    // ------------------------------------------------------------------ helpers

    /**
     * The counts of listings by status as rows for the dashboard: the status itself (to be translated) and its count.
     *
     * @param array<string, int> $counts status value => count
     *
     * @return list<array{status: ListingStatus, total: int}>
     */
    private function statusCounts(array $counts): array
    {
        return array_map(
            static fn (ListingStatus $status): array => ['status' => $status, 'total' => $counts[$status->value] ?? 0],
            ListingStatus::cases(),
        );
    }

    /**
     * Moves a published listing to SUSPENDED, or a suspended one back to PUBLISHED. The answer goes back to the page
     * of the button (the reports page or the list of listings).
     */
    private function moveListing(int $id, Request $request, CarListingRepository $listings, EntityManagerInterface $entityManager, TranslatorInterface $translator, ListingStatus $target, string $successMessage): Response
    {
        $listing = $this->listing($id, $request, $listings);

        try {
            $listing->changeStatus($target, $this->currentUser());
            $entityManager->flush();
            $this->addFlash('success', $translator->trans($successMessage));
        } catch (InvalidListingStatusTransitionException) {
            $this->addFlash('error', $translator->trans('admin_flash.action_impossible'));
        }

        // The button sends the page it is on ("back"); only the pages that have such buttons are accepted.
        $back = $request->request->getString('back');

        return $this->redirectToRoute(\in_array($back, ['admin_listings', 'admin_reports'], true) ? $back : 'admin_reports');
    }

    private function moveReport(int $id, Request $request, ReportRepository $reports, EntityManagerInterface $entityManager, TranslatorInterface $translator, ReportStatus $target): Response
    {
        $this->checkToken($request);
        $report = $reports->find($id);
        if (!$report instanceof Report) {
            throw $this->createNotFoundException();
        }

        // The moderator may leave a note when closing a report (what was checked, what was decided).
        $note = trim($request->request->getString('note'));
        if (mb_strlen($note) > Report::MAX_NOTE_LENGTH) {
            $this->addFlash('error', $translator->trans('admin_flash.note_too_long', ['%max%' => Report::MAX_NOTE_LENGTH]));

            return $this->redirectToRoute('admin_reports');
        }

        try {
            $report->changeStatus($target, $this->currentUser(), '' === $note ? null : $note);
            $entityManager->flush();
            $this->addFlash('success', $translator->trans('admin_flash.report_updated'));
        } catch (InvalidReportStatusTransitionException) {
            $this->addFlash('error', $translator->trans('admin_flash.action_impossible'));
        }

        return $this->redirectToRoute('admin_reports');
    }

    private function listing(int $id, Request $request, CarListingRepository $listings): CarListing
    {
        $this->checkToken($request);
        $listing = $listings->find($id);
        if (!$listing instanceof CarListing) {
            throw $this->createNotFoundException();
        }

        return $listing;
    }

    private function account(int $id, Request $request, UserRepository $users): User
    {
        $this->checkToken($request);
        $user = $users->find($id);
        if (!$user instanceof User) {
            throw $this->createNotFoundException();
        }

        return $user;
    }

    /**
     * The request must carry the token of the moderator's own session: a page of another site cannot press the button.
     */
    private function checkToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user;
    }
}

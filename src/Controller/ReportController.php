<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\CarListing;
use App\Entity\Report;
use App\Entity\User;
use App\Enum\ReportReason;
use App\Repository\CarListingRepository;
use App\Repository\ReportRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A member reports a listing (fraud, wrong information, already sold...). The moderators read the reports in the
 * back office. Only signed-in members can report (access_control in security.yaml): a report always has an author
 * who can be asked questions, and anonymous reports would be an easy way to harass a seller.
 */
final class ReportController extends AbstractController
{
    private const MAX_DETAILS_LENGTH = 2000;

    #[Route('/annonces/{id}/signaler', name: 'listing_report', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function report(
        int $id,
        Request $request,
        CarListingRepository $listings,
        ReportRepository $reports,
        EntityManagerInterface $entityManager,
        TranslatorInterface $translator,
    ): Response {
        // Only a published listing has a public page, so only a published listing can be reported.
        $listing = $listings->findOnePublished($id);
        if (!$listing instanceof CarListing) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        /** @var User $user */
        $user = $this->getUser();
        $reason = ReportReason::tryFrom($request->request->getString('reason'));
        $details = trim($request->request->getString('details'));

        if ($listing->getOwner()->isSameAs($user)) {
            $this->addFlash('error', $translator->trans('report.own_listing'));
        } elseif (null === $reason) {
            $this->addFlash('error', $translator->trans('report.reason_required'));
        } elseif (mb_strlen($details) > self::MAX_DETAILS_LENGTH) {
            $this->addFlash('error', $translator->trans('report.details_too_long', ['%max%' => self::MAX_DETAILS_LENGTH]));
        } elseif ($reports->hasUnclosedReport($user, $listing)) {
            $this->addFlash('error', $translator->trans('report.already_reported'));
        } else {
            $entityManager->persist(new Report($listing, $user, $reason, '' === $details ? null : $details));
            $entityManager->flush();
            $this->addFlash('success', $translator->trans('report.thanks'));
        }

        return $this->redirectToRoute('listing_show', ['id' => $listing->getId(), 'slug' => $listing->getSlug()]);
    }
}

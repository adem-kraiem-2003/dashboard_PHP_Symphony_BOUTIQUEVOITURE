<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Enum\ListingStatus;
use App\Repository\CarListingRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The member's own pages. Anonymous visitors are sent to the sign-in page (access_control in security.yaml).
 */
final class AccountController extends AbstractController
{
    #[Route('/compte', name: 'app_account', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('account/index.html.twig');
    }

    #[Route('/compte/annonces', name: 'account_listings', methods: ['GET'])]
    public function listings(Request $request, CarListingRepository $listings): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        // An unknown status in the address shows every listing.
        $status = ListingStatus::tryFrom($request->query->getString('status'));

        return $this->render('account/listings.html.twig', [
            'listings' => $listings->findByOwner($user, $status),
            'status' => $status,
            // The statuses a member can filter on (the others are set by moderators or by time).
            'statuses' => [ListingStatus::PUBLISHED, ListingStatus::PENDING, ListingStatus::DRAFT, ListingStatus::REJECTED, ListingStatus::SOLD],
        ]);
    }
}

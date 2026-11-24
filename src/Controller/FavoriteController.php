<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\CarListing;
use App\Entity\Favorite;
use App\Entity\User;
use App\Repository\CarListingRepository;
use App\Repository\FavoriteRepository;
use App\Support\LocalRedirect;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The member's favourite listings: the page, and the heart of every card (add / remove).
 * Signed-in members only (access_control in security.yaml).
 */
final class FavoriteController extends AbstractController
{
    #[Route('/favoris', name: 'favorite_index', methods: ['GET'])]
    public function index(CarListingRepository $listings): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->render('favorite/index.html.twig', ['listings' => $listings->findFavoritesOf($user)]);
    }

    /**
     * One button for both directions: a listing that is a favourite is removed, any other is added.
     */
    #[Route('/annonces/{id}/favori', name: 'favorite_toggle', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggle(
        int $id,
        Request $request,
        CarListingRepository $listings,
        FavoriteRepository $favorites,
        EntityManagerInterface $entityManager,
        TranslatorInterface $translator,
    ): Response {
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $listing = $listings->find($id);
        if (!$listing instanceof CarListing) {
            throw $this->createNotFoundException();
        }

        /** @var User $user */
        $user = $this->getUser();
        $favorite = $favorites->findOneOf($user, $listing);

        if ($favorite instanceof Favorite) {
            // Taking it out is always possible, even if the listing is not published any more.
            $entityManager->remove($favorite);
            $entityManager->flush();
            $this->addFlash('success', $translator->trans('flash.favorite_removed'));
        } elseif (!$listing->getStatus()->isPubliclyVisible()) {
            // Only what everybody can see can be added: a draft of somebody else is not a listing for a favourite.
            throw $this->createNotFoundException();
        } else {
            $entityManager->persist(new Favorite($user, $listing));
            $entityManager->flush();
            $this->addFlash('success', $translator->trans('flash.favorite_added'));
        }

        return $this->back($request);
    }

    private function back(Request $request): RedirectResponse
    {
        $path = LocalRedirect::backPath($request);

        return null === $path ? $this->redirectToRoute('favorite_index') : $this->redirect($path);
    }
}

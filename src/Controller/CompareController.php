<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\CarListing;
use App\Repository\CarListingRepository;
use App\Service\CompareList;
use App\Support\LocalRedirect;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Side-by-side comparison of up to three listings. Open to everyone: the chosen listings are kept in the session
 * (App\Service\CompareList).
 */
final class CompareController extends AbstractController
{
    #[Route('/comparer', name: 'compare_index', methods: ['GET'])]
    public function index(CompareList $compareList, CarListingRepository $listings): Response
    {
        return $this->render('compare/index.html.twig', [
            'listings' => $listings->findPublishedByIds($compareList->ids()),
            'max' => CompareList::MAX,
        ]);
    }

    #[Route('/comparer/{id}/ajouter', name: 'compare_add', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function add(int $id, Request $request, CompareList $compareList, CarListingRepository $listings, TranslatorInterface $translator): Response
    {
        $this->checkToken($request);
        // Only a published listing can be compared: it is the only kind a visitor can see.
        $listing = $listings->findOnePublished($id);
        if (!$listing instanceof CarListing) {
            throw $this->createNotFoundException();
        }

        if ($compareList->add($id)) {
            $this->addFlash('success', $translator->trans('flash.compare_added'));
        } else {
            $this->addFlash('error', $translator->trans('flash.compare_full', ['%max%' => CompareList::MAX]));
        }

        return $this->back($request);
    }

    #[Route('/comparer/{id}/retirer', name: 'compare_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function remove(int $id, Request $request, CompareList $compareList): Response
    {
        $this->checkToken($request);
        $compareList->remove($id);

        return $this->back($request);
    }

    private function checkToken(Request $request): void
    {
        // A plain 403, not createAccessDeniedException(): a visitor who is not signed in would be sent to the sign-in
        // page, but these buttons are open to visitors and a wrong token is simply refused.
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid security token.');
        }
    }

    private function back(Request $request): RedirectResponse
    {
        $path = LocalRedirect::backPath($request);

        return null === $path ? $this->redirectToRoute('compare_index') : $this->redirect($path);
    }
}

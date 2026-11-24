<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\DealerProfile;
use App\Repository\CarListingRepository;
use App\Repository\DealerProfileRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Public pages about dealers: the directory and one dealer. The dealers whose account is disabled are not shown.
 */
final class DealerController extends AbstractController
{
    #[Route('/concessionnaires', name: 'dealer_index', methods: ['GET'])]
    public function index(Request $request, DealerProfileRepository $dealers, CarListingRepository $listings): Response
    {
        $name = trim($request->query->getString('name'));
        $city = trim($request->query->getString('city'));

        $found = $dealers->findForDirectory($name, $city);

        return $this->render('dealer/index.html.twig', [
            'dealers' => $found,
            'summary' => $listings->summaryOfPublishedBy(array_map(static fn (DealerProfile $dealer) => $dealer->getOwner(), $found)),
            'cities' => $dealers->findCities(),
            'name' => $name,
            'city' => $city,
        ]);
    }

    #[Route('/concessionnaires/{slug}', name: 'dealer_show', requirements: ['slug' => '[a-z0-9-]+'], methods: ['GET'])]
    public function show(string $slug, DealerProfileRepository $dealers, CarListingRepository $listings): Response
    {
        $dealer = $dealers->findOnePublicBySlug($slug);
        if (null === $dealer) {
            throw $this->createNotFoundException();
        }

        $stock = $listings->findPublishedOf($dealer->getOwner());

        return $this->render('dealer/show.html.twig', [
            'dealer' => $dealer,
            'listings' => $stock,
            'brands' => array_values(array_unique(array_map(static fn ($listing): string => $listing->getBrand()->getName(), $stock))),
        ]);
    }
}

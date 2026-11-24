<?php

declare(strict_types=1);

namespace App\Controller;

use App\Catalog\ReferenceCatalogue;
use App\Enum\BodyType;
use App\Repository\BrandRepository;
use App\Repository\CarListingRepository;
use App\Service\HeroMedia;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(HeroMedia $heroMedia, CarListingRepository $listings, BrandRepository $brands): Response
    {
        return $this->render('home/index.html.twig', [
            'hero' => $heroMedia,
            'featured_listings' => $listings->findLatestPublished(6),
            'brands' => $brands->findActiveWithModels(),
            'body_types' => BodyType::cases(),
            'budget_steps' => ReferenceCatalogue::BUDGET_STEPS,
        ]);
    }
}

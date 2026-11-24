<?php

declare(strict_types=1);

namespace App\Controller;

use App\Catalog\ReferenceCatalogue;
use App\Enum\BodyType;
use App\Enum\FuelType;
use App\Enum\ReportReason;
use App\Enum\SellerType;
use App\Enum\Transmission;
use App\Enum\VehicleCondition;
use App\Repository\BrandRepository;
use App\Repository\CarListingRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Public pages about listings: the catalogue and one listing.
 */
final class ListingController extends AbstractController
{
    private const PER_PAGE = 9;

    /** Sort choices of the catalogue: URL value => translation key. */
    private const SORTS = [
        'recent' => 'catalogue.sort.recent',
        'price_asc' => 'catalogue.sort.price_asc',
        'price_desc' => 'catalogue.sort.price_desc',
        'mileage_asc' => 'catalogue.sort.mileage_asc',
        'year_desc' => 'catalogue.sort.year_desc',
    ];

    #[Route('/annonces', name: 'listing_index', methods: ['GET'])]
    public function index(Request $request, CarListingRepository $listings, BrandRepository $brands): Response
    {
        $filters = $this->readFilters($request);
        $sort = $request->query->getString('sort', 'recent');
        if (!isset(self::SORTS[$sort])) {
            $sort = 'recent';
        }
        $page = $this->positiveInt($request, 'page') ?? 1;

        $result = $listings->search($filters, $sort, $page, self::PER_PAGE);

        return $this->render('listing/index.html.twig', [
            'listings' => $result,
            'total' => \count($result),
            'page' => $page,
            'pages' => max(1, (int) ceil(\count($result) / self::PER_PAGE)),
            // The filters as they are in the URL, to keep them when changing page and to pre-select the form.
            'query' => $this->queryWithoutPage($request),
            'sort' => $sort,
            'sorts' => self::SORTS,
            'brands' => $brands->findActiveWithModels(),
            'body_types' => BodyType::cases(),
            'fuel_types' => FuelType::cases(),
            'transmissions' => Transmission::cases(),
            'seller_types' => SellerType::cases(),
            'conditions' => VehicleCondition::cases(),
            'budget_steps' => ReferenceCatalogue::BUDGET_STEPS,
        ]);
    }

    #[Route('/annonces/{id}-{slug}', name: 'listing_show', requirements: ['id' => '\d+', 'slug' => '[a-z0-9-]*'], methods: ['GET'])]
    public function show(int $id, string $slug, CarListingRepository $listings): Response
    {
        $listing = $listings->findOnePublished($id);
        if (null === $listing) {
            throw $this->createNotFoundException();
        }

        // One address per listing: a mistyped or outdated slug is redirected to the right one.
        if ($slug !== $listing->getSlug()) {
            return $this->redirectToRoute('listing_show', ['id' => $id, 'slug' => $listing->getSlug()], Response::HTTP_MOVED_PERMANENTLY);
        }

        $listings->incrementViewCount($listing);

        return $this->render('listing/show.html.twig', [
            'listing' => $listing,
            'report_reasons' => ReportReason::cases(),
        ]);
    }

    /**
     * Reads the search fields of the URL. A value that is not valid (an unknown body type, a negative
     * price...) is simply ignored.
     *
     * @return array<string, mixed>
     */
    private function readFilters(Request $request): array
    {
        $query = $request->query;
        $filters = [];

        if ('' !== ($brand = $query->getString('brand'))) {
            $filters['brand'] = $brand;
        }
        if (null !== ($model = $this->positiveInt($request, 'model'))) {
            $filters['model'] = $model;
        }
        if (null !== ($maxPrice = $this->positiveInt($request, 'max_price'))) {
            $filters['maxPrice'] = $maxPrice;
        }
        if (null !== ($bodyType = BodyType::tryFrom($query->getString('body')))) {
            $filters['bodyType'] = $bodyType;
        }
        if (null !== ($fuelType = FuelType::tryFrom($query->getString('fuel')))) {
            $filters['fuelType'] = $fuelType;
        }
        if (null !== ($transmission = Transmission::tryFrom($query->getString('transmission')))) {
            $filters['transmission'] = $transmission;
        }
        if (null !== ($sellerType = SellerType::tryFrom($query->getString('seller')))) {
            $filters['sellerType'] = $sellerType;
        }
        if (null !== ($condition = VehicleCondition::tryFrom($query->getString('condition')))) {
            $filters['condition'] = $condition;
        }

        return $filters;
    }

    /**
     * A positive whole number from the URL, or null when the value is missing or is not one.
     */
    private function positiveInt(Request $request, string $name): ?int
    {
        $value = $request->query->getString($name);

        return ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function queryWithoutPage(Request $request): array
    {
        $query = $request->query->all();
        unset($query['page']);

        return $query;
    }
}

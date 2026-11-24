<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\CarListingRepository;
use App\Repository\DealerProfileRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * What search engines read: robots.txt (what they must leave alone) and sitemap.xml (what they should visit).
 * Both are built from the real data, so they never list a listing that is not public.
 */
final class SeoController extends AbstractController
{
    /** The private parts of the site: nothing there is of use to a search engine. */
    private const PRIVATE_PATHS = ['/admin', '/compte', '/messages', '/favoris', '/comparer', '/connexion', '/inscription', '/mot-de-passe-oublie', '/annonces/nouvelle'];

    #[Route('/robots.txt', name: 'seo_robots', methods: ['GET'])]
    public function robots(): Response
    {
        $lines = ['User-agent: *'];
        foreach (self::PRIVATE_PATHS as $path) {
            $lines[] = 'Disallow: '.$path;
        }
        $lines[] = '';
        $lines[] = 'Sitemap: '.$this->generateUrl('seo_sitemap', [], UrlGeneratorInterface::ABSOLUTE_URL);

        return new Response(implode("\n", $lines)."\n", Response::HTTP_OK, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    #[Route('/sitemap.xml', name: 'seo_sitemap', methods: ['GET'])]
    public function sitemap(CarListingRepository $listings, DealerProfileRepository $dealers): Response
    {
        $urls = [];
        foreach (['app_home', 'listing_index', 'dealer_index', 'help_index'] as $route) {
            $urls[] = ['loc' => $this->generateUrl($route, [], UrlGeneratorInterface::ABSOLUTE_URL), 'lastmod' => null];
        }
        foreach ($listings->findForSitemap() as $row) {
            $urls[] = [
                'loc' => $this->generateUrl('listing_show', ['id' => $row['id'], 'slug' => $row['slug']], UrlGeneratorInterface::ABSOLUTE_URL),
                'lastmod' => $row['updatedAt'] ?? $row['createdAt'],
            ];
        }
        foreach ($dealers->findForDirectory('', '') as $dealer) {
            $urls[] = [
                'loc' => $this->generateUrl('dealer_show', ['slug' => $dealer->getSlug()], UrlGeneratorInterface::ABSOLUTE_URL),
                'lastmod' => $dealer->getUpdatedAt() ?? $dealer->getCreatedAt(),
            ];
        }

        $response = $this->render('seo/sitemap.xml.twig', ['urls' => $urls]);
        $response->headers->set('Content-Type', 'application/xml; charset=UTF-8');

        return $response;
    }
}

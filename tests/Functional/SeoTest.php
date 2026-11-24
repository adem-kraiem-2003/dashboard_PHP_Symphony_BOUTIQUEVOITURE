<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Enum\ListingStatus;

/**
 * What search engines read: robots.txt, sitemap.xml, the canonical address and the Open Graph tags of the pages.
 * Each test starts from an empty test database.
 */
final class SeoTest extends FunctionalTestCase
{
    public function testRobotsFileKeepsThePrivatePartsOutAndPointsToTheSitemap(): void
    {
        $client = $this->start();

        $client->request('GET', '/robots.txt');

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('text/plain', (string) $client->getResponse()->headers->get('Content-Type'));
        $content = (string) $client->getResponse()->getContent();
        foreach (['/admin', '/compte', '/messages', '/favoris', '/connexion', '/annonces/nouvelle'] as $path) {
            self::assertStringContainsString("Disallow: $path\n", $content);
        }
        self::assertStringContainsString('Sitemap: http://localhost/sitemap.xml', $content);
        self::assertStringNotContainsString("Disallow: /annonces\n", $content, 'The catalogue itself must stay visible.');
    }

    public function testSitemapListsThePublicPagesAndOnlyTheListingsThatAreVisible(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $published = $this->listing($seller, 'Peugeot 208 visible');
        $this->listing($seller, 'Brouillon caché', ListingStatus::DRAFT);
        $this->listing($seller, 'En attente cachée', ListingStatus::PENDING);
        $this->listing($seller, 'Suspendue cachée', ListingStatus::SUSPENDED);
        $this->listing($seller, 'Vendue cachée', ListingStatus::SOLD);
        $disabled = $this->user('disabled@example.test');
        $this->listing($disabled, 'Annonce du compte désactivé');
        $this->change($disabled, static fn ($user) => $user->setIsActive(false));

        $client->request('GET', '/sitemap.xml');

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('application/xml', (string) $client->getResponse()->headers->get('Content-Type'));
        $content = (string) $client->getResponse()->getContent();
        self::assertStringStartsWith('<?xml', $content, 'The XML declaration is the very first thing of the file.');

        $xml = simplexml_load_string($content);
        self::assertNotFalse($xml, 'The sitemap is well-formed XML.');
        $locations = [];
        foreach ($xml->url as $url) {
            $locations[] = (string) $url->loc;
        }

        foreach (['http://localhost/', 'http://localhost/annonces', 'http://localhost/concessionnaires', 'http://localhost/aide'] as $page) {
            self::assertContains($page, $locations);
        }
        self::assertContains('http://localhost/annonces/'.$published->getId().'-'.$published->getSlug(), $locations);
        self::assertCount(5, $locations, 'Four pages and the only visible listing.');
        self::assertStringContainsString('<lastmod>'.date('Y-m-d'), $content);
    }

    public function testSitemapListsDealersAndLeavesOutThoseOfDisabledAccounts(): void
    {
        $client = $this->start();
        $this->dealer('dealer@example.test', 'Garage El Amen');
        $gone = $this->dealer('gone@example.test', 'Garage Parti');
        $this->change($gone, static fn ($user) => $user->setIsActive(false));

        $client->request('GET', '/sitemap.xml');

        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('<loc>http://localhost/concessionnaires/garage-el-amen</loc>', $content);
        self::assertStringNotContainsString('garage-parti', $content);
    }

    public function testPagesCarryTheirCanonicalAddressWithoutTheFilters(): void
    {
        $client = $this->start();

        $crawler = $client->request('GET', '/annonces?body=suv&sort=price_desc');

        self::assertCount(1, $crawler->filter('link[rel="canonical"][href="http://localhost/annonces"]'));
        self::assertSame('http://localhost/annonces', $crawler->filter('meta[property="og:url"]')->attr('content'));
        self::assertSame('fr_TN', $crawler->filter('meta[property="og:locale"]')->attr('content'));
    }

    public function testListingPageIsDescribedForSocialNetworksWithItsPicture(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'), 'Peugeot 208 & Cie');
        $address = '/annonces/'.$listing->getId().'-'.$listing->getSlug();

        $crawler = $client->request('GET', $address);

        self::assertResponseIsSuccessful();
        self::assertSame('http://localhost'.$address, $crawler->filter('link[rel="canonical"]')->attr('href'));
        self::assertSame('Peugeot 208 & Cie | AUTOVISION', $crawler->filter('meta[property="og:title"]')->attr('content'), 'The title is escaped once, not twice.');
        self::assertStringContainsString('Peugeot 208 & Cie', $crawler->filter('meta[property="og:description"]')->attr('content'));
        self::assertStringStartsWith('http://localhost/uploads/listings/', $crawler->filter('meta[property="og:image"]')->attr('content'));
    }

    public function testAPageWithoutPictureHasNoImageTag(): void
    {
        $client = $this->start();

        $crawler = $client->request('GET', '/aide');

        self::assertCount(0, $crawler->filter('meta[property="og:image"]'));
    }
}

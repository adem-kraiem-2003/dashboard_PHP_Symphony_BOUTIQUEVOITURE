<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CarListing;

/**
 * The colour of a vehicle on its pages: a small dot of the colour before its name.
 */
final class ListingColourTest extends FunctionalTestCase
{
    public function testTheListingPageShowsTheColourWithItsDot(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));
        $this->change($listing, static fn (CarListing $l) => $l->setColor('Rouge'));

        $crawler = $client->request('GET', '/annonces/'.$listing->getId().'-'.$listing->getSlug());

        self::assertResponseIsSuccessful();
        self::assertSame('--swatch: #c8202f', $crawler->filter('.listing-detail dd .color-dot')->attr('style'));
        self::assertStringContainsString('Rouge', $crawler->filter('.listing-detail')->text());
    }

    public function testAColourThatIsNotInTheListHasNoDotButIsStillWritten(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));
        $this->change($listing, static fn (CarListing $l) => $l->setColor('Gris anthracite'));

        $crawler = $client->request('GET', '/annonces/'.$listing->getId().'-'.$listing->getSlug());

        self::assertCount(0, $crawler->filter('.color-dot'));
        self::assertStringContainsString('Gris anthracite', $crawler->filter('.listing-detail')->text());
    }

    public function testTheComparisonShowsTheColourWithItsDot(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $red = $this->listing($seller, 'Peugeot rouge');
        $plain = $this->listing($seller, 'Peugeot sans couleur');
        $this->change($red, static fn (CarListing $l) => $l->setColor('Rouge'));
        $client->loginUser($this->user('buyer@example.test'));

        foreach ([$red, $plain] as $listing) {
            $this->post($client, '/comparer/'.$listing->getId().'/ajouter');
        }
        $crawler = $client->request('GET', '/comparer');

        self::assertCount(1, $crawler->filter('.color-dot'));
        self::assertSame('--swatch: #c8202f', $crawler->filter('.color-dot')->attr('style'));
    }
}

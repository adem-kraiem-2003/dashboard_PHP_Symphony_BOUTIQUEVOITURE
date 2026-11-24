<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Brand;
use App\Entity\CarListing;
use App\Entity\CarModel;
use App\Entity\ListingImage;
use App\Entity\User;
use App\Enum\BodyType;
use App\Enum\FuelType;
use App\Enum\ListingStatus;
use App\Enum\Transmission;
use App\Enum\VehicleCondition;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The public pages that read listings from the database: homepage selection, catalogue and one listing.
 * Each test starts from an empty test database (the changes are rolled back after every test).
 */
final class ListingPagesTest extends WebTestCase
{
    private EntityManagerInterface $em;
    private ?User $seller = null;
    private ?CarModel $defaultModel = null;
    private int $imageNumber = 0;

    // ------------------------------------------------------------------ catalogue

    public function testCatalogueShowsOnlyPublishedListings(): void
    {
        $client = $this->start();
        $this->listing('Peugeot 208 Allure');
        $this->listing('Brouillon secret', ListingStatus::DRAFT);
        $this->listing('Annonce en attente', ListingStatus::PENDING);

        $crawler = $this->get($client, '/annonces');

        self::assertResponseIsSuccessful();
        self::assertSame(['Peugeot 208 Allure'], $this->titles($crawler));
        self::assertSelectorTextContains('.section-heading__intro', '1 annonce');
        self::assertStringNotContainsString('Brouillon secret', (string) $client->getResponse()->getContent());
    }

    public function testBodyTypeFilter(): void
    {
        $client = $this->start();
        $this->listing('Un SUV', body: BodyType::SUV);
        $this->listing('Une citadine', body: BodyType::HATCHBACK);

        $crawler = $this->get($client, '/annonces?body=suv');

        self::assertSame(['Un SUV'], $this->titles($crawler));
        self::assertSame('suv', $crawler->filter('select[name="body"] option[selected]')->attr('value'), 'The form keeps the chosen value.');
    }

    public function testSecondaryFiltersAreFoldedAwayUntilOneIsUsed(): void
    {
        $client = $this->start();
        $this->listing('Un SUV', body: BodyType::SUV);

        $crawler = $this->get($client, '/annonces');
        $more = $crawler->filter('details.filter-more');
        self::assertCount(1, $more);
        self::assertNull($more->attr('open'), 'Folded by default.');
        self::assertSame('Plus de filtres', trim($more->filter('summary')->text()));
        self::assertCount(5, $more->filter('select'), 'Body, fuel, gearbox, condition and seller are inside.');
        // The main fields (brand, model, budget, sort) stay outside it.
        foreach (['brand', 'model', 'max_price', 'sort'] as $name) {
            self::assertCount(1, $crawler->filter('form.filter-panel select[name="'.$name.'"]'), $name);
            self::assertCount(0, $more->filter('select[name="'.$name.'"]'), $name);
        }

        $crawler = $this->get($client, '/annonces?body=suv&fuel=petrol');
        $more = $crawler->filter('details.filter-more');
        self::assertNotNull($more->attr('open'), 'Open, so that the filters in use are seen.');
        self::assertSame('Plus de filtres (2)', trim($more->filter('summary')->text()), 'The summary counts them.');
    }

    public function testCardKeepsTheButtonsOnThePhotoAndShowsTheSpecsWithIcons(): void
    {
        $client = $this->start();
        $this->listing('Peugeot 208 Allure');

        $crawler = $this->get($client, '/annonces');

        $card = $crawler->filter('.listing-card');
        self::assertCount(0, $card->filter('.listing-card__media .badge'), 'Nothing but the round buttons on the photo.');
        self::assertCount(2, $card->filter('.listing-card__media .listing-card__favorite'));
        self::assertSame('Particulier', trim($card->filter('.listing-card__seller')->text()));
        self::assertSame('Tunis', trim($card->filter('.listing-card__place')->text()));

        $specs = $card->filter('.listing-card__specs li');
        self::assertCount(4, $specs);
        $words = $specs->each(static fn (Crawler $item): string => trim(str_replace(["\u{202F}", "\u{00A0}"], ' ', $item->text())));
        self::assertSame(['2021', '45 000 km', 'Essence', 'Manuelle'], $words);
        self::assertCount(4, $card->filter('.listing-card__specs svg'));
        self::assertStringNotContainsString("\u{2022}", $card->filter('.listing-card__specs')->text(), 'No bullets between the words.');
    }

    public function testMaxPriceFilterAndPriceSort(): void
    {
        $client = $this->start();
        $this->listing('Trente mille', price: 30000);
        $this->listing('Quatre-vingt-dix mille', price: 90000);
        $this->listing('Soixante mille', price: 60000);

        $crawler = $this->get($client, '/annonces?max_price=70000&sort=price_desc');

        self::assertSame(['Soixante mille', 'Trente mille'], $this->titles($crawler));
    }

    public function testSortByPriceAscending(): void
    {
        $client = $this->start();
        $this->listing('Trente mille', price: 30000);
        $this->listing('Soixante mille', price: 60000);
        $this->listing('Quarante-cinq mille', price: 45000);

        $crawler = $this->get($client, '/annonces?sort=price_asc');

        self::assertSame(['Trente mille', 'Quarante-cinq mille', 'Soixante mille'], $this->titles($crawler));
    }

    public function testBrandAndModelFilters(): void
    {
        $client = $this->start();
        $picanto = $this->carModel('Kia', 'Picanto');
        $this->listing('Une Peugeot');
        $this->listing('Une Kia', model: $picanto);

        $byBrand = $this->get($client, '/annonces?brand=kia');
        self::assertSame(['Une Kia'], $this->titles($byBrand));

        $byModel = $this->get($client, '/annonces?model='.$picanto->getId());
        self::assertSame(['Une Kia'], $this->titles($byModel));
    }

    public function testInvalidFilterValuesAreIgnored(): void
    {
        $client = $this->start();
        $this->listing('Peugeot 208 Allure');

        $crawler = $this->get($client, '/annonces?body=nonsense&fuel=x&max_price=-5&model=abc&sort=drop&page=-3');

        self::assertResponseIsSuccessful();
        self::assertSame(['Peugeot 208 Allure'], $this->titles($crawler));
    }

    public function testNoResultShowsAMessageInsteadOfAnEmptyPage(): void
    {
        $client = $this->start();
        $this->listing('Peugeot 208 Allure', price: 40000);

        $crawler = $this->get($client, '/annonces?max_price=1000');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('.listing-card'));
        self::assertSelectorTextContains('.empty-state__title', 'Aucune annonce ne correspond');
    }

    public function testPaginationSplitsTheCatalogueInPagesOfNine(): void
    {
        $client = $this->start();
        for ($i = 1; $i <= 11; ++$i) {
            $this->listing('Annonce '.$i);
        }

        $first = $this->get($client, '/annonces');
        self::assertCount(9, $first->filter('.listing-card'));
        self::assertSelectorTextContains('.section-heading__intro', '11 annonces');
        self::assertStringContainsString('page=2', (string) $first->filter('a[rel="next"]')->attr('href'));

        $second = $this->get($client, '/annonces?page=2');
        self::assertCount(2, $second->filter('.listing-card'));
        self::assertStringContainsString('page=1', (string) $second->filter('a[rel="prev"]')->attr('href'));
    }

    public function testPageLinksKeepTheFilters(): void
    {
        $client = $this->start();
        for ($i = 1; $i <= 10; ++$i) {
            $this->listing('Annonce '.$i, body: BodyType::SUV);
        }

        $crawler = $this->get($client, '/annonces?body=suv');

        $next = (string) $crawler->filter('a[rel="next"]')->attr('href');
        self::assertStringContainsString('body=suv', $next);
        self::assertStringContainsString('page=2', $next);
    }

    // ------------------------------------------------------------------ one listing

    public function testListingPageShowsTheListing(): void
    {
        $client = $this->start();
        $listing = $this->listing('Peugeot 208 Allure', price: 40000);

        $crawler = $this->get($client, '/annonces/'.$listing->getId().'-'.$listing->getSlug());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Peugeot 208 Allure');
        self::assertStringContainsString("40\u{202F}000", $crawler->filter('.price--large')->text());
        self::assertSame('tel:+21620111222', $crawler->filter('a[href^="tel:"]')->attr('href'));
        self::assertPageTitleContains('Peugeot 208 Allure');
    }

    public function testListingPageAsksVisitorsToSignInBeforeReporting(): void
    {
        $client = $this->start();
        $listing = $this->listing('Peugeot 208 Allure');

        $crawler = $this->get($client, '/annonces/'.$listing->getId().'-'.$listing->getSlug());

        self::assertCount(0, $crawler->filter('.report form'));
        self::assertSame('/connexion', $crawler->filter('.report a')->attr('href'));
    }

    public function testListingPageOffersMembersAReportFormWithEveryReason(): void
    {
        $client = $this->start();
        $listing = $this->listing('Peugeot 208 Allure');
        $reader = new User('reader@example.test', 'Lecteur', 'Attentif');
        $reader->setPassword('not-used');
        $this->em->persist($reader);
        $this->em->flush();
        $client->loginUser($reader);

        $crawler = $this->get($client, '/annonces/'.$listing->getId().'-'.$listing->getSlug());

        self::assertSame('/annonces/'.$listing->getId().'/signaler', $crawler->filter('.report form')->attr('action'));
        self::assertNull($crawler->filter('.report form')->attr('data-soon'));
        self::assertCount(6, $crawler->filter('.report select[name="reason"] option[value!=""]'), 'One choice per report reason.');
    }

    public function testListingPageShowsEveryPhotoOfTheGallery(): void
    {
        $client = $this->start();
        $listing = $this->listing('Peugeot 208 Allure');
        $listing->addImage(new ListingImage('second-photo.webp'));
        $this->em->flush();

        $crawler = $this->get($client, '/annonces/'.$listing->getId().'-'.$listing->getSlug());

        self::assertCount(2, $crawler->filter('a.gallery__thumb'));
        self::assertCount(1, $crawler->filter('img[data-gallery-main]'));
    }

    public function testWrongSlugIsRedirectedToTheRightAddress(): void
    {
        $client = $this->start();
        $listing = $this->listing('Peugeot 208 Allure');
        $right = '/annonces/'.$listing->getId().'-'.$listing->getSlug();

        $this->get($client, '/annonces/'.$listing->getId().'-ancien-titre');

        self::assertResponseRedirects($right, 301);
    }

    public function testUnpublishedListingsAreNotFound(): void
    {
        $client = $this->start();
        $draft = $this->listing('Brouillon', ListingStatus::DRAFT);
        $pending = $this->listing('En attente', ListingStatus::PENDING);

        foreach ([$draft, $pending] as $listing) {
            $this->get($client, '/annonces/'.$listing->getId().'-'.$listing->getSlug());
            self::assertResponseStatusCodeSame(404);
        }
    }

    public function testViewCounterGoesUpWithoutChangingTheEditDate(): void
    {
        $client = $this->start();
        $listing = $this->listing('Peugeot 208 Allure');
        $id = $listing->getId();

        $this->get($client, '/annonces/'.$id.'-'.$listing->getSlug());
        $this->get($client, '/annonces/'.$id.'-'.$listing->getSlug());

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $reloaded = $em->find(CarListing::class, $id);
        self::assertSame(2, $reloaded?->getViewCount());
        self::assertNull($reloaded?->getUpdatedAt(), 'A view is not an edit.');
    }

    // ------------------------------------------------------------------ homepage

    public function testHomepageShowsTheSixNewestPublishedListings(): void
    {
        $client = $this->start();
        for ($i = 1; $i <= 7; ++$i) {
            $this->listing('Annonce '.$i);
        }
        $this->listing('Brouillon', ListingStatus::DRAFT);

        $crawler = $this->get($client, '/');

        self::assertSame(
            ['Annonce 7', 'Annonce 6', 'Annonce 5', 'Annonce 4', 'Annonce 3', 'Annonce 2'],
            $this->titles($crawler->filter('#annonces')),
        );
    }

    public function testHomepageWithoutListingsSaysSo(): void
    {
        $client = $this->start();

        $crawler = $this->get($client, '/');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('#annonces .listing-card'));
        self::assertSelectorExists('#annonces .empty-state');
    }

    public function testSearchFormsListTheBrandsAndModelsOfTheDatabase(): void
    {
        $client = $this->start();
        $this->carModel('Kia', 'Picanto');

        $crawler = $this->get($client, '/');

        $brands = $crawler->filter('form[role="search"] select[name="brand"] option')->each(static fn (Crawler $option): string => $option->text());
        self::assertContains('Kia', $brands);
        self::assertSame('Picanto', $crawler->filter('form[role="search"] select[name="model"] optgroup[data-brand="kia"] option')->text());
    }

    // ------------------------------------------------------------------ helpers

    /**
     * A GET request. The first request of a test reuses the kernel (and so Doctrine's memory) in which
     * the test data was just created; a real request starts with an empty memory, so empty it too.
     */
    private function get(KernelBrowser $client, string $uri): Crawler
    {
        $this->em->clear();

        return $client->request('GET', $uri);
    }

    private function start(): KernelBrowser
    {
        $client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->seller = null;
        $this->defaultModel = null;
        $this->imageNumber = 0;

        return $client;
    }

    /**
     * A listing of the test database. Statuses other than DRAFT get one image, as the rules require.
     */
    private function listing(
        string $title,
        ListingStatus $status = ListingStatus::PUBLISHED,
        int $price = 40000,
        BodyType $body = BodyType::HATCHBACK,
        ?CarModel $model = null,
    ): CarListing {
        $this->seller ??= $this->save(new User('seller@example.test', 'Sami', 'Vendeur'));
        $this->defaultModel ??= $this->carModel('Peugeot', '208');

        $listing = new CarListing($this->seller, $model ?? $this->defaultModel, $title, $price, 2021, 45000, FuelType::PETROL, Transmission::MANUAL, $body, VehicleCondition::USED, 'Tunis');
        $listing->setDescription('Première main, entretien complet.')->setContactPhone('+216 20 111 222');

        if (ListingStatus::DRAFT !== $status) {
            $listing->addImage(new ListingImage('test-'.++$this->imageNumber.'.webp'));
            $listing->changeStatus(ListingStatus::PENDING);
            if (ListingStatus::PENDING !== $status) {
                $listing->changeStatus($status);
            }
        }

        return $this->save($listing);
    }

    private function carModel(string $brandName, string $modelName): CarModel
    {
        $brand = new Brand($brandName);
        $this->em->persist($brand);

        return $this->save(new CarModel($brand, $modelName));
    }

    /**
     * @template T of object
     *
     * @param T $entity
     *
     * @return T
     */
    private function save(object $entity): object
    {
        $this->em->persist($entity);
        $this->em->flush();

        return $entity;
    }

    /**
     * @return list<string> the titles of the cards shown, in order
     */
    private function titles(Crawler $crawler): array
    {
        return array_values($crawler->filter('.listing-card__title')->each(static fn (Crawler $title): string => $title->text()));
    }
}

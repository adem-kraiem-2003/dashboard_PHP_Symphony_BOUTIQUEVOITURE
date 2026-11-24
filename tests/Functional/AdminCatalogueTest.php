<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Brand;
use App\Entity\CarModel;
use App\Entity\ListingModerationLog;
use App\Enum\ListingStatus;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The back office, second part: the list of every listing, the dashboard panels, and the brands and models.
 */
final class AdminCatalogueTest extends FunctionalTestCase
{
    // ------------------------------------------------------------------ every listing

    public function testListShowsEveryListingWhateverItsStatus(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test', [], 'Sami', 'Vendeur');
        foreach (ListingStatus::cases() as $status) {
            $this->listing($seller, 'Annonce '.$status->value, $status);
        }
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $crawler = $client->request('GET', '/admin/annonces');

        self::assertResponseIsSuccessful();
        self::assertCount(7, $crawler->filter('.data-table tbody tr'));
        self::assertSelectorTextContains('.section-heading__intro', '7 annonces');
        self::assertCount(8, $crawler->filter('select[name="status"] option'), 'All, then the seven statuses.');
    }

    public function testListCanBeFilteredByStatusAndByWord(): void
    {
        $client = $this->start();
        $sami = $this->user('sami@example.test', [], 'Sami', 'Vendeur');
        $leila = $this->user('leila@example.test', [], 'Leila', 'Trabelsi');
        $this->listing($sami, 'Peugeot 208 rouge');
        $this->listing($sami, 'Peugeot 308 brouillon', ListingStatus::DRAFT);
        $this->listing($leila, 'Peugeot 3008 grise');
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $titles = static fn (Crawler $page): array => $page->filter('.data-table tbody tr td:first-child strong')->each(static fn (Crawler $title): string => trim($title->text()));

        self::assertSame(['Peugeot 308 brouillon'], $titles($client->request('GET', '/admin/annonces?status=draft')));
        self::assertSame(['Peugeot 3008 grise', 'Peugeot 208 rouge'], $titles($client->request('GET', '/admin/annonces?status=published')), 'The newest first.');
        self::assertSame(['Peugeot 3008 grise'], $titles($client->request('GET', '/admin/annonces?q=trabelsi')), 'By the name of the seller.');
        self::assertSame(['Peugeot 3008 grise'], $titles($client->request('GET', '/admin/annonces?q=leila@')), 'By the address of the seller.');
        self::assertSame(['Peugeot 308 brouillon'], $titles($client->request('GET', '/admin/annonces?q=brouillon&status=draft')));
        self::assertCount(3, $titles($client->request('GET', '/admin/annonces?status=nimporte-quoi')), 'An unknown status shows everything.');
        self::assertCount(0, $titles($client->request('GET', '/admin/annonces?q=zzz')));
        self::assertSelectorTextContains('.empty-state', 'Aucune annonce ne correspond');
    }

    public function testSearchTreatsPercentAndUnderscoreAsPlainCharacters(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $this->listing($seller, 'Peugeot 208');
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $crawler = $client->request('GET', '/admin/annonces?q=%25');

        self::assertCount(0, $crawler->filter('.data-table tbody tr'), 'A "%" does not match everything.');
    }

    public function testListingsCanBeSuspendedAndReactivatedFromTheListAndStayOnIt(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'), 'Peugeot 208 Allure');
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $crawler = $client->request('GET', '/admin/annonces');
        $client->submit($crawler->filter('form[action="/admin/annonces/'.$listing->getId().'/suspendre"]')->form());

        self::assertResponseRedirects('/admin/annonces', null, 'The answer comes back to the page of the button.');
        self::assertSame(ListingStatus::SUSPENDED, $this->reload($listing)->getStatus());

        $crawler = $client->request('GET', '/admin/annonces');
        $client->submit($crawler->filter('form[action="/admin/annonces/'.$listing->getId().'/reactiver"]')->form());
        self::assertResponseRedirects('/admin/annonces');
        self::assertSame(ListingStatus::PUBLISHED, $this->reload($listing)->getStatus());
    }

    public function testTheBackPageOfAButtonCannotBeAnythingElseThanAnAdminPage(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $this->post($client, '/admin/annonces/'.$listing->getId().'/suspendre', ['back' => 'https://evil.example/']);

        self::assertResponseRedirects('/admin/signalements', null, 'An address sent by the form is never followed.');
    }

    public function testPendingListingsLeadToTheModerationQueue(): void
    {
        $client = $this->start();
        $this->listing($this->user('seller@example.test'), 'En attente', ListingStatus::PENDING);
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $crawler = $client->request('GET', '/admin/annonces');

        self::assertCount(1, $crawler->filter('.data-table a[href="/admin/moderation"]'));
        self::assertCount(0, $crawler->filter('.data-table form'), 'A pending listing is judged in the queue, not suspended.');
    }

    public function testMembersCannotOpenTheList(): void
    {
        $client = $this->start();
        $client->loginUser($this->user('sami@example.test'));

        $client->request('GET', '/admin/annonces');

        self::assertResponseStatusCodeSame(403);
    }

    // ------------------------------------------------------------------ dashboard panels

    public function testDashboardCountsListingsByStatusAndLinksToThem(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $this->listing($seller, 'A');
        $this->listing($seller, 'B');
        $this->listing($seller, 'C', ListingStatus::DRAFT);
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $crawler = $client->request('GET', '/admin');

        $rows = $crawler->filter('section[aria-labelledby="status-title"] .mini-list__item')->each(static fn (Crawler $row): string => trim(preg_replace('/\s+/', ' ', $row->text())));
        self::assertCount(7, $rows, 'Every status is listed, even with none.');
        self::assertContains('Publiée 2', $rows);
        self::assertContains('Brouillon 1', $rows);
        self::assertContains('Vendue 0', $rows);
        self::assertCount(1, $crawler->filter('section[aria-labelledby="status-title"] a[href="/admin/annonces?status=published"]'));
    }

    public function testDashboardShowsTheLastDecisionsAndWhoTookThem(): void
    {
        $client = $this->start();
        $moderator = $this->user('moderator@example.test', ['ROLE_MODERATOR'], 'Ines', 'Moderatrice');
        $this->listing($this->user('seller@example.test'), 'Peugeot 208 Allure', ListingStatus::PENDING);
        $client->loginUser($moderator);

        $crawler = $client->request('GET', '/admin');
        self::assertSelectorTextContains('section[aria-labelledby="decisions-title"] .mini-list__title', 'Peugeot 208 Allure');
        self::assertStringContainsString('le vendeur', $crawler->filter('section[aria-labelledby="decisions-title"]')->text(), 'The seller sent it.');

        $pending = $this->em()->getRepository(ListingModerationLog::class)->findAll()[0]->getListing();
        $this->post($client, '/admin/moderation/'.$pending->getId().'/publier');

        $crawler = $client->request('GET', '/admin');
        $text = $crawler->filter('section[aria-labelledby="decisions-title"]')->text();
        self::assertStringContainsString('En attente de modération → Publiée', $text);
        self::assertStringContainsString('Ines Moderatrice', $text);
    }

    public function testDashboardSaysSoWhenNoDecisionWasTaken(): void
    {
        $client = $this->start();
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $client->request('GET', '/admin');

        self::assertSelectorTextContains('section[aria-labelledby="decisions-title"] .panel__text', 'Aucune décision');
    }

    // ------------------------------------------------------------------ brands and models

    public function testAdministratorSeesEveryBrandWithEveryModelActiveOrNot(): void
    {
        $client = $this->start();
        $model = $this->carModel();
        $retired = new CarModel($model->getBrand(), '106');
        $retired->setIsActive(false);
        $this->em->persist($retired);
        $emptyBrand = new Brand('Aston Martin');
        $emptyBrand->setIsActive(false);
        $this->em->persist($emptyBrand);
        $this->em->flush();
        $client->loginUser($this->user('admin@example.test', ['ROLE_ADMIN']));
        // The first request uses the same entity manager as the test: forget what the test created, as a real request would.
        $this->em->clear();

        $crawler = $client->request('GET', '/admin/marques');

        self::assertResponseIsSuccessful();
        self::assertSame(['Aston Martin', 'Peugeot'], array_map(static fn (string $text): string => trim(preg_replace('/\s+(Actif|Désactivé)$/', '', preg_replace('/\s+/', ' ', $text))), $crawler->filter('.panel__title')->each(static fn (Crawler $title): string => $title->text())));
        self::assertCount(2, $crawler->filter('.model-list__item'), 'Both models of Peugeot, the retired one too.');
        self::assertSelectorTextContains('.model-list', 'Aucun modèle pour cette marque.');
    }

    public function testModeratorsCannotManageBrands(): void
    {
        $client = $this->start();
        $model = $this->carModel();
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $client->request('GET', '/admin/marques');
        self::assertResponseStatusCodeSame(403);
        foreach (['/admin/marques/ajouter', '/admin/marques/'.$model->getBrand()->getId().'/modeles', '/admin/marques/'.$model->getBrand()->getId().'/basculer', '/admin/modeles/'.$model->getId().'/basculer'] as $address) {
            $this->post($client, $address, ['name' => 'Renault']);
            self::assertResponseStatusCodeSame(403, $address);
        }
        self::assertSame(1, $this->em()->getRepository(Brand::class)->count([]));
    }

    public function testAdministratorAddsABrandThenAModel(): void
    {
        $client = $this->start();
        $client->loginUser($this->user('admin@example.test', ['ROLE_ADMIN']));

        $this->post($client, '/admin/marques/ajouter', ['name' => '  Citroën ']);

        self::assertResponseRedirects('/admin/marques');
        $brand = $this->em()->getRepository(Brand::class)->findOneBy(['slug' => 'citroen']);
        self::assertNotNull($brand);
        self::assertSame('Citroën', $brand->getName());
        self::assertTrue($brand->isActive());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'La marque Citroën est ajoutée.');

        $this->post($client, '/admin/marques/'.$brand->getId().'/modeles', ['name' => 'C3 Aircross']);

        $models = $this->em()->getRepository(CarModel::class)->findBy(['brand' => $brand->getId()]);
        self::assertCount(1, $models);
        self::assertSame('c3-aircross', $models[0]->getSlug());
        self::assertTrue($models[0]->isActive());
    }

    public function testNewBrandAndModelAreOfferedToSellers(): void
    {
        $client = $this->start();
        $admin = $this->user('admin@example.test', ['ROLE_ADMIN']);
        $client->loginUser($admin);
        $this->post($client, '/admin/marques/ajouter', ['name' => 'Renault']);
        $brand = $this->em()->getRepository(Brand::class)->findOneBy(['slug' => 'renault']);
        $this->post($client, '/admin/marques/'.$brand->getId().'/modeles', ['name' => 'Clio']);

        $crawler = $client->request('GET', '/annonces/nouvelle');

        self::assertCount(1, $crawler->filter('select[name="listing[brand]"] option[value="renault"]'));
        self::assertCount(1, $crawler->filter('select[name="listing[carModel]"] optgroup[label="Renault"] option'));
    }

    public function testDuplicateAndInvalidNamesAreRefused(): void
    {
        $client = $this->start();
        $model = $this->carModel();
        $client->loginUser($this->user('admin@example.test', ['ROLE_ADMIN']));
        $brandId = $model->getBrand()->getId();

        foreach (['Peugeot', 'peugeot', ' PEUGEOT '] as $name) {
            $this->post($client, '/admin/marques/ajouter', ['name' => $name]);
            $client->followRedirect();
            self::assertSelectorTextContains('.flash--error', 'existe déjà', $name);
        }
        foreach (['', '   ', '!!!', str_repeat('a', 81)] as $name) {
            $this->post($client, '/admin/marques/ajouter', ['name' => $name]);
            $client->followRedirect();
            self::assertSelectorTextContains('.flash--error', 'Indiquez un nom', $name);
        }
        $this->post($client, '/admin/marques/'.$brandId.'/modeles', ['name' => '208']);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'existe déjà pour Peugeot');
        $this->post($client, '/admin/marques/'.$brandId.'/modeles', ['name' => '']);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'Indiquez un nom');

        self::assertSame(1, $this->em()->getRepository(Brand::class)->count([]));
        self::assertSame(1, $this->em()->getRepository(CarModel::class)->count([]));
    }

    public function testTwoBrandsCanHaveAModelWithTheSameName(): void
    {
        $client = $this->start();
        $this->carModel();
        $other = new Brand('Toyota');
        $this->em->persist($other);
        $this->em->flush();
        $client->loginUser($this->user('admin@example.test', ['ROLE_ADMIN']));

        $this->post($client, '/admin/marques/'.$other->getId().'/modeles', ['name' => '208']);

        self::assertSame(2, $this->em()->getRepository(CarModel::class)->count([]));
    }

    public function testDeactivatedBrandAndModelDisappearFromTheFormsButNotFromExistingListings(): void
    {
        $client = $this->start();
        $model = $this->carModel();
        $listing = $this->listing($this->user('seller@example.test'), 'Peugeot 208 Allure');
        $client->loginUser($this->user('admin@example.test', ['ROLE_ADMIN']));

        $this->post($client, '/admin/modeles/'.$model->getId().'/basculer');
        self::assertFalse($this->reload($model)->isActive());
        self::assertCount(0, $client->request('GET', '/annonces/nouvelle')->filter('select[name="listing[carModel]"] option[value!=""]'));

        $this->post($client, '/admin/modeles/'.$model->getId().'/basculer');
        self::assertTrue($this->reload($model)->isActive());
        self::assertCount(1, $client->request('GET', '/annonces/nouvelle')->filter('select[name="listing[carModel]"] option[value!=""]'));

        $this->post($client, '/admin/marques/'.$model->getBrand()->getId().'/basculer');
        self::assertFalse($this->reload($model->getBrand())->isActive());
        $form = $client->request('GET', '/annonces/nouvelle');
        self::assertCount(0, $form->filter('select[name="listing[brand]"] option[value!=""]'));
        self::assertCount(0, $form->filter('select[name="listing[carModel]"] option[value!=""]'));
        self::assertCount(0, $client->request('GET', '/annonces')->filter('select[name="brand"] option[value="peugeot"]'));
        self::assertStringContainsString('Peugeot 208 Allure', $client->request('GET', '/annonces')->html(), 'The listing that uses it stays.');
        $client->request('GET', '/annonces/'.$listing->getId().'-'.$listing->getSlug());
        self::assertResponseIsSuccessful();

        $this->post($client, '/admin/marques/'.$model->getBrand()->getId().'/basculer');
        self::assertTrue($this->reload($model->getBrand())->isActive());
    }

    public function testBrandActionsNeedTheTokenAPostAndAKnownRecord(): void
    {
        $client = $this->start();
        $model = $this->carModel();
        $client->loginUser($this->user('admin@example.test', ['ROLE_ADMIN']));

        $client->request('POST', '/admin/marques/ajouter', ['name' => 'Renault']);
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/admin/marques/ajouter');
        self::assertResponseStatusCodeSame(405);
        foreach (['/admin/marques/999999/modeles', '/admin/marques/999999/basculer', '/admin/modeles/999999/basculer'] as $address) {
            $this->post($client, $address, ['name' => 'Clio']);
            self::assertResponseStatusCodeSame(404, $address);
        }
        self::assertSame(1, $this->em()->getRepository(Brand::class)->count([]));
        self::assertTrue($this->reload($model)->isActive());
    }

    public function testNavigationOffersBrandsOnlyToAdministrators(): void
    {
        $client = $this->start();
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));
        $crawler = $client->request('GET', '/admin');
        self::assertCount(1, $crawler->filter('.space-nav a[href="/admin/annonces"]'));
        self::assertCount(0, $crawler->filter('.space-nav a[href="/admin/marques"]'));

        $client->loginUser($this->user('admin@example.test', ['ROLE_ADMIN']));
        self::assertCount(1, $client->request('GET', '/admin')->filter('.space-nav a[href="/admin/marques"]'));
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CarListing;
use App\Entity\DealerProfile;
use App\Entity\User;
use App\Enum\ListingStatus;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Dealers: the public directory and pages, creating a professional space, the dashboard, the public profile,
 * and the badge "verified by AUTOVISION" given by an administrator.
 */
final class DealersTest extends FunctionalTestCase
{
    // ------------------------------------------------------------------ directory

    public function testDirectoryListsDealersWithTheirListingsAndBrands(): void
    {
        $client = $this->start();
        $garage = $this->dealer('garage@example.test');
        $this->listing($garage, 'Peugeot 208 Allure');
        $this->listing($garage, 'Peugeot 208 GT');
        $this->listing($garage, 'Brouillon', ListingStatus::DRAFT);
        $empty = $this->dealer('empty@example.test', 'Autre Garage');
        $this->change($empty->getDealerProfile(), static fn (DealerProfile $profile) => $profile->setCompanyName('Zéro Annonce')->setCity('Sfax'));
        $this->em->clear();

        $crawler = $client->request('GET', '/concessionnaires');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.section-heading__intro', '2 concessionnaires');
        $cards = $crawler->filter('.dealer-card');
        self::assertCount(2, $cards);
        self::assertStringContainsString('Garage El Amen', $cards->eq(0)->text());
        self::assertStringContainsString('2 annonces', $cards->eq(0)->text(), 'Only the published ones count.');
        self::assertStringContainsString('Peugeot', $cards->eq(0)->text());
        self::assertStringContainsString('Zéro Annonce', $cards->eq(1)->text());
        self::assertStringContainsString('Aucune annonce', $cards->eq(1)->text());
    }

    public function testDirectoryCanBeFilteredByNameAndCity(): void
    {
        $client = $this->start();
        $this->dealer('a@example.test');
        $second = $this->dealer('b@example.test', 'Autre');
        $this->change($second->getDealerProfile(), static fn (DealerProfile $profile) => $profile->setCompanyName('Auto Sousse')->setCity('Sousse'));
        $names = static fn (Crawler $page): array => $page->filter('.dealer-card__name')->each(static fn (Crawler $name): string => trim($name->text()));

        self::assertSame(['Auto Sousse'], $names($client->request('GET', '/concessionnaires?name=sousse')), 'A word of the name, whatever its case.');
        self::assertSame(['Auto Sousse'], $names($client->request('GET', '/concessionnaires?city=Sousse')));
        self::assertSame(['Garage El Amen'], $names($client->request('GET', '/concessionnaires?city=Tunis')));
        self::assertSame([], $names($client->request('GET', '/concessionnaires?name=sousse&city=Tunis')));
        self::assertSelectorTextContains('.empty-state', 'Aucun concessionnaire ne correspond');
        self::assertCount(2, $names($client->request('GET', '/concessionnaires?name=')));
        self::assertSame(['Auto Sousse', 'Garage El Amen'], $names($client->request('GET', '/concessionnaires')), 'By name.');
        $crawler = $client->request('GET', '/concessionnaires?city=Sousse');
        self::assertSame('Sousse', $crawler->filter('select[name="city"] option[selected]')->attr('value'), 'The form keeps the chosen city.');
        self::assertSame(['', 'Sousse', 'Tunis'], $crawler->filter('select[name="city"] option')->each(static fn (Crawler $option): string => (string) $option->attr('value')));
    }

    public function testNameSearchTreatsPercentAsAPlainCharacter(): void
    {
        $client = $this->start();
        $this->dealer();

        self::assertCount(0, $client->request('GET', '/concessionnaires?name=%25')->filter('.dealer-card'));
    }

    public function testDirectoryHidesDealersWhoseAccountIsDisabled(): void
    {
        $client = $this->start();
        $away = $this->dealer('away@example.test');
        $this->dealer('here@example.test', 'Ici');
        $this->change($away->getDealerProfile(), static fn (DealerProfile $profile) => $profile->setCompanyName('Parti'));
        $this->change($away, static fn (User $user) => $user->setIsActive(false));

        $crawler = $client->request('GET', '/concessionnaires');

        self::assertSame(['Ici'], $crawler->filter('.dealer-card__name')->each(static fn (Crawler $name): string => trim($name->text())));
        $client->request('GET', '/concessionnaires/parti');
        self::assertResponseStatusCodeSame(404);
    }

    public function testVerifiedDealersCarryTheBadge(): void
    {
        $client = $this->start();
        $dealer = $this->dealer();

        self::assertCount(0, $client->request('GET', '/concessionnaires')->filter('.dealer-card__verified'));

        $this->change($dealer->getDealerProfile(), static fn (DealerProfile $profile) => $profile->setVerifiedAt(new \DateTimeImmutable()));

        $client->request('GET', '/concessionnaires');
        self::assertSelectorTextContains('.dealer-card__verified', 'Vérifié par AUTOVISION');
        $client->request('GET', '/concessionnaires/garage-el-amen');
        self::assertSelectorTextContains('.dealer-card__verified', 'Vérifié par AUTOVISION');
    }

    public function testEmptyDirectorySaysSo(): void
    {
        $client = $this->start();

        $client->request('GET', '/concessionnaires');

        self::assertSelectorTextContains('.empty-state', 'Aucun concessionnaire ne correspond');
    }

    // ------------------------------------------------------------------ a dealer's page

    public function testDealerPageShowsTheProfileAndOnlyThePublishedStock(): void
    {
        $client = $this->start();
        $dealer = $this->dealer();
        $this->change($dealer->getDealerProfile(), static fn (DealerProfile $profile) => $profile
            ->setDescription("Première ligne.\nSeconde <b>ligne</b>.")
            ->setAddress('12 rue de l\'Exemple, Tunis')
            ->setContactEmail('contact@garage.test')
            ->setWebsite('https://garage.test'));
        $this->listing($dealer, 'Peugeot 208 Allure');
        $this->listing($dealer, 'Brouillon caché', ListingStatus::DRAFT);
        $this->listing($this->user('other@example.test'), 'Annonce d\'un autre');

        $crawler = $client->request('GET', '/concessionnaires/garage-el-amen');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Garage El Amen');
        self::assertSame(['Peugeot 208 Allure'], $crawler->filter('.listing-card__title')->each(static fn (Crawler $title): string => trim($title->text())));
        self::assertSame('tel:+21671000000', $crawler->filter('a[href^="tel:"]')->attr('href'));
        $text = $crawler->filter('.dealer-info, .seller-box')->text();
        self::assertStringContainsString('12 rue de l\'Exemple, Tunis', $text);
        self::assertStringContainsString('contact@garage.test', $text);
        self::assertStringContainsString('https://garage.test', $text);
        self::assertStringContainsString('Peugeot', $text, 'The brands it sells.');
        self::assertStringContainsString('<br', $crawler->filter('.dealer-info__text')->html(), 'Line breaks are kept.');
        self::assertStringContainsString('&lt;b&gt;ligne&lt;/b&gt;', $crawler->filter('.dealer-info__text')->html(), 'But the text is escaped.');
        self::assertCount(1, $crawler->filter('a[href="#stock"]'));
    }

    public function testOptionalDetailsAreLeftOutAndAnEmptyStockSaysSo(): void
    {
        $client = $this->start();
        $this->dealer();

        $crawler = $client->request('GET', '/concessionnaires/garage-el-amen');

        $text = $crawler->filter('.seller-box')->text();
        self::assertStringNotContainsString('Adresse', $text);
        self::assertStringNotContainsString('E-mail', $text);
        self::assertStringNotContainsString('Site web', $text);
        self::assertStringContainsString('Téléphone', $text);
        self::assertSelectorTextContains('#stock .empty-state', 'Aucune annonce publiée pour le moment.');
        self::assertCount(0, $crawler->filter('a[href="#stock"]'), 'Nothing to jump to.');
    }

    public function testUnknownOrMalformedSlugIsNotFound(): void
    {
        $client = $this->start();

        $client->request('GET', '/concessionnaires/ce-garage-nexiste-pas');
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', '/concessionnaires/AVEC_MAJUSCULES');
        self::assertResponseStatusCodeSame(404);
    }

    // ------------------------------------------------------------------ creating the professional space

    public function testVisitorsAreSentToSignInToCreateASpace(): void
    {
        $client = $this->start();

        $client->request('GET', '/compte/pro/creer');

        self::assertResponseRedirects('/connexion');
    }

    public function testMemberCreatesAProfessionalSpaceAndImmediatelyHasTheDealerRole(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $client->loginUser($member);

        $client->request('GET', '/compte/pro');
        self::assertResponseStatusCodeSame(403, 'Not a dealer yet.');

        $this->submitCreation($client, ['dealer_profile[companyName]' => 'Garage Neuf', 'dealer_profile[phone]' => '+216 71 123 456', 'dealer_profile[city]' => 'Sousse']);

        self::assertResponseRedirects('/compte/pro');
        $profile = $this->em()->getRepository(DealerProfile::class)->findOneBy(['slug' => 'garage-neuf']);
        self::assertNotNull($profile);
        self::assertSame($member->getId(), $profile->getOwner()->getId());
        self::assertSame('Sousse', $profile->getCity());
        self::assertFalse($profile->isVerified(), 'The badge is given by an administrator, not by the dealer.');

        $client->followRedirect();
        self::assertResponseIsSuccessful('The session already knows the new role.');
        self::assertSelectorTextContains('.flash--success', 'espace professionnel est créé');
        self::assertSelectorTextContains('h1', 'Garage Neuf');
    }

    public function testOptionalDetailsCanBeGivenAtCreation(): void
    {
        $client = $this->start();
        $client->loginUser($this->user('sami@example.test'));

        $this->submitCreation($client, [
            'dealer_profile[companyName]' => '  Garage Neuf ',
            'dealer_profile[address]' => '5 avenue Habib Bourguiba',
            'dealer_profile[contactEmail]' => 'contact@garage-neuf.test',
            'dealer_profile[website]' => 'garage-neuf.test',
            'dealer_profile[description]' => 'Voitures de qualité.',
        ]);

        $profile = $this->em()->getRepository(DealerProfile::class)->findOneBy(['slug' => 'garage-neuf']);
        self::assertSame('Garage Neuf', $profile->getCompanyName());
        self::assertSame('5 avenue Habib Bourguiba', $profile->getAddress());
        self::assertSame('contact@garage-neuf.test', $profile->getContactEmail());
        self::assertSame('https://garage-neuf.test', $profile->getWebsite(), 'The missing "https://" is added.');
        self::assertSame('Voitures de qualité.', $profile->getDescription());
    }

    public function testMemberPhoneIsProposedAndEmptyOptionalFieldsAreStoredAsNull(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $member->setPhone('+216 20 111 222');
        $this->em->flush();
        $client->loginUser($member);

        $crawler = $client->request('GET', '/compte/pro/creer');
        self::assertSame('+216 20 111 222', $crawler->filter('input[name="dealer_profile[phone]"]')->attr('value'));

        $this->submitCreation($client, ['dealer_profile[companyName]' => 'Garage Neuf']);

        $profile = $this->em()->getRepository(DealerProfile::class)->findOneBy(['slug' => 'garage-neuf']);
        self::assertNull($profile->getAddress());
        self::assertNull($profile->getContactEmail());
        self::assertNull($profile->getWebsite());
        self::assertNull($profile->getDescription());
    }

    public function testTwoCompaniesWithTheSameNameGetDifferentAddresses(): void
    {
        $client = $this->start();
        $this->dealer('first@example.test');
        $client->loginUser($this->user('second@example.test'));

        $this->submitCreation($client, ['dealer_profile[companyName]' => 'Garage El Amen']);

        self::assertResponseRedirects('/compte/pro');
        self::assertNotNull($this->em()->getRepository(DealerProfile::class)->findOneBy(['slug' => 'garage-el-amen-2']));
        $client->request('GET', '/concessionnaires/garage-el-amen-2');
        self::assertResponseIsSuccessful();
    }

    public function testInvalidCreationIsShownBackWithMessages(): void
    {
        $client = $this->start();
        $client->loginUser($this->user('sami@example.test'));

        $this->submitCreation($client, ['dealer_profile[companyName]' => '', 'dealer_profile[phone]' => 'appelez-moi', 'dealer_profile[city]' => '', 'dealer_profile[contactEmail]' => 'pas-un-email']);

        self::assertResponseStatusCodeSame(422);
        self::assertGreaterThanOrEqual(4, $client->getCrawler()->filter('.field--invalid')->count());
        self::assertSame(0, $this->em()->getRepository(DealerProfile::class)->count([]));
    }

    public function testADealerIsSentToTheirDashboardInsteadOfCreatingASecondSpace(): void
    {
        $client = $this->start();
        $client->loginUser($this->dealer());

        $client->request('GET', '/compte/pro/creer');

        self::assertResponseRedirects('/compte/pro');
    }

    public function testListingOfANewDealerIsADealerListing(): void
    {
        $client = $this->start();
        $client->loginUser($this->user('sami@example.test'));
        $this->submitCreation($client, ['dealer_profile[companyName]' => 'Garage Neuf']);

        $crawler = $client->request('GET', '/annonces/nouvelle');

        self::assertSame('Concessionnaire', trim($crawler->filter('.field__static')->text()));
    }

    // ------------------------------------------------------------------ dashboard and public profile

    public function testDashboardShowsRealFigures(): void
    {
        $client = $this->start();
        $dealer = $this->dealer();
        $first = $this->listing($dealer, 'Une');
        $this->listing($dealer, 'Deux');
        $this->listing($dealer, 'En attente', ListingStatus::PENDING);
        $this->listing($dealer, 'Vendue', ListingStatus::SOLD);
        $this->change($first, static fn (CarListing $listing) => $listing->incrementViewCount()->incrementViewCount()->incrementViewCount());
        $this->listing($this->user('other@example.test'), 'D\'un autre');
        $client->loginUser($dealer);
        $this->em->clear();

        $crawler = $client->request('GET', '/compte/pro');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Garage El Amen');
        self::assertSame(['2', '1', '3', '0'], $crawler->filter('.kpi__value')->each(static fn (Crawler $value): string => trim($value->text())), 'Published, waiting, views of the published ones, unread conversations.');
        self::assertCount(4, $crawler->filter('section[aria-labelledby="recent-title"] .mini-list__item'), 'The four most recent, whatever their status.');
    }

    public function testDashboardChecklistFollowsTheProfile(): void
    {
        $client = $this->start();
        $dealer = $this->dealer();
        $client->loginUser($dealer);

        $crawler = $client->request('GET', '/compte/pro');
        self::assertCount(3, $crawler->filter('.checklist__item--todo'));
        self::assertCount(0, $crawler->filter('.checklist__item--done'));
        self::assertStringContainsString('pas encore vérifié', $crawler->filter('section[aria-labelledby="profile-title"]')->text());

        $this->change($dealer->getDealerProfile(), static fn (DealerProfile $profile) => $profile->setDescription('Bonjour')->setAddress('Tunis')->setWebsite('https://garage.test')->setVerifiedAt(new \DateTimeImmutable()));

        $crawler = $client->request('GET', '/compte/pro');
        self::assertCount(0, $crawler->filter('.checklist__item--todo'));
        self::assertCount(3, $crawler->filter('.checklist__item--done'));
        self::assertStringContainsString('Vérifié par AUTOVISION', $crawler->filter('section[aria-labelledby="profile-title"]')->text());
        self::assertCount(1, $crawler->filter('a[href="/concessionnaires/garage-el-amen"]'));
        self::assertCount(1, $crawler->filter('a[href="/compte/pro/profil"]'));
    }

    public function testDealerEditsTheirPublicProfileAndTheAddressOfThePageStays(): void
    {
        $client = $this->start();
        $dealer = $this->dealer();
        $client->loginUser($dealer);

        $crawler = $client->request('GET', '/compte/pro/profil');
        self::assertSame('Garage El Amen', $crawler->filter('input[name="dealer_profile[companyName]"]')->attr('value'));
        $client->submit($crawler->selectButton('Enregistrer')->form([
            'dealer_profile[companyName]' => 'Garage El Amen Premium',
            'dealer_profile[city]' => 'La Marsa',
            'dealer_profile[description]' => 'Nouvelle présentation.',
        ]));

        self::assertResponseRedirects('/compte/pro');
        $profile = $this->em()->getRepository(DealerProfile::class)->find($dealer->getDealerProfile()->getId());
        self::assertSame('Garage El Amen Premium', $profile->getCompanyName());
        self::assertSame('garage-el-amen', $profile->getSlug(), 'Renaming does not move the page.');
        self::assertSame('La Marsa', $profile->getCity());
        $client->request('GET', '/concessionnaires/garage-el-amen');
        self::assertSelectorTextContains('h1', 'Garage El Amen Premium');
    }

    public function testInvalidProfileChangesAreRefused(): void
    {
        $client = $this->start();
        $dealer = $this->dealer();
        $client->loginUser($dealer);

        $crawler = $client->request('GET', '/compte/pro/profil');
        $client->submit($crawler->selectButton('Enregistrer')->form(['dealer_profile[companyName]' => '', 'dealer_profile[website]' => 'pas une adresse']));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Garage El Amen', $this->em()->getRepository(DealerProfile::class)->find($dealer->getDealerProfile()->getId())->getCompanyName());
    }

    public function testOnlyADealerCanEditAPublicProfileAndVisitorsMustSignIn(): void
    {
        $client = $this->start();
        $client->request('GET', '/compte/pro/profil');
        self::assertResponseRedirects('/connexion');

        $client->loginUser($this->user('sami@example.test'));
        $client->request('GET', '/compte/pro/profil');
        self::assertResponseStatusCodeSame(403);
    }

    // ------------------------------------------------------------------ navigation

    public function testNavigationOffersTheRightEntry(): void
    {
        $client = $this->start();
        $client->loginUser($this->user('sami@example.test'));
        $crawler = $client->request('GET', '/compte');
        self::assertCount(1, $crawler->filter('.space-nav a[href="/compte/pro/creer"]'));
        self::assertCount(0, $crawler->filter('.space-nav a[href="/compte/pro"]'));

        $client->loginUser($this->dealer());
        $crawler = $client->request('GET', '/compte');
        self::assertCount(1, $crawler->filter('.space-nav a[href="/compte/pro"]'));
        self::assertCount(0, $crawler->filter('.space-nav a[href="/compte/pro/creer"]'));
    }

    public function testTheHomepageAndTheFooterLeadToTheCreationOfASpace(): void
    {
        $client = $this->start();

        $crawler = $client->request('GET', '/');

        self::assertCount(1, $crawler->filter('#concessionnaires a.button[href="/compte/pro/creer"]'));
        self::assertCount(1, $crawler->filter('footer a[href="/compte/pro/creer"]'));
        self::assertCount(0, $crawler->filter('#concessionnaires [data-soon]'));
    }

    // ------------------------------------------------------------------ the badge

    public function testAdministratorGivesAndTakesBackTheBadge(): void
    {
        $client = $this->start();
        $dealer = $this->dealer();
        $client->loginUser($this->user('admin@example.test', ['ROLE_ADMIN']));

        $crawler = $client->request('GET', '/admin/utilisateurs');
        self::assertStringContainsString('Vérifier le concessionnaire', $crawler->filter('form[action="/admin/utilisateurs/'.$dealer->getId().'/verifier"]')->text());
        $client->submit($crawler->filter('form[action="/admin/utilisateurs/'.$dealer->getId().'/verifier"]')->form());

        self::assertResponseRedirects('/admin/utilisateurs');
        self::assertTrue($this->em()->getRepository(DealerProfile::class)->find($dealer->getDealerProfile()->getId())->isVerified());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Garage El Amen est vérifié');

        $crawler = $client->request('GET', '/admin/utilisateurs');
        self::assertStringContainsString('Retirer la vérification', $crawler->filter('form[action="/admin/utilisateurs/'.$dealer->getId().'/verifier"]')->text());
        $client->submit($crawler->filter('form[action="/admin/utilisateurs/'.$dealer->getId().'/verifier"]')->form());
        self::assertFalse($this->em()->getRepository(DealerProfile::class)->find($dealer->getDealerProfile()->getId())->isVerified());
    }

    public function testOnlyDealersCanBeVerifiedAndOnlyByAnAdministrator(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $dealer = $this->dealer();
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        $this->post($client, '/admin/utilisateurs/'.$dealer->getId().'/verifier');
        self::assertResponseStatusCodeSame(403);

        $client->loginUser($this->user('admin@example.test', ['ROLE_ADMIN']));
        $this->post($client, '/admin/utilisateurs/'.$member->getId().'/verifier');
        self::assertResponseRedirects('/admin/utilisateurs');
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'pas d\'espace professionnel');
        self::assertCount(0, $client->getCrawler()->filter('form[action="/admin/utilisateurs/'.$member->getId().'/verifier"]'), 'No button for a plain member.');
    }

    // ------------------------------------------------------------------ helpers

    /**
     * Fills the creation form like a browser would, then replaces the given values.
     *
     * @param array<string, string> $changes
     */
    private function submitCreation(\Symfony\Bundle\FrameworkBundle\KernelBrowser $client, array $changes): void
    {
        $crawler = $client->request('GET', '/compte/pro/creer');
        $form = $crawler->selectButton('Créer mon espace pro')->form(array_merge([
            'dealer_profile[companyName]' => 'Garage Neuf',
            'dealer_profile[phone]' => '+216 71 123 456',
            'dealer_profile[city]' => 'Tunis',
        ], $changes));
        $client->submit($form);
    }
}

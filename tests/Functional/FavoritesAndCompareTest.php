<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CarListing;
use App\Entity\Favorite;
use App\Enum\ListingStatus;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The heart of a card (favourites, for members) and the comparison (for everybody, kept in the session).
 */
final class FavoritesAndCompareTest extends FunctionalTestCase
{
    // ------------------------------------------------------------------ favourites

    public function testVisitorsAreSentToSignInAndSeeALoginLinkInsteadOfAHeartForm(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));

        $client->request('GET', '/favoris');
        self::assertResponseRedirects('/connexion');
        $client->request('POST', '/annonces/'.$listing->getId().'/favori');
        self::assertResponseRedirects('/connexion');

        $crawler = $client->request('GET', '/annonces');
        self::assertCount(0, $crawler->filter('form[action$="/favori"]'));
        self::assertCount(1, $crawler->filter('.listing-card a.listing-card__favorite[href="/connexion"]'));
    }

    public function testMemberAddsAListingToTheirFavoritesFromACard(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $listing = $this->listing($this->user('seller@example.test'), 'Peugeot 208 Allure');
        $client->loginUser($member);

        $crawler = $client->request('GET', '/annonces');
        self::assertCount(0, $crawler->filter('.listing-card__favorite.is-active'));
        $client->submit($crawler->filter('form[action="/annonces/'.$listing->getId().'/favori"]')->form());

        self::assertResponseRedirects('/annonces', null, 'The member goes back to the page of the button.');
        $favorites = $this->em()->getRepository(Favorite::class)->findAll();
        self::assertCount(1, $favorites);
        self::assertSame($listing->getId(), $favorites[0]->getListing()->getId());
        self::assertSame($member->getId(), $favorites[0]->getUser()->getId());

        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'ajoutée à vos favoris');
        self::assertCount(1, $client->getCrawler()->filter('.listing-card__favorite.is-active'));

        $crawler = $client->request('GET', '/favoris');
        self::assertSelectorTextContains('.section-heading__intro', '1 favori');
        self::assertSame(['Peugeot 208 Allure'], $crawler->filter('.listing-card__title')->each(static fn (Crawler $title): string => trim($title->text())));
    }

    public function testTheHeartIsFilledOnlyOnTheFavoritedCards(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $seller = $this->user('seller@example.test');
        $liked = $this->listing($seller, 'Aimée');
        $this->listing($seller, 'Ignorée');
        $this->em->persist(new Favorite($member, $liked));
        $this->em->flush();
        $client->loginUser($member);

        $crawler = $client->request('GET', '/annonces');

        self::assertCount(1, $crawler->filter('.listing-card__favorite.is-active'));
        self::assertCount(1, $crawler->filter('.listing-card__favorite[aria-pressed="true"]'));
        $liked = $crawler->filter('.listing-card')->reduce(static fn (Crawler $card): bool => $card->filter('.listing-card__favorite.is-active')->count() > 0);
        self::assertSame('Aimée', trim($liked->filter('.listing-card__title')->text()));
    }

    public function testTheSameButtonTakesTheListingOutAgain(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $listing = $this->listing($this->user('seller@example.test'));
        $this->em->persist(new Favorite($member, $listing));
        $this->em->flush();
        $client->loginUser($member);

        $crawler = $client->request('GET', '/favoris');
        $client->submit($crawler->filter('form[action="/annonces/'.$listing->getId().'/favori"]')->form());

        self::assertSame(0, $this->em()->getRepository(Favorite::class)->count([]));
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'retirée de vos favoris');
        self::assertSelectorTextContains('.empty-state', 'Aucun favori pour le moment');
    }

    public function testListingPageHasTheSameButtons(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));
        $client->loginUser($this->user('sami@example.test'));

        $crawler = $client->request('GET', '/annonces/'.$listing->getId().'-'.$listing->getSlug());
        self::assertStringContainsString('Ajouter aux favoris', $crawler->filter('.listing-detail__actions--secondary')->text());
        $client->submit($crawler->filter('.listing-detail__actions--secondary form[action$="/favori"]')->form());

        self::assertResponseRedirects('/annonces/'.$listing->getId().'-'.$listing->getSlug(), null, 'Back to the listing.');
        self::assertSame(1, $this->em()->getRepository(Favorite::class)->count([]));
        $crawler = $client->request('GET', '/annonces/'.$listing->getId().'-'.$listing->getSlug());
        self::assertStringContainsString('Retirer des favoris', $crawler->filter('.listing-detail__actions--secondary')->text());
    }

    public function testMemberOnlySeesTheirOwnFavoritesNewestFirst(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $other = $this->user('other@example.test');
        $seller = $this->user('seller@example.test');
        $old = $this->listing($seller, 'Ajoutée en premier');
        $recent = $this->listing($seller, 'Ajoutée en dernier');
        $notMine = $this->listing($seller, 'Favori de quelqu\'un d\'autre');
        $first = new Favorite($member, $old);
        $second = new Favorite($member, $recent);
        $this->em->persist($first);
        $this->em->persist($second);
        $this->em->persist(new Favorite($other, $notMine));
        $this->em->flush();
        $this->setCreatedAt($first, '-3 days');
        $this->setCreatedAt($second, '-1 day');
        $client->loginUser($member);

        $crawler = $client->request('GET', '/favoris');

        self::assertSame(['Ajoutée en dernier', 'Ajoutée en premier'], $crawler->filter('.listing-card__title')->each(static fn (Crawler $title): string => trim($title->text())));
        self::assertSelectorTextContains('.section-heading__intro', '2 favoris');
    }

    public function testFavoritesNoLongerPublishedOrOfADisabledAccountAreNotShownButStayRemovable(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $seller = $this->user('seller@example.test');
        $gone = $this->listing($seller, 'Vendue depuis', ListingStatus::SOLD);
        $kept = $this->listing($this->user('other-seller@example.test'), 'Toujours là');
        $hiddenOwner = $this->user('disabled@example.test');
        $hidden = $this->listing($hiddenOwner, 'D\'un compte désactivé');
        foreach ([$gone, $kept, $hidden] as $listing) {
            $this->em->persist(new Favorite($member, $listing));
        }
        $hiddenOwner->setIsActive(false);
        $this->em->flush();
        $client->loginUser($member);

        $crawler = $client->request('GET', '/favoris');
        self::assertSame(['Toujours là'], $crawler->filter('.listing-card__title')->each(static fn (Crawler $title): string => trim($title->text())));

        // A favourite whose listing is no longer public can still be taken out (by a direct request).
        $client->request('POST', '/annonces/'.$gone->getId().'/favori', ['_token' => $this->token($client)], [], ['HTTP_REFERER' => '']);
        self::assertSame(2, $this->em()->getRepository(Favorite::class)->count([]));
    }

    public function testOnlyAPublishedListingCanBecomeAFavorite(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $draft = $this->listing($seller, 'Brouillon', ListingStatus::DRAFT);
        $published = $this->listing($seller, 'En ligne');
        $client->loginUser($this->user('sami@example.test'));
        $token = $this->token($client);

        $client->request('POST', '/annonces/'.$draft->getId().'/favori', ['_token' => $token]);
        self::assertResponseStatusCodeSame(404);
        $client->request('POST', '/annonces/999999/favori', ['_token' => $token]);
        self::assertResponseStatusCodeSame(404);
        self::assertSame(0, $this->em()->getRepository(Favorite::class)->count([]));

        // Without any Referer the member lands on the page of their favourites.
        $client->request('POST', '/annonces/'.$published->getId().'/favori', ['_token' => $token], [], ['HTTP_REFERER' => '']);
        self::assertResponseRedirects('/favoris');
    }

    public function testFavoriteButtonNeedsTheTokenAndAPost(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));
        $client->loginUser($this->user('sami@example.test'));

        $client->request('POST', '/annonces/'.$listing->getId().'/favori');
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/annonces/'.$listing->getId().'/favori');
        self::assertResponseStatusCodeSame(405);
        self::assertSame(0, $this->em()->getRepository(Favorite::class)->count([]));
    }

    public function testTheMemberGoesBackToThePageOfTheButtonNeverToAnotherSite(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));
        $client->loginUser($this->user('sami@example.test'));
        $token = $this->token($client);

        $client->request('POST', '/annonces/'.$listing->getId().'/favori', ['_token' => $token], [], ['HTTP_REFERER' => 'http://localhost/annonces?brand=peugeot&sort=price_asc']);
        self::assertResponseRedirects('/annonces?brand=peugeot&sort=price_asc');

        $client->request('POST', '/annonces/'.$listing->getId().'/favori', ['_token' => $token], [], ['HTTP_REFERER' => 'https://evil.example/phishing']);
        self::assertResponseRedirects('/favoris', null, 'A page of another site is never followed.');
        $client->request('POST', '/annonces/'.$listing->getId().'/favori', ['_token' => $token], [], ['HTTP_REFERER' => 'http://localhost.evil.example/x']);
        self::assertResponseRedirects('/favoris');
        $client->request('POST', '/annonces/'.$listing->getId().'/favori', ['_token' => $token], [], ['HTTP_REFERER' => 'http://localhost//evil.example']);
        self::assertResponseRedirects('/favoris');
    }

    // ------------------------------------------------------------------ comparison

    public function testVisitorBuildsAComparisonInTheOrderOfTheirChoices(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $first = $this->listing($seller, 'Première');
        $second = $this->listing($seller, 'Deuxième');
        $third = $this->listing($seller, 'Troisième');

        $this->addToCompare($client, $third);
        $this->addToCompare($client, $first);
        $crawler = $client->request('GET', '/comparer');

        self::assertResponseIsSuccessful();
        self::assertSame(['Troisième', 'Première'], $crawler->filter('.compare-table__title')->each(static fn (Crawler $title): string => trim($title->text())));
        self::assertCount(1, $crawler->filter('.compare-table__slot'), 'There is room for a third vehicle.');

        $this->addToCompare($client, $second);
        $crawler = $client->request('GET', '/comparer');
        self::assertCount(3, $crawler->filter('.compare-table__vehicle'));
        self::assertCount(0, $crawler->filter('.compare-table__slot'), 'Full: no free place.');
    }

    public function testEveryRowOfTheTableHasOneCellPerColumn(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $one = $this->listing($seller, 'Une');
        $two = $this->listing($seller, 'Deux');
        $this->addToCompare($client, $one);
        $this->addToCompare($client, $two);

        $crawler = $client->request('GET', '/comparer');

        $rows = $crawler->filter('.compare-table tbody tr:not(.compare-table__group)');
        self::assertCount(15, $rows);
        $rows->each(static function (Crawler $row): void {
            self::assertCount(4, $row->filter('th, td'), 'Title of the row, two vehicles, the free place.');
        });
        self::assertCount(4, $crawler->filter('.compare-table__group'));
    }

    public function testMissingCharacteristicsShowADashNotAnEmptyUnit(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));
        $this->addToCompare($client, $listing);

        $text = $client->request('GET', '/comparer')->filter('.compare-table')->text();

        self::assertStringNotContainsString(' ch', $text, 'No power given: no "ch" alone.');
        self::assertStringNotContainsString('cm³', $text);
        self::assertMatchesRegularExpression('/Puissance\s*-/', $text);
    }

    public function testAFourthListingIsRefusedWithAMessage(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $listings = [];
        foreach (['A', 'B', 'C', 'D'] as $title) {
            $listings[] = $this->listing($seller, 'Annonce '.$title);
        }
        foreach (\array_slice($listings, 0, 3) as $listing) {
            $this->addToCompare($client, $listing);
        }

        $this->addToCompare($client, $listings[3]);

        self::assertSelectorTextContains('.flash--error', 'Le comparateur est plein (3 véhicules au maximum)');
        $crawler = $client->request('GET', '/comparer');
        self::assertNotContains('Annonce D', $crawler->filter('.compare-table__title')->each(static fn (Crawler $title): string => trim($title->text())));
    }

    public function testAddingTheSameListingTwiceChangesNothing(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));

        $this->addToCompare($client, $listing);
        // The card now offers to remove it: the second "add" is a direct request, with the token of that form.
        $token = $client->request('GET', '/annonces')->filter('form[action$="/retirer"] input[name="_token"]')->attr('value');
        $client->request('POST', '/comparer/'.$listing->getId().'/ajouter', ['_token' => $token], [], ['HTTP_REFERER' => '']);
        self::assertResponseRedirects('/comparer');

        self::assertCount(1, $client->request('GET', '/comparer')->filter('.compare-table__vehicle'));
    }

    public function testListingIsRemovedFromTheComparison(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $keep = $this->listing($seller, 'À garder');
        $drop = $this->listing($seller, 'À retirer');
        $this->addToCompare($client, $keep);
        $this->addToCompare($client, $drop);

        $crawler = $client->request('GET', '/comparer');
        $client->submit($crawler->filter('form[action="/comparer/'.$drop->getId().'/retirer"]')->form());

        self::assertResponseRedirects('/comparer');
        $crawler = $client->followRedirect();
        self::assertSame(['À garder'], $crawler->filter('.compare-table__title')->each(static fn (Crawler $title): string => trim($title->text())));
    }

    public function testEmptyComparisonSaysSo(): void
    {
        $client = $this->start();

        $client->request('GET', '/comparer');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.empty-state', 'Aucun véhicule à comparer');
    }

    public function testAListingThatIsNotPublishedAnyMoreLeavesTheComparison(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $stays = $this->listing($seller, 'Toujours en ligne');
        $sold = $this->listing($seller, 'Bientôt vendue');
        $this->addToCompare($client, $stays);
        $this->addToCompare($client, $sold);

        $this->change($sold, static fn (CarListing $listing) => $listing->changeStatus(ListingStatus::SOLD));

        $crawler = $client->request('GET', '/comparer');
        self::assertSame(['Toujours en ligne'], $crawler->filter('.compare-table__title')->each(static fn (Crawler $title): string => trim($title->text())));
    }

    public function testOnlyAPublishedListingCanBeCompared(): void
    {
        $client = $this->start();
        $draft = $this->listing($this->user('seller@example.test'), 'Brouillon', ListingStatus::DRAFT);
        $published = $this->listing($this->user('other@example.test'), 'En ligne');
        $crawler = $client->request('GET', '/annonces');
        $token = $crawler->filter('form[action$="/ajouter"] input[name="_token"]')->attr('value');

        $client->request('POST', '/comparer/'.$draft->getId().'/ajouter', ['_token' => $token]);
        self::assertResponseStatusCodeSame(404);
        $client->request('POST', '/comparer/999999/ajouter', ['_token' => $token]);
        self::assertResponseStatusCodeSame(404);
        $client->request('POST', '/comparer/'.$published->getId().'/ajouter', ['_token' => $token], [], ['HTTP_REFERER' => '']);
        self::assertResponseRedirects('/comparer');
    }

    public function testComparisonButtonsNeedTheTokenAndAPost(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));

        $client->request('POST', '/comparer/'.$listing->getId().'/ajouter');
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', '/comparer/'.$listing->getId().'/retirer');
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/comparer/'.$listing->getId().'/ajouter');
        self::assertResponseStatusCodeSame(405);
    }

    public function testTheCardShowsWhichListingsAreBeingCompared(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $chosen = $this->listing($seller, 'Choisie');
        $this->listing($seller, 'Pas choisie');
        $this->addToCompare($client, $chosen);

        $crawler = $client->request('GET', '/annonces');

        self::assertCount(1, $crawler->filter('.listing-card__compare.is-active'));
        self::assertCount(1, $crawler->filter('form[action="/comparer/'.$chosen->getId().'/retirer"]'));
    }

    public function testAVisitorWhoNeverComparedDoesNotGetASession(): void
    {
        $client = $this->start();
        $this->listing($this->user('seller@example.test'));

        $client->request('GET', '/annonces');
        self::assertResponseIsSuccessful();
        self::assertCount(0, $client->getResponse()->headers->getCookies(), 'Browsing the catalogue sets no cookie.');
        $client->request('GET', '/comparer');
        self::assertCount(0, $client->getResponse()->headers->getCookies());
    }

    // ------------------------------------------------------------------ helpers

    private function addToCompare(KernelBrowser $client, CarListing $listing): void
    {
        $crawler = $client->request('GET', '/annonces');
        $client->submit($crawler->filter('form[action="/comparer/'.$listing->getId().'/ajouter"]')->form());
        $client->followRedirect();
    }
}

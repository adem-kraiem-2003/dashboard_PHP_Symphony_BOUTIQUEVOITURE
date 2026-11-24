<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\DealerProfile;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Who may open which page: visitors, members, dealers, moderators, administrators. And that no page of the site
 * links to a page that does not exist.
 * Each test starts from an empty test database (changes are rolled back after every test).
 */
final class PageAccessTest extends WebTestCase
{
    private EntityManagerInterface $em;

    // ------------------------------------------------------------------ who may open what

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function publicPages(): iterable
    {
        yield 'comparison' => ['/comparer', 'Comparez jusqu\'à trois véhicules'];
        yield 'dealer directory' => ['/concessionnaires', 'Concessionnaires'];
        yield 'help centre' => ['/aide', 'Centre d\'aide'];
        yield 'forgot password' => ['/mot-de-passe-oublie', 'Mot de passe oublié'];
    }

    #[DataProvider('publicPages')]
    public function testPublicPageIsShownToVisitors(string $address, string $heading): void
    {
        $client = $this->start();

        $client->request('GET', $address);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', $heading);
    }

    public function testUnknownDealerIsNotFound(): void
    {
        $client = $this->start();

        $client->request('GET', '/concessionnaires/ce-garage-nexiste-pas');

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function protectedPages(): iterable
    {
        foreach (['/annonces/nouvelle', '/favoris', '/messages', '/compte/annonces', '/compte/profil', '/compte/pro', '/admin', '/admin/moderation', '/admin/signalements', '/admin/utilisateurs'] as $address) {
            yield $address => [$address];
        }
    }

    #[DataProvider('protectedPages')]
    public function testVisitorsAreSentToTheSignInPage(string $address): void
    {
        $client = $this->start();

        $client->request('GET', $address);

        self::assertResponseRedirects('/connexion');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function memberPages(): iterable
    {
        yield 'publish' => ['/annonces/nouvelle', 'Publier une annonce'];
        yield 'favourites' => ['/favoris', 'Mes favoris'];
        yield 'messages' => ['/messages', 'Messages'];
        yield 'my listings' => ['/compte/annonces', 'Mes annonces'];
        yield 'profile' => ['/compte/profil', 'Mon profil'];
    }

    #[DataProvider('memberPages')]
    public function testMemberPageIsShownToAMember(string $address, string $heading): void
    {
        $client = $this->start();
        $client->loginUser($this->user('sami@example.test'));

        $client->request('GET', $address);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', $heading);
    }

    public function testMemberCannotOpenTheBackOfficeNorTheDealerDashboard(): void
    {
        $client = $this->start();
        $client->loginUser($this->user('sami@example.test'));

        foreach (['/admin', '/admin/moderation', '/admin/signalements', '/admin/utilisateurs', '/compte/pro'] as $address) {
            $client->request('GET', $address);
            self::assertResponseStatusCodeSame(403, $address);
        }
    }

    public function testModeratorOpensTheBackOfficeExceptTheUserList(): void
    {
        $client = $this->start();
        $client->loginUser($this->user('moderator@example.test', ['ROLE_MODERATOR']));

        foreach (['/admin', '/admin/moderation', '/admin/signalements'] as $address) {
            $client->request('GET', $address);
            self::assertResponseIsSuccessful($address);
        }
        $crawler = $client->request('GET', '/admin');
        self::assertCount(0, $crawler->filter('a[href="/admin/utilisateurs"]'), 'A moderator is not offered the user list.');

        $client->request('GET', '/admin/utilisateurs');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdministratorOpensTheUserList(): void
    {
        $client = $this->start();
        $client->loginUser($this->user('admin@example.test', ['ROLE_ADMIN']));

        $crawler = $client->request('GET', '/admin/utilisateurs');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Utilisateurs');
        self::assertCount(1, $crawler->filter('.space-nav a[href="/admin/utilisateurs"]'));
    }

    public function testDealerOpensTheDashboardAndSeesItInTheNavigation(): void
    {
        $client = $this->start();
        $client->loginUser($this->dealer());

        $crawler = $client->request('GET', '/compte/pro');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Garage El Amen');
        self::assertCount(1, $crawler->filter('.space-nav a[href="/compte/pro"]'));
        self::assertCount(4, $crawler->filter('.kpi'));
    }

    public function testMemberNavigationHasNoDealerEntry(): void
    {
        $client = $this->start();
        $client->loginUser($this->user('sami@example.test'));

        $crawler = $client->request('GET', '/compte');

        self::assertCount(0, $crawler->filter('.space-nav a[href="/compte/pro"]'));
        self::assertCount(1, $crawler->filter('.space-nav a[aria-current="page"][href="/compte"]'));
    }

    // ------------------------------------------------------------------ nothing pretends to work

    #[DataProvider('protectedPages')]
    public function testNoPageLinksToAMissingPage(string $address): void
    {
        $client = $this->start();
        $this->signIn($client, 'everything');
        $links = [];

        $crawler = $client->request('GET', $address);
        self::assertResponseIsSuccessful();
        foreach ($crawler->filter('a[href^="/"]') as $link) {
            $links[(string) $link->getAttribute('href')] = true;
        }
        self::assertNotEmpty($links);
        self::assertCount(0, $crawler->filter('a[data-soon]'), 'A link must not announce "coming soon": use a button.');

        foreach (array_keys($links) as $href) {
            $client->request('GET', $href);
            self::assertLessThan(400, $client->getResponse()->getStatusCode(), \sprintf('%s links to %s, which is a dead link.', $address, $href));
        }
    }

    // ------------------------------------------------------------------ pages that adapt to what they receive

    // ------------------------------------------------------------------ helpers

    private function start(): KernelBrowser
    {
        $client = static::createClient();
        $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        return $client;
    }

    /**
     * Signs in as a visitor (nobody), a member, a dealer or an administrator.
     */
    private function signIn(KernelBrowser $client, string $who): void
    {
        match ($who) {
            'member' => $client->loginUser($this->user('sami@example.test')),
            'dealer' => $client->loginUser($this->dealer()),
            'admin' => $client->loginUser($this->user('admin@example.test', ['ROLE_ADMIN'])),
            // An administrator who is also a dealer: allowed on every page.
            'everything' => $client->loginUser($this->dealer(['ROLE_ADMIN'])),
            default => null,
        };
    }

    /**
     * @param list<string> $roles
     */
    private function user(string $email, array $roles = []): User
    {
        $user = new User($email, 'Sami', 'Vendeur');
        $user->setPassword('not-used-in-these-tests');
        $user->setRoles($roles);
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    /**
     * @param list<string> $roles
     */
    private function dealer(array $roles = []): User
    {
        $user = new User('dealer@example.test', 'Nadia', 'Concession');
        $user->setPassword('not-used-in-these-tests');
        $user->setRoles($roles);
        $profile = new DealerProfile($user, 'Garage El Amen', '+216 71 000 000', 'Tunis');
        $this->em->persist($user);
        $this->em->persist($profile);
        $this->em->flush();

        return $user;
    }
}

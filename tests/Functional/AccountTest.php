<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Registration, sign-in, sign-out and the protected account page.
 * Each test starts from an empty test database (changes are rolled back after every test).
 */
final class AccountTest extends WebTestCase
{
    private const PASSWORD = 'un-mot-de-passe-solide';

    private EntityManagerInterface $em;

    // ------------------------------------------------------------------ protected page

    public function testAnonymousVisitorIsSentToTheSignInPage(): void
    {
        $client = $this->start();

        $client->request('GET', '/compte');

        self::assertResponseRedirects('/connexion');
    }

    public function testSignedInMemberSeesTheAccountPage(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());

        $client->request('GET', '/compte');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Bonjour Sami');
        self::assertSelectorTextContains('.account__details', 'sami@example.test');
    }

    public function testSignedInMemberIsSentAwayFromTheSignInAndRegistrationPages(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());

        foreach (['/connexion', '/inscription'] as $address) {
            $client->request('GET', $address);
            self::assertResponseRedirects('/compte');
        }
    }

    // ------------------------------------------------------------------ sign in

    public function testMemberCanSignIn(): void
    {
        $client = $this->start();
        $this->member();

        $this->signIn($client, 'sami@example.test', self::PASSWORD);

        self::assertResponseRedirects('/compte');
        $client->followRedirect();
        self::assertSelectorTextSame('h1', 'Bonjour Sami');
    }

    public function testEmailIsNotCaseSensitiveWhenSigningIn(): void
    {
        $client = $this->start();
        $this->member();

        $this->signIn($client, 'SAMI@Example.test', self::PASSWORD);

        self::assertResponseRedirects('/compte');
    }

    public function testWrongPasswordIsRefusedWithAMessage(): void
    {
        $client = $this->start();
        $this->member();

        $this->signIn($client, 'sami@example.test', 'mauvais-mot-de-passe');

        self::assertResponseRedirects('/connexion');
        $client->followRedirect();
        self::assertSelectorExists('.alert');
        self::assertSame('sami@example.test', $client->getCrawler()->filter('#login-email')->attr('value'), 'The email is kept so it need not be typed again.');
    }

    public function testDisabledAccountCannotSignIn(): void
    {
        $client = $this->start();
        $this->member()->setIsActive(false);
        $this->em->flush();

        $this->signIn($client, 'sami@example.test', self::PASSWORD);

        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'Ce compte est désactivé.');
    }

    public function testSigningOutEndsTheSession(): void
    {
        $client = $this->start();
        $client->loginUser($this->member());

        $client->request('GET', '/deconnexion');
        self::assertResponseRedirects('/');

        $client->request('GET', '/compte');
        self::assertResponseRedirects('/connexion');
    }

    public function testHeaderFollowsTheSignInState(): void
    {
        $client = $this->start();

        $crawler = $client->request('GET', '/');
        self::assertSame('/connexion', $crawler->filter('.site-header__actions a[href="/connexion"]')->attr('href'));
        self::assertCount(0, $crawler->filter('.site-header__actions a[href="/compte"]'));

        $client->loginUser($this->member());
        $crawler = $client->request('GET', '/');
        self::assertSame('/compte', $crawler->filter('.site-header__actions a[href="/compte"]')->attr('href'));
        self::assertCount(1, $crawler->filter('.site-header__actions a[href^="/deconnexion"]'));
        self::assertCount(0, $crawler->filter('.site-header__actions a[href="/connexion"]'));
    }

    // ------------------------------------------------------------------ registration

    public function testRegistrationCreatesAnAccountWithAHashedPasswordAndSignsTheMemberIn(): void
    {
        $client = $this->start();

        $this->register($client, ['registration[email]' => '  Karim.Ben@Example.TEST ', 'registration[phone]' => '+216 20 333 444']);

        self::assertResponseRedirects('/compte');
        $client->followRedirect();
        self::assertSelectorTextSame('h1', 'Bonjour Karim');

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $user = $em->getRepository(User::class)->findOneBy(['email' => 'karim.ben@example.test']);
        self::assertInstanceOf(User::class, $user);
        self::assertSame('+216 20 333 444', $user->getPhone());
        self::assertNotSame(self::PASSWORD, $user->getPassword());
        self::assertTrue(password_verify(self::PASSWORD, $user->getPassword()));
        self::assertSame(['ROLE_USER'], $user->getRoles());
    }

    public function testRegistrationRefusesAnEmailThatIsAlreadyUsed(): void
    {
        $client = $this->start();
        $this->member();

        $this->register($client, ['registration[email]' => 'SAMI@example.test']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field--invalid', 'Cette adresse e-mail est déjà utilisée.');
        self::assertSame(1, $this->em->getRepository(User::class)->count([]));
    }

    public function testRegistrationRefusesAShortPassword(): void
    {
        $client = $this->start();

        $this->register($client, ['registration[plainPassword][first]' => 'court', 'registration[plainPassword][second]' => 'court']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('.field--invalid');
        self::assertSame(0, $this->em->getRepository(User::class)->count([]));
    }

    public function testRegistrationRefusesTwoDifferentPasswords(): void
    {
        $client = $this->start();

        $this->register($client, ['registration[plainPassword][second]' => 'autre-mot-de-passe']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field__errors', 'Les deux mots de passe ne sont pas identiques.');
        self::assertSame(0, $this->em->getRepository(User::class)->count([]));
    }

    public function testRegistrationRefusesAnInvalidEmailAndMissingNames(): void
    {
        $client = $this->start();

        $this->register($client, ['registration[email]' => 'pas-un-email', 'registration[firstName]' => '', 'registration[lastName]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertGreaterThanOrEqual(3, $client->getCrawler()->filter('.field--invalid')->count());
    }

    // ------------------------------------------------------------------ helpers

    private function start(): KernelBrowser
    {
        $client = static::createClient();
        // Stateless CSRF tokens are checked against the page that sent the form.
        $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        return $client;
    }

    private function member(): User
    {
        $user = new User('sami@example.test', 'Sami', 'Vendeur');
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, self::PASSWORD));
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function signIn(KernelBrowser $client, string $email, string $password): void
    {
        $this->em->clear();
        $crawler = $client->request('GET', '/connexion');
        $form = $crawler->selectButton('Se connecter')->form(['_username' => $email, '_password' => $password]);
        $client->submit($form);
    }

    /**
     * Fills the registration form with valid values, then replaces the given ones.
     *
     * @param array<string, string> $changes
     */
    private function register(KernelBrowser $client, array $changes = []): void
    {
        $this->em->clear();
        $crawler = $client->request('GET', '/inscription');
        $form = $crawler->selectButton('Créer mon compte')->form(array_merge([
            'registration[firstName]' => 'Karim',
            'registration[lastName]' => 'Ben Salah',
            'registration[email]' => 'karim@example.test',
            'registration[phone]' => '',
            'registration[plainPassword][first]' => self::PASSWORD,
            'registration[plainPassword][second]' => self::PASSWORD,
        ], $changes));
        $client->submit($form);
    }
}

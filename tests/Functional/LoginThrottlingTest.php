<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * After five wrong passwords for the same address, sign-in is refused for a while, even with the right password:
 * guessing a password by trying thousands of them is no longer possible.
 */
final class LoginThrottlingTest extends FunctionalTestCase
{
    public function testSixthAttemptIsRefusedEvenWithTheRightPassword(): void
    {
        $client = $this->start();
        // The counters live in the container of the test: it must not be rebuilt between two requests.
        $client->disableReboot();
        $this->user('sami@example.test');

        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->signIn($client, 'sami@example.test', 'mauvais-mot-de-passe');
            $client->followRedirect();
            self::assertSelectorTextContains('.alert', 'Identifiants invalides', 'Attempt '.$attempt);
        }

        $this->signIn($client, 'sami@example.test', self::PASSWORD);
        self::assertResponseRedirects('/connexion', null, 'The right password is refused too.');
        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'Trop de tentatives');
    }

    public function testFiveFailuresStillLeaveTheMemberAbleToSignIn(): void
    {
        $client = $this->start();
        $client->disableReboot();
        $this->user('sami@example.test');

        for ($attempt = 1; $attempt <= 4; ++$attempt) {
            $this->signIn($client, 'sami@example.test', 'mauvais-mot-de-passe');
        }
        $this->signIn($client, 'sami@example.test', self::PASSWORD);

        self::assertResponseRedirects('/compte');
    }

    public function testAnotherAddressIsNotAffected(): void
    {
        $client = $this->start();
        $client->disableReboot();
        $this->user('sami@example.test');
        $this->user('autre@example.test', [], 'Autre', 'Membre');

        for ($attempt = 1; $attempt <= 6; ++$attempt) {
            $this->signIn($client, 'sami@example.test', 'mauvais-mot-de-passe');
        }
        $this->signIn($client, 'autre@example.test', self::PASSWORD);

        self::assertResponseRedirects('/compte');
    }

    private function signIn(KernelBrowser $client, string $email, string $password): void
    {
        $this->em()->clear();
        $crawler = $client->request('GET', '/connexion');
        $client->submit($crawler->selectButton('Se connecter')->form(['_username' => $email, '_password' => $password]));
    }
}

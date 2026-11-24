<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The profile page: personal information, password, deactivating the account.
 */
final class ProfileTest extends FunctionalTestCase
{
    // ------------------------------------------------------------------ personal information

    public function testPageShowsTheMembersInformation(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test', [], 'Sami', 'Vendeur');
        $member->setPhone('+216 20 111 222');
        $this->em->flush();
        $client->loginUser($member);

        $crawler = $client->request('GET', '/compte/profil');

        self::assertResponseIsSuccessful();
        self::assertSame('Sami', $crawler->filter('input[name="profile[firstName]"]')->attr('value'));
        self::assertSame('Vendeur', $crawler->filter('input[name="profile[lastName]"]')->attr('value'));
        self::assertSame('sami@example.test', $crawler->filter('input[name="profile[email]"]')->attr('value'));
        self::assertSame('+216 20 111 222', $crawler->filter('input[name="profile[phone]"]')->attr('value'));
        self::assertCount(0, $crawler->filter('main [data-soon]'), 'Nothing on this page pretends to work any more.');
    }

    public function testMemberChangesTheirInformation(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $client->loginUser($member);

        $this->submitProfile($client, ['profile[firstName]' => 'Samir', 'profile[lastName]' => 'Ben Salah', 'profile[phone]' => '+216 98 765 432']);

        self::assertResponseRedirects('/compte/profil');
        $saved = $this->reload($member);
        self::assertSame('Samir', $saved->getFirstName());
        self::assertSame('Ben Salah', $saved->getLastName());
        self::assertSame('+216 98 765 432', $saved->getPhone());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'informations sont enregistrées');
        self::assertSame('Samir', $client->getCrawler()->filter('input[name="profile[firstName]"]')->attr('value'));
    }

    public function testPhoneCanBeRemoved(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $member->setPhone('+216 20 111 222');
        $this->em->flush();
        $client->loginUser($member);

        $this->submitProfile($client, ['profile[phone]' => '']);

        self::assertNull($this->reload($member)->getPhone());
    }

    public function testEmailIsChangedAndStoredInLowerCaseAndTheMemberStaysSignedIn(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $client->loginUser($member);

        $this->submitProfile($client, ['profile[email]' => '  Sami.Nouveau@Example.TEST ']);

        self::assertSame('sami.nouveau@example.test', $this->reload($member)->getEmail());
        $client->request('GET', '/compte');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.account__details', 'sami.nouveau@example.test');
    }

    public function testKeepingTheSameEmailIsNotACollision(): void
    {
        $client = $this->start();
        $client->loginUser($this->user('sami@example.test'));

        $this->submitProfile($client, ['profile[firstName]' => 'Samir']);

        self::assertResponseRedirects('/compte/profil');
    }

    public function testEmailOfAnotherAccountIsRefused(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $this->user('taken@example.test');
        $client->loginUser($member);

        $this->submitProfile($client, ['profile[email]' => 'TAKEN@example.test']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field--invalid', 'Cette adresse e-mail est déjà utilisée.');
        self::assertSame('sami@example.test', $this->reload($member)->getEmail());
    }

    public function testInvalidInformationIsRefusedWithMessages(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $client->loginUser($member);

        $this->submitProfile($client, ['profile[firstName]' => '', 'profile[lastName]' => '', 'profile[email]' => 'pas-un-email', 'profile[phone]' => 'appelez-moi']);

        self::assertResponseStatusCodeSame(422);
        self::assertGreaterThanOrEqual(4, $client->getCrawler()->filter('.field--invalid')->count());
        $saved = $this->reload($member);
        self::assertSame('Sami', $saved->getFirstName());
        self::assertSame('sami@example.test', $saved->getEmail());
    }

    // ------------------------------------------------------------------ password

    public function testMemberChangesTheirPasswordAndStaysSignedIn(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $client->loginUser($member);

        $this->submitPassword($client, self::PASSWORD, 'un-nouveau-mot-de-passe');

        self::assertResponseRedirects('/compte/profil');
        $saved = $this->reload($member);
        self::assertTrue(password_verify('un-nouveau-mot-de-passe', $saved->getPassword()));
        self::assertFalse(password_verify(self::PASSWORD, $saved->getPassword()));
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'mot de passe est modifié');

        $client->request('GET', '/compte');
        self::assertResponseIsSuccessful('The session survived the change of password.');
    }

    public function testNewPasswordWorksAtTheNextSignIn(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $client->loginUser($member);
        $this->submitPassword($client, self::PASSWORD, 'un-nouveau-mot-de-passe');

        $client->request('GET', '/deconnexion');
        $crawler = $client->request('GET', '/connexion');
        $client->submit($crawler->selectButton('Se connecter')->form(['_username' => 'sami@example.test', '_password' => 'un-nouveau-mot-de-passe']));

        self::assertResponseRedirects('/compte');
    }

    public function testOldPasswordNoLongerWorks(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $client->loginUser($member);
        $this->submitPassword($client, self::PASSWORD, 'un-nouveau-mot-de-passe');

        $client->request('GET', '/deconnexion');
        $crawler = $client->request('GET', '/connexion');
        $client->submit($crawler->selectButton('Se connecter')->form(['_username' => 'sami@example.test', '_password' => self::PASSWORD]));

        self::assertResponseRedirects('/connexion');
    }

    public function testWrongCurrentPasswordIsRefused(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $client->loginUser($member);

        $this->submitPassword($client, 'ce-nest-pas-le-bon', 'un-nouveau-mot-de-passe');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field--invalid', 'Ce mot de passe n\'est pas le bon.');
        self::assertTrue(password_verify(self::PASSWORD, $this->reload($member)->getPassword()), 'The password did not change.');
    }

    public function testShortOrDifferentNewPasswordsAreRefused(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $client->loginUser($member);

        $this->submitPassword($client, self::PASSWORD, 'court');
        self::assertResponseStatusCodeSame(422);

        $this->submitPassword($client, self::PASSWORD, 'un-nouveau-mot-de-passe', 'une-autre-valeur-differente');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Les deux mots de passe ne sont pas identiques.');

        self::assertTrue(password_verify(self::PASSWORD, $this->reload($member)->getPassword()));
    }

    // ------------------------------------------------------------------ deactivating the account

    public function testMemberDeactivatesTheirAccount(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $listing = $this->listing($member, 'Peugeot 208 Allure');
        $client->loginUser($member);

        $this->submitDeactivation($client, self::PASSWORD);

        self::assertResponseRedirects('/connexion');
        self::assertFalse($this->reload($member)->isActive());
        $client->followRedirect();
        self::assertSelectorTextContains('.alert', 'Votre compte est désactivé');

        // Signed out, and the listings are no longer visible.
        $client->request('GET', '/compte');
        self::assertResponseRedirects('/connexion');
        self::assertStringNotContainsString('Peugeot 208 Allure', $client->request('GET', '/annonces')->html());
        $client->request('GET', '/annonces/'.$listing->getId().'-'.$listing->getSlug());
        self::assertResponseStatusCodeSame(404);
    }

    public function testDeactivatedMemberCannotSignInAgain(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $client->loginUser($member);
        $this->submitDeactivation($client, self::PASSWORD);

        $crawler = $client->request('GET', '/connexion');
        $client->submit($crawler->selectButton('Se connecter')->form(['_username' => 'sami@example.test', '_password' => self::PASSWORD]));
        $client->followRedirect();

        self::assertSelectorTextContains('.alert', 'Ce compte est désactivé.');
    }

    public function testDeactivationNeedsTheRightPassword(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $client->loginUser($member);

        $this->submitDeactivation($client, 'ce-nest-pas-le-bon');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.panel--danger .field--invalid', 'Ce mot de passe n\'est pas le bon.');
        self::assertTrue($this->reload($member)->isActive());
    }

    public function testAnAdministratorCannotDeactivateTheirOwnAccount(): void
    {
        $client = $this->start();
        $admin = $this->user('admin@example.test', ['ROLE_ADMIN']);
        $client->loginUser($admin);

        $this->submitDeactivation($client, self::PASSWORD);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.panel--danger .alert', 'ne peut pas désactiver son propre compte');
        self::assertTrue($this->reload($admin)->isActive());
    }

    public function testEachFormOnlyActsOnItself(): void
    {
        $client = $this->start();
        $member = $this->user('sami@example.test');
        $client->loginUser($member);

        // Sending the password form must not change the information, and the other way round.
        $this->submitPassword($client, self::PASSWORD, 'un-nouveau-mot-de-passe');
        $saved = $this->reload($member);
        self::assertSame('Sami', $saved->getFirstName());
        self::assertTrue($saved->isActive());

        $this->submitProfile($client, ['profile[firstName]' => 'Samir']);
        self::assertTrue(password_verify('un-nouveau-mot-de-passe', $this->reload($member)->getPassword()));
    }

    // ------------------------------------------------------------------ helpers

    /**
     * @param array<string, string> $changes
     */
    private function submitProfile(\Symfony\Bundle\FrameworkBundle\KernelBrowser $client, array $changes): Crawler
    {
        $crawler = $client->request('GET', '/compte/profil');
        $form = $crawler->selectButton('Enregistrer les modifications')->form($changes);

        return $client->submit($form);
    }

    private function submitPassword(\Symfony\Bundle\FrameworkBundle\KernelBrowser $client, string $current, string $new, ?string $again = null): Crawler
    {
        $crawler = $client->request('GET', '/compte/profil');
        $form = $crawler->selectButton('Changer le mot de passe')->form([
            'change_password[currentPassword]' => $current,
            'change_password[newPassword][first]' => $new,
            'change_password[newPassword][second]' => $again ?? $new,
        ]);

        return $client->submit($form);
    }

    private function submitDeactivation(\Symfony\Bundle\FrameworkBundle\KernelBrowser $client, string $password): Crawler
    {
        $crawler = $client->request('GET', '/compte/profil');
        $form = $crawler->selectButton('Désactiver mon compte')->form(['deactivate_account[password]' => $password]);

        return $client->submit($form);
    }
}

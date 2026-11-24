<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Brand;
use App\Entity\CarListing;
use App\Entity\CarModel;
use App\Entity\DealerProfile;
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
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * What the tests of the member and back-office pages have in common: a client that can send forms, accounts with a
 * real password, listings in any status, and a fresh view of the database after a request.
 * Each test starts from an empty test database (the changes are rolled back after every test).
 *
 * About the entity manager: the application is built again for every request after the first one, so the entities
 * that the test created before are not known to the manager of the application any more ("detached"). The helpers
 * below work with the manager of the moment and refer to other records by their id, so they can be used before and
 * between requests.
 */
abstract class FunctionalTestCase extends WebTestCase
{
    protected const PASSWORD = 'un-mot-de-passe-solide';

    protected EntityManagerInterface $em;
    private ?int $modelId = null;

    protected function start(): KernelBrowser
    {
        $client = static::createClient();
        // Stateless CSRF tokens are checked against the page that sent the form.
        $client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        return $client;
    }

    /**
     * The entity manager of the moment, as it is.
     */
    protected function currentEm(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * A fresh entity manager (nothing remembered): to read what a request wrote, as the next request would.
     * Entities obtained before are detached by this call.
     */
    protected function em(): EntityManagerInterface
    {
        $em = $this->currentEm();
        $em->clear();

        return $em;
    }

    /**
     * @template T of object
     *
     * @param T $entity
     *
     * @return T
     */
    protected function reload(object $entity): object
    {
        $reloaded = $this->em()->find($entity::class, $entity->getId());
        self::assertNotNull($reloaded, 'The record still exists.');

        return $reloaded;
    }

    /**
     * Changes a record, whether it was created before or after some requests, and saves it.
     *
     * @param \Closure(object): mixed $change
     */
    protected function change(object $entity, \Closure $change): void
    {
        $em = $this->currentEm();
        $managed = $em->find($entity::class, $entity->getId());
        self::assertNotNull($managed);
        $change($managed);
        $em->flush();
    }

    /**
     * @param list<string> $roles
     */
    protected function user(string $email = 'sami@example.test', array $roles = [], string $firstName = 'Sami', string $lastName = 'Vendeur'): User
    {
        $user = new User($email, $firstName, $lastName);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, self::PASSWORD));
        $user->setRoles($roles);
        $em = $this->currentEm();
        $em->persist($user);
        $em->flush();

        return $user;
    }

    protected function dealer(string $email = 'dealer@example.test', string $company = 'Garage El Amen'): User
    {
        $user = $this->user($email, [], 'Nadia', 'Concession');
        $profile = new DealerProfile($user, $company, '+216 71 000 000', 'Tunis');
        $em = $this->currentEm();
        $em->persist($profile);
        $em->flush();

        return $user;
    }

    protected function carModel(): CarModel
    {
        $em = $this->currentEm();
        if (null === $this->modelId) {
            $brand = new Brand('Peugeot');
            $model = new CarModel($brand, '208');
            $em->persist($brand);
            $em->persist($model);
            $em->flush();
            $this->modelId = $model->getId();

            return $model;
        }

        return $em->getReference(CarModel::class, $this->modelId);
    }

    /**
     * A listing in the database, brought to the given status like the members and the moderators would
     * (a photo row is added; the file itself is not needed by these tests).
     */
    protected function listing(User $owner, string $title = 'Peugeot 208 Allure', ListingStatus $status = ListingStatus::PUBLISHED): CarListing
    {
        $em = $this->currentEm();
        $owner = $em->getReference(User::class, $owner->getId());
        $listing = new CarListing($owner, $this->carModel(), $title, 32000, 2021, 45000, FuelType::PETROL, Transmission::MANUAL, BodyType::HATCHBACK, VehicleCondition::USED, 'Tunis');
        $listing->setDescription('Première main, entretien complet.');
        $listing->addImage(new ListingImage('photo-'.bin2hex(random_bytes(6)).'.webp'));

        $steps = match ($status) {
            ListingStatus::PENDING => [ListingStatus::PENDING],
            ListingStatus::PUBLISHED => [ListingStatus::PENDING, ListingStatus::PUBLISHED],
            ListingStatus::REJECTED => [ListingStatus::PENDING, ListingStatus::REJECTED],
            ListingStatus::SOLD => [ListingStatus::PENDING, ListingStatus::PUBLISHED, ListingStatus::SOLD],
            ListingStatus::SUSPENDED => [ListingStatus::PENDING, ListingStatus::PUBLISHED, ListingStatus::SUSPENDED],
            default => [],
        };
        foreach ($steps as $step) {
            $listing->changeStatus($step);
        }

        $em->persist($listing);
        $em->flush();

        return $listing;
    }

    /**
     * A valid security token (the same one serves every form and button of the site). Read from a page every
     * member can open.
     */
    protected function token(KernelBrowser $client): string
    {
        return (string) $client->request('GET', '/annonces/nouvelle')->filter('input[name="listing[_token]"]')->attr('value');
    }

    /**
     * Sends a POST request carrying a valid token, like a button of the site does.
     *
     * @param array<string, mixed> $parameters
     */
    protected function post(KernelBrowser $client, string $address, array $parameters = []): void
    {
        $client->request('POST', $address, ['_token' => $this->token($client)] + $parameters);
    }

    /**
     * Sets the creation date of a record (a date cannot be chosen through the application).
     */
    protected function setCreatedAt(object $entity, string $when): void
    {
        $em = $this->currentEm();
        $managed = $em->find($entity::class, $entity->getId());
        $property = new \ReflectionProperty($managed, 'createdAt');
        $property->setValue($managed, new \DateTimeImmutable($when));
        $em->flush();
    }
}

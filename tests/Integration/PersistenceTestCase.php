<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Brand;
use App\Entity\CarListing;
use App\Entity\CarModel;
use App\Entity\User;
use App\Enum\BodyType;
use App\Enum\FuelType;
use App\Enum\Transmission;
use App\Enum\VehicleCondition;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Base class for tests that hit the MySQL test database (autovision_test).
 * DAMA\DoctrineTestBundle wraps each test in a transaction that is rolled back, so tests stay isolated.
 */
abstract class PersistenceTestCase extends KernelTestCase
{
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    protected function connection(): Connection
    {
        return $this->em->getConnection();
    }

    protected function persistUser(string $email, bool $flush = true): User
    {
        $user = new User($email, 'Test', 'User');
        $user->setPassword('not-a-real-hash');
        $this->em->persist($user);
        if ($flush) {
            $this->em->flush();
        }

        return $user;
    }

    protected function persistCarModel(string $brand = 'Peugeot', string $model = '208'): CarModel
    {
        $brandEntity = new Brand($brand);
        $carModel = new CarModel($brandEntity, $model);
        $this->em->persist($brandEntity);
        $this->em->persist($carModel);
        $this->em->flush();

        return $carModel;
    }

    protected function persistListing(?User $owner = null, ?CarModel $carModel = null, string $title = 'Peugeot 208 Allure'): CarListing
    {
        $listing = new CarListing(
            owner: $owner ?? $this->persistUser('seller@example.test'),
            carModel: $carModel ?? $this->persistCarModel(),
            title: $title,
            price: 32000,
            year: 2021,
            mileage: 45000,
            fuelType: FuelType::PETROL,
            transmission: Transmission::MANUAL,
            bodyType: BodyType::HATCHBACK,
            condition: VehicleCondition::USED,
            city: 'Tunis',
        );
        $listing->setDescription('Première main, entretien complet.');
        $this->em->persist($listing);
        $this->em->flush();

        return $listing;
    }

    /**
     * Number of rows of a table, read straight from the database.
     */
    protected function countRows(string $table, string $where = '1 = 1'): int
    {
        return (int) $this->connection()->fetchOne(\sprintf('SELECT COUNT(*) FROM %s WHERE %s', $table, $where));
    }
}

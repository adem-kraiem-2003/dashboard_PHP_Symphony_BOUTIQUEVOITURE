<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Brand;
use App\Entity\CarListing;
use App\Entity\CarModel;
use App\Entity\DealerProfile;
use App\Entity\User;
use App\Enum\BodyType;
use App\Enum\FuelType;
use App\Enum\Transmission;
use App\Enum\VehicleCondition;

/**
 * Builds valid in-memory entities for tests. Nothing here touches the database.
 */
final class ModelFactory
{
    public static function user(string $email = 'user@example.test'): User
    {
        return new User($email, 'Test', 'User');
    }

    public static function dealer(string $email = 'dealer@example.test', string $company = 'Garage El Amen'): User
    {
        $user = self::user($email);
        new DealerProfile($user, $company, '+216 71 000 000', 'Tunis');

        return $user;
    }

    public static function carModel(string $brand = 'Peugeot', string $model = '208'): CarModel
    {
        return new CarModel(new Brand($brand), $model);
    }

    /**
     * A listing that passes validation (as a draft): everything the rules require is filled in.
     */
    public static function listing(?User $owner = null, ?CarModel $carModel = null, string $title = 'Peugeot 208 Allure'): CarListing
    {
        $listing = new CarListing(
            owner: $owner ?? self::user('seller@example.test'),
            carModel: $carModel ?? self::carModel(),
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

        return $listing->setDescription('Première main, entretien complet.');
    }

    /**
     * Gives an entity an id as if it had been loaded from the database.
     */
    public static function withId(object $entity, int $id): object
    {
        $property = new \ReflectionProperty($entity, 'id');
        $property->setValue($entity, $id);

        return $entity;
    }
}

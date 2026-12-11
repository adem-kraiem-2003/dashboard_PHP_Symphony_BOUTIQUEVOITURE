<?php
/*php bin/console doctrine:fixtures:load --env=dev --append -n*/
declare(strict_types=1);

namespace App\DataFixtures;

use App\Catalog\ReferenceCatalogue;
use App\Entity\Brand;
use App\Entity\CarListing;
use App\Entity\CarModel;
use App\Entity\CarOrder;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AppFixtures extends Fixture
{
    public const DEV_PASSWORD = '18e3568d2dbad6ae973a';

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        if (!\in_array($this->environment, ['dev', 'test'], true)) {
            throw new \LogicException('Les fixtures ne peuvent être chargées qu’en développement ou en test.');
        }

        $models = $this->loadCatalogue($manager);
        $admin = $this->findOrCreateUser($manager, 'admin@autovision.test', 'Amel', 'Admin', ['ROLE_ADMIN']);
        $seller = $this->findOrCreateUser($manager, 'seller@autovision.test', 'Sami', 'Vendeur');
        $buyer = $this->findOrCreateUser($manager, 'buyer@autovision.test', 'Nour', 'Acheteuse');

        $cars = [
            [
                'model' => 'Peugeot 208',
                'title' => 'Peugeot 208 Allure',
                'price' => 42000,
                'year' => 2021,
                'mileage' => 45000,
                'fuel' => 'petrol',
                'transmission' => 'manual',
                'body' => 'hatchback',
                'condition' => 'used',
                'city' => 'Tunis',
                'phone' => '+216 20 111 222',
            ],
            [
                'model' => 'Renault Clio',
                'title' => 'Renault Clio Zen',
                'price' => 36000,
                'year' => 2020,
                'mileage' => 62000,
                'fuel' => 'petrol',
                'transmission' => 'manual',
                'body' => 'hatchback',
                'condition' => 'used',
                'city' => 'Sousse',
                'phone' => '+216 20 111 222',
            ],
            [
                'model' => 'Hyundai Tucson',
                'title' => 'Hyundai Tucson Executive',
                'price' => 98000,
                'year' => 2023,
                'mileage' => 18000,
                'fuel' => 'diesel',
                'transmission' => 'automatic',
                'body' => 'suv',
                'condition' => 'used',
                'city' => 'Tunis',
                'phone' => '+216 71 222 333',
            ],
        ];

        $listings = [];
        foreach ($cars as $data) {
            $listing = $manager->getRepository(CarListing::class)->findOneBy(['title' => $data['title']]);
            if (null === $listing) {
                $listing = (new CarListing())
                    ->setOwner($seller)
                    ->setCarModel($models[$data['model']])
                    ->setTitle($data['title'])
                    ->setDescription('Voiture de démonstration créée par les fixtures.')
                    ->setPrice($data['price'])
                    ->setYear($data['year'])
                    ->setMileage($data['mileage'])
                    ->setFuelType($data['fuel'])
                    ->setTransmission($data['transmission'])
                    ->setBodyType($data['body'])
                    ->setCondition($data['condition'])
                    ->setRegion('Tunis')
                    ->setCity($data['city'])
                    ->setContactPhone($data['phone'])
                    ->setStatus('published');

                $manager->persist($listing);
            }

            $listings[] = $listing;
        }

        $manager->flush();

        if (null === $manager->getRepository(CarOrder::class)->findOneBy([
            'buyer' => $buyer,
            'listing' => $listings[0],
        ])) {
            $manager->persist(new CarOrder($buyer, $listings[0]));
        }

        $manager->flush();
    }

    /**
     * @return array<string, CarModel>
     */
    private function loadCatalogue(ObjectManager $manager): array
    {
        $models = [];
        $brandsByName = [];
        foreach ($manager->getRepository(Brand::class)->findAll() as $brand) {
            $brandsByName[$brand->getName()] = $brand;
        }

        foreach ($manager->getRepository(CarModel::class)->findAll() as $model) {
            $models[$model->getFullName()] = $model;
        }

        foreach (ReferenceCatalogue::BRANDS as $brandName => $modelNames) {
            if (!isset($brandsByName[$brandName])) {
                $brand = new Brand($brandName);
                $manager->persist($brand);
                $brandsByName[$brandName] = $brand;
            } else {
                $brand = $brandsByName[$brandName];
            }

            foreach ($modelNames as $modelName) {
                $fullName = $brandName.' '.$modelName;
                if (!isset($models[$fullName])) {
                    $model = new CarModel($brand, $modelName);
                    $manager->persist($model);
                    $models[$fullName] = $model;
                }
            }
        }

        return $models;
    }

    /**
     * @param list<string> $roles
     */
    private function findOrCreateUser(ObjectManager $manager, string $email, string $firstName, string $lastName, array $roles = []): User
    {
        $user = $manager->getRepository(User::class)->findOneBy(['email' => $email]);
        if (null !== $user) {
            if (\in_array('ROLE_ADMIN', $roles, true) && !\in_array('ROLE_ADMIN', $user->getRoles(), true)) {
                $user->setRoles(array_merge($user->getRoles(), $roles));
            }

            return $user;
        }

        $user = new User();
        $user->setEmail($email)
            ->setFirstName($firstName)
            ->setLastName($lastName)
            ->setRoles($roles)
            ->setPassword($this->passwordHasher->hashPassword($user, self::DEV_PASSWORD));

        $manager->persist($user);

        return $user;
    }
}

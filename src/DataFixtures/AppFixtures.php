<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Catalog\ReferenceCatalogue;
use App\Entity\Brand;
use App\Entity\CarListing;
use App\Entity\CarModel;
use App\Entity\Conversation;
use App\Entity\DealerProfile;
use App\Entity\Favorite;
use App\Entity\ListingImage;
use App\Entity\Report;
use App\Entity\User;
use App\Enum\BodyType;
use App\Enum\FuelType;
use App\Enum\ListingStatus;
use App\Enum\ReportReason;
use App\Enum\Transmission;
use App\Enum\VehicleCondition;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Development data only (never loaded in production): the common brands of the Tunisian market, five
 * accounts covering every role, and listings in every status.
 *
 * All accounts share DEV_PASSWORD below, which only protects a local database.
 * Listing photos are copies of six demo photos (public/media/demo/, not committed) written to
 * public/uploads/listings/, where Phase 4's upload will put real ones.
 */
final class AppFixtures extends Fixture
{
    public const DEV_PASSWORD = '18e3568d2dbad6ae973a';

    public function __construct(
        private readonly UserPasswordHasherInterface $hasher,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $models = $this->loadCatalogue($manager);

        $moderator = $this->user($manager, 'moderator@autovision.test', 'Mehdi', 'Modérateur', ['ROLE_MODERATOR']);
        $this->user($manager, 'admin@autovision.test', 'Amel', 'Admin', ['ROLE_ADMIN']);
        $seller = $this->user($manager, 'seller@autovision.test', 'Sami', 'Vendeur', phone: '+216 20 111 222');
        $buyer = $this->user($manager, 'buyer@autovision.test', 'Nour', 'Acheteuse');
        $dealer = $this->user($manager, 'dealer@autovision.test', 'Karim', 'Concessionnaire', phone: '+216 71 222 333');

        $profile = new DealerProfile($dealer, 'Prestige Motors Tunis', '+216 71 222 333', 'Tunis');
        $profile->setDescription("Concessionnaire multimarque : véhicules neufs et d'occasion contrôlés.")
            ->setAddress('Avenue de la Liberté, Les Berges du Lac')
            ->setVerifiedAt(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        $manager->persist($profile);

        // [owner, model, title, price TND, year, km, fuel, gearbox, body, condition, city, statuses to walk through, demo photo 1-6]
        // The six premium cars come last, so they are the newest published listings (the homepage shows the newest).
        $rows = [
            [$seller, 'Peugeot 208', 'Peugeot 208 Allure 1.2 PureTech', 42000, 2021, 45000, FuelType::PETROL, Transmission::MANUAL, BodyType::HATCHBACK, VehicleCondition::USED, 'Tunis', [ListingStatus::PENDING, ListingStatus::PUBLISHED], 6],
            [$seller, 'Kia Picanto', 'Kia Picanto GT Line première main', 38000, 2022, 21000, FuelType::PETROL, Transmission::AUTOMATIC, BodyType::HATCHBACK, VehicleCondition::USED, 'Sousse', [ListingStatus::PENDING, ListingStatus::PUBLISHED], 6],
            [$dealer, 'Hyundai Tucson', 'Hyundai Tucson Executive Diesel', 125000, 2023, 18000, FuelType::DIESEL, Transmission::AUTOMATIC, BodyType::SUV, VehicleCondition::USED, 'Tunis', [ListingStatus::PENDING, ListingStatus::PUBLISHED], 3],
            [$dealer, 'Toyota Yaris Cross', 'Toyota Yaris Cross Hybride neuve', 110000, 2026, 0, FuelType::HYBRID, Transmission::AUTOMATIC, BodyType::SUV, VehicleCondition::NEW, 'Tunis', [ListingStatus::PENDING, ListingStatus::PUBLISHED], 3],
            [$dealer, 'BMW X3', 'BMW X3 xDrive20d M Sport', 185000, 2021, 52000, FuelType::DIESEL, Transmission::AUTOMATIC, BodyType::SUV, VehicleCondition::USED, 'Tunis', [ListingStatus::PENDING, ListingStatus::PUBLISHED], 3],
            [$dealer, 'Mercedes-Benz Classe C', 'Mercedes-Benz C 200 AMG Line', 150000, 2020, 67000, FuelType::PETROL, Transmission::AUTOMATIC, BodyType::SEDAN, VehicleCondition::USED, 'La Marsa', [ListingStatus::PENDING, ListingStatus::PUBLISHED], 4],
            // Listings that are not public, one per status.
            [$seller, 'Fiat Tipo', 'Fiat Tipo Cross entretien carnet', 33000, 2019, 98000, FuelType::DIESEL, Transmission::MANUAL, BodyType::STATION_WAGON, VehicleCondition::USED, 'Sfax', [ListingStatus::PENDING, ListingStatus::PUBLISHED, ListingStatus::SOLD], 3],
            [$seller, 'Seat Ibiza', 'Seat Ibiza FR 1.0 TSI', 28000, 2017, 132000, FuelType::PETROL, Transmission::MANUAL, BodyType::HATCHBACK, VehicleCondition::USED, 'Bizerte', [ListingStatus::PENDING, ListingStatus::PUBLISHED, ListingStatus::EXPIRED], 6],
            [$seller, 'Suzuki Swift', 'Suzuki Swift GLX (brouillon)', 36000, 2020, 54000, FuelType::PETROL, Transmission::MANUAL, BodyType::HATCHBACK, VehicleCondition::USED, 'Nabeul', [], 6],
            [$seller, 'MG ZS', 'MG ZS Luxury (refusée : photos insuffisantes)', 61000, 2022, 30000, FuelType::PETROL, Transmission::AUTOMATIC, BodyType::SUV, VehicleCondition::USED, 'Tunis', [ListingStatus::PENDING, ListingStatus::REJECTED], 3],
            [$dealer, 'Audi A4', 'Audi A4 S line (suspendue)', 98000, 2018, 110000, FuelType::DIESEL, Transmission::AUTOMATIC, BodyType::SEDAN, VehicleCondition::USED, 'Tunis', [ListingStatus::PENDING, ListingStatus::PUBLISHED, ListingStatus::SUSPENDED], 4],
            [$dealer, 'Chery Tiggo 7 Pro', 'Chery Tiggo 7 Pro neuve (en attente)', 98000, 2026, 0, FuelType::PETROL, Transmission::AUTOMATIC, BodyType::SUV, VehicleCondition::NEW, 'Tunis', [ListingStatus::PENDING], 3],
            // The six premium cars: the photo and the title match.
            [$dealer, 'Aston Martin DB11', 'Aston Martin DB11 V8', 520000, 2021, 26000, FuelType::PETROL, Transmission::AUTOMATIC, BodyType::COUPE, VehicleCondition::USED, 'Tunis', [ListingStatus::PENDING, ListingStatus::PUBLISHED], 1],
            [$seller, 'Lamborghini Huracán', 'Lamborghini Huracán EVO', 890000, 2021, 12500, FuelType::PETROL, Transmission::AUTOMATIC, BodyType::COUPE, VehicleCondition::USED, 'Sousse', [ListingStatus::PENDING, ListingStatus::PUBLISHED], 2],
            [$dealer, 'Audi Q8', 'Audi Q8 50 TDI', 380000, 2023, 34000, FuelType::DIESEL, Transmission::AUTOMATIC, BodyType::SUV, VehicleCondition::USED, 'La Marsa', [ListingStatus::PENDING, ListingStatus::PUBLISHED], 3],
            [$dealer, 'Mercedes-Benz Classe S', 'Mercedes-Benz Classe S 500', 460000, 2022, 41000, FuelType::HYBRID, Transmission::AUTOMATIC, BodyType::SEDAN, VehicleCondition::USED, 'Gammarth', [ListingStatus::PENDING, ListingStatus::PUBLISHED], 4],
            [$seller, 'Porsche 718 Cayman', 'Porsche 718 Cayman GT4', 345000, 2021, 39000, FuelType::PETROL, Transmission::MANUAL, BodyType::COUPE, VehicleCondition::USED, 'Sfax', [ListingStatus::PENDING, ListingStatus::PUBLISHED], 5],
            [$dealer, 'Volkswagen Golf', 'Volkswagen Golf 8 Life', 92000, 2021, 45000, FuelType::PETROL, Transmission::MANUAL, BodyType::HATCHBACK, VehicleCondition::USED, 'Tunis', [ListingStatus::PENDING, ListingStatus::PUBLISHED], 6],
        ];

        $listings = [];
        foreach ($rows as $n => [$owner, $modelName, $title, $price, $year, $km, $fuel, $gearbox, $body, $condition, $city, $statuses, $photo]) {
            $listing = new CarListing($owner, $models[$modelName], $title, $price, $year, $km, $fuel, $gearbox, $body, $condition, $city);
            $listing->setDescription(\sprintf('%s. Annonce de démonstration générée par les fixtures de développement.', $title))
                ->setContactPhone($owner->getPhone());

            // A listing that leaves DRAFT must have images (see CarListing::validateImages()).
            if ([] !== $statuses) {
                $front = \sprintf('fixture-%02d-front.webp', $n + 1);
                $interior = \sprintf('fixture-%02d-interior.webp', $n + 1);
                $this->copyPhoto($photo, $front);
                $this->copyPhoto($photo % 6 + 1, $interior);
                $listing->addImage(new ListingImage($front));
                $listing->addImage(new ListingImage($interior));
            }

            foreach ($statuses as $status) {
                // Submitting is the owner's act; every later decision is a moderator's.
                $actor = ListingStatus::PENDING === $status ? $owner : $moderator;
                $comment = ListingStatus::REJECTED === $status ? "Photos insuffisantes : merci d'en ajouter." : null;
                $listing->changeStatus($status, $actor, $comment);
            }

            $manager->persist($listing);
            $listings[] = $listing;
        }

        $conversation = new Conversation($listings[0], $buyer);
        $conversation->addMessage($buyer, 'Bonjour, la voiture est-elle toujours disponible ?');
        $conversation->addMessage($seller, 'Bonjour, oui. Vous pouvez la voir ce week-end à Tunis.');
        $manager->persist($conversation);

        $manager->persist(new Favorite($buyer, $listings[1]));
        $manager->persist(new Favorite($buyer, $listings[17]));
        $manager->persist(new Report($listings[7], $buyer, ReportReason::ALREADY_SOLD, "Le vendeur m'a dit qu'elle est déjà vendue."));

        $manager->flush();
    }

    /**
     * Gives an image row a real file: copies one of the six demo photos into public/uploads/listings/.
     * Nothing is copied when the demo photos are missing (fresh checkout): the page then shows no picture.
     */
    private function copyPhoto(int $photo, string $filename): void
    {
        $source = $this->projectDir.'/public/media/demo/listing-'.$photo.'.webp';
        $folder = $this->projectDir.'/public/uploads/listings';

        if (!is_file($source)) {
            return;
        }
        if (!is_dir($folder)) {
            mkdir($folder, 0777, true);
        }
        copy($source, $folder.'/'.$filename);
    }

    /**
     * @return array<string, CarModel> models indexed by "Brand Model"
     */
    private function loadCatalogue(ObjectManager $manager): array
    {
        $models = [];
        foreach (ReferenceCatalogue::BRANDS as $brandName => $modelNames) {
            $brand = new Brand($brandName);
            $manager->persist($brand);
            foreach ($modelNames as $modelName) {
                $model = new CarModel($brand, $modelName);
                $manager->persist($model);
                $models[$model->getFullName()] = $model;
            }
        }

        return $models;
    }

    /**
     * @param list<string> $roles
     */
    private function user(ObjectManager $manager, string $email, string $firstName, string $lastName, array $roles = [], ?string $phone = null): User
    {
        $user = new User($email, $firstName, $lastName);
        $user->setRoles($roles)
            ->setPhone($phone)
            ->setIsVerified(true)
            ->setPassword($this->hasher->hashPassword($user, self::DEV_PASSWORD));
        $manager->persist($user);

        return $user;
    }
}

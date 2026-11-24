<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistence;

use App\Entity\CarListing;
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
use App\Enum\ReportStatus;
use App\Enum\SellerType;
use App\Enum\Transmission;
use App\Enum\VehicleCondition;
use App\Tests\Integration\PersistenceTestCase;

final class ModelPersistenceTest extends PersistenceTestCase
{
    public function testAWholeListingGraphSurvivesAFlushAndAReload(): void
    {
        $dealer = $this->persistUser('dealer@example.test', flush: false);
        new DealerProfile($dealer, 'Garage El Amen', '+216 71 000 000', 'Tunis');
        $buyer = $this->persistUser('buyer@example.test', flush: false);
        $carModel = $this->persistCarModel('Kia', 'Sportage');

        $listing = new CarListing($dealer, $carModel, 'Kia Sportage GT Line', 95000, 2023, 12000, FuelType::DIESEL, Transmission::AUTOMATIC, BodyType::SUV, VehicleCondition::USED, 'Sfax');
        $listing->setDescription('Garantie constructeur.')->setRegion('Sfax')->setColor('Gris')->setFiscalHorsePower(7);
        $listing->addImage(new ListingImage('sportage-front.jpg'))->addImage(new ListingImage('sportage-rear.jpg'));
        $listing->changeStatus(ListingStatus::PENDING, $dealer);
        $listing->changeStatus(ListingStatus::PUBLISHED, $buyer, 'Conforme.');

        $conversation = new Conversation($listing, $buyer);
        $conversation->addMessage($buyer, 'Bonjour, quel est le dernier prix ?');
        $conversation->addMessage($dealer, 'Bonjour, 93 000 TND ferme.');

        $this->em->persist($listing);
        $this->em->persist($conversation);
        $this->em->persist(new Favorite($buyer, $listing));
        $this->em->persist(new Report($listing, $buyer, ReportReason::OTHER, 'Test de signalement.'));
        $this->em->flush();
        $listingId = $listing->getId();
        $conversationId = $conversation->getId();
        $this->em->clear();

        $reloaded = $this->em->find(CarListing::class, $listingId);
        self::assertInstanceOf(CarListing::class, $reloaded);
        self::assertSame('Kia Sportage GT Line', $reloaded->getTitle());
        self::assertSame('kia-sportage-gt-line', $reloaded->getSlug());
        self::assertSame(95000, $reloaded->getPrice());
        self::assertSame('TND', $reloaded->getCurrency());
        self::assertSame(FuelType::DIESEL, $reloaded->getFuelType());
        self::assertSame(Transmission::AUTOMATIC, $reloaded->getTransmission());
        self::assertSame(BodyType::SUV, $reloaded->getBodyType());
        self::assertSame(VehicleCondition::USED, $reloaded->getCondition());
        self::assertSame(SellerType::DEALER, $reloaded->getSellerType());
        self::assertSame(ListingStatus::PUBLISHED, $reloaded->getStatus());
        self::assertNotNull($reloaded->getPublishedAt());
        self::assertSame('Kia', $reloaded->getBrand()->getName());
        self::assertContains('ROLE_DEALER', $reloaded->getOwner()->getRoles());
        self::assertSame('garage-el-amen', $reloaded->getOwner()->getDealerProfile()?->getSlug());

        self::assertSame(['sportage-front.jpg', 'sportage-rear.jpg'], array_map(static fn (ListingImage $i): string => $i->getFilename(), $reloaded->getImages()->toArray()));
        self::assertSame('sportage-front.jpg', $reloaded->getMainImage()?->getFilename());

        $logs = $reloaded->getModerationLogs();
        self::assertCount(2, $logs);
        self::assertSame(ListingStatus::DRAFT, $logs[0]->getPreviousStatus());
        self::assertSame(ListingStatus::PUBLISHED, $logs[1]->getNewStatus());
        self::assertSame('buyer@example.test', $logs[1]->getActor()?->getEmail());
        self::assertSame('Conforme.', $logs[1]->getComment());

        $reloadedConversation = $this->em->find(Conversation::class, $conversationId);
        self::assertInstanceOf(Conversation::class, $reloadedConversation);
        self::assertSame(['Bonjour, quel est le dernier prix ?', 'Bonjour, 93 000 TND ferme.'], array_map(static fn ($m): string => $m->getContent(), $reloadedConversation->getMessages()->toArray()));
        self::assertSame(1, $this->countRows('favorite'));

        $report = $this->em->getRepository(Report::class)->findOneBy([]);
        self::assertSame(ReportStatus::OPEN, $report?->getStatus());
        self::assertSame(ReportReason::OTHER, $report?->getReason());
    }

    public function testTimestampsAreFilledAndUpdatedAtMovesOnUpdate(): void
    {
        $listing = $this->persistListing();

        self::assertEqualsWithDelta(time(), $listing->getCreatedAt()->getTimestamp(), 60);
        self::assertNull($listing->getUpdatedAt());

        $listing->setPrice(31000);
        $this->em->flush();

        self::assertNotNull($listing->getUpdatedAt());
        self::assertGreaterThanOrEqual($listing->getCreatedAt(), $listing->getUpdatedAt());
    }

    public function testDefaultsAreAppliedByTheDatabaseSchema(): void
    {
        $listing = $this->persistListing();
        $id = $listing->getId();
        $this->em->clear();

        $row = $this->connection()->fetchAssociative('SELECT currency, status, seller_type, vehicle_condition, view_count FROM car_listing WHERE id = ?', [$id]);

        self::assertSame(['currency' => 'TND', 'status' => 'draft', 'seller_type' => 'private', 'vehicle_condition' => 'used', 'view_count' => 0], $row);
    }

    public function testEmailIsStoredNormalised(): void
    {
        $user = new User('  Karim.Trabelsi@Example.TEST ', 'Karim', 'Trabelsi');
        $user->setPassword('x');
        $this->em->persist($user);
        $this->em->flush();
        $this->em->clear();

        self::assertSame('karim.trabelsi@example.test', $this->connection()->fetchOne('SELECT email FROM app_user'));
    }

    public function testAccentsAndEmojisSurviveUtf8mb4(): void
    {
        $listing = $this->persistListing(title: 'Citroën C3 « première main » 🚗');
        $id = $listing->getId();
        $this->em->clear();

        self::assertSame('Citroën C3 « première main » 🚗', $this->em->find(CarListing::class, $id)?->getTitle());
    }
}

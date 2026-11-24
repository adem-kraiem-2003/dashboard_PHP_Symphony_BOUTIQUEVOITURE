<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistence;

use App\Entity\CarListing;
use App\Entity\Conversation;
use App\Entity\DealerProfile;
use App\Entity\Favorite;
use App\Entity\ListingImage;
use App\Entity\Report;
use App\Enum\ListingStatus;
use App\Enum\ReportReason;
use App\Tests\Integration\PersistenceTestCase;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;

/**
 * ON DELETE behaviour of every foreign key, exercised with raw SQL so the database schema itself is
 * what is being tested, independently of the ORM's cascade settings.
 */
final class ReferentialIntegrityTest extends PersistenceTestCase
{
    public function testDeletingAListingRemovesItsDependentRowsAndKeepsTheConversationHistory(): void
    {
        $seller = $this->persistUser('seller@example.test');
        $buyer = $this->persistUser('buyer@example.test');
        $listing = $this->persistListing($seller);
        $listing->addImage(new ListingImage('a.jpg'))->addImage(new ListingImage('b.jpg'));
        $listing->changeStatus(ListingStatus::PENDING, $seller);
        $conversation = new Conversation($listing, $buyer);
        $conversation->addMessage($buyer, 'Bonjour');
        $this->em->persist($conversation);
        $this->em->persist(new Favorite($buyer, $listing));
        $this->em->persist(new Report($listing, $buyer, ReportReason::FRAUD));
        $this->em->flush();
        $listingId = $listing->getId();
        $conversationId = $conversation->getId();
        $this->em->clear();

        self::assertSame(2, $this->countRows('listing_image'));
        self::assertSame(1, $this->countRows('listing_moderation_log'));

        $this->connection()->executeStatement('DELETE FROM car_listing WHERE id = ?', [$listingId]);

        self::assertSame(0, $this->countRows('listing_image'), 'Images must be deleted with their listing.');
        self::assertSame(0, $this->countRows('listing_moderation_log'));
        self::assertSame(0, $this->countRows('favorite'));
        self::assertSame(0, $this->countRows('report'));
        self::assertSame(1, $this->countRows('conversation', 'id = '.$conversationId.' AND listing_id IS NULL'), 'The conversation must survive with a NULL listing.');
        self::assertSame(1, $this->countRows('message'), 'Messages must survive the removal of the ad.');
    }

    public function testRemovingAListingThroughTheOrmCleansUpTheWholeAggregate(): void
    {
        $listing = $this->persistListing();
        $listing->addImage(new ListingImage('a.jpg'));
        $listing->changeStatus(ListingStatus::PENDING);
        $this->em->flush();

        $this->em->remove($listing);
        $this->em->flush();

        self::assertSame(0, $this->countRows('car_listing'));
        self::assertSame(0, $this->countRows('listing_image'));
        self::assertSame(0, $this->countRows('listing_moderation_log'));
    }

    public function testRemovingAnImageFromTheCollectionDeletesItsRow(): void
    {
        $listing = $this->persistListing();
        $first = new ListingImage('a.jpg');
        $second = new ListingImage('b.jpg');
        $listing->addImage($first)->addImage($second);
        $this->em->flush();

        $listing->removeImage($first);
        $this->em->flush();
        $this->em->clear();

        self::assertSame(1, $this->countRows('listing_image'));
        $remaining = $this->em->find(CarListing::class, $listing->getId())?->getMainImage();
        self::assertSame('b.jpg', $remaining?->getFilename());
    }

    public function testDeletingAUserRemovesTheirListingsAndConversations(): void
    {
        $seller = $this->persistUser('seller@example.test');
        $buyer = $this->persistUser('buyer@example.test');
        $listing = $this->persistListing($seller);
        $conversation = new Conversation($listing, $buyer);
        $conversation->addMessage($buyer, 'Bonjour');
        $this->em->persist($conversation);
        $this->em->flush();
        $sellerId = $seller->getId();
        $this->em->clear();

        $this->connection()->executeStatement('DELETE FROM app_user WHERE id = ?', [$sellerId]);

        self::assertSame(0, $this->countRows('car_listing'));
        self::assertSame(0, $this->countRows('conversation'));
        self::assertSame(0, $this->countRows('message'));
        self::assertSame(1, $this->countRows('app_user'), 'The buyer must be untouched.');
    }

    public function testDeletingAReporterKeepsTheReportButForgetsWhoFiledIt(): void
    {
        $reporter = $this->persistUser('reporter@example.test');
        $this->em->persist(new Report($this->persistListing(), $reporter, ReportReason::DUPLICATE));
        $this->em->flush();
        $reporterId = $reporter->getId();
        $this->em->clear();

        $this->connection()->executeStatement('DELETE FROM app_user WHERE id = ?', [$reporterId]);

        self::assertSame(1, $this->countRows('report', 'reporter_id IS NULL'));
    }

    public function testDeletingAModeratorKeepsTheModerationHistory(): void
    {
        $moderator = $this->persistUser('moderator@example.test');
        $listing = $this->persistListing();
        $listing->changeStatus(ListingStatus::PENDING, $moderator);
        $this->em->flush();
        $moderatorId = $moderator->getId();
        $this->em->clear();

        $this->connection()->executeStatement('DELETE FROM app_user WHERE id = ?', [$moderatorId]);

        self::assertSame(1, $this->countRows('listing_moderation_log', 'actor_id IS NULL'));
    }

    public function testAModelUsedByAListingCannotBeDeleted(): void
    {
        $carModel = $this->persistCarModel();
        $this->persistListing(carModel: $carModel);

        $this->expectException(ForeignKeyConstraintViolationException::class);
        $this->connection()->executeStatement('DELETE FROM car_model WHERE id = ?', [$carModel->getId()]);
    }

    public function testABrandThatStillHasModelsCannotBeDeleted(): void
    {
        $carModel = $this->persistCarModel();

        $this->expectException(ForeignKeyConstraintViolationException::class);
        $this->connection()->executeStatement('DELETE FROM brand WHERE id = ?', [$carModel->getBrand()->getId()]);
    }

    public function testDeletingTheDealerOwnerDeletesTheDealerProfile(): void
    {
        $dealer = $this->persistUser('dealer@example.test', flush: false);
        $profile = new DealerProfile($dealer, 'Garage A', '+216 71 000 001', 'Tunis');
        $this->em->persist($profile);
        $this->em->flush();
        $dealerId = $dealer->getId();
        $this->em->clear();

        $this->connection()->executeStatement('DELETE FROM app_user WHERE id = ?', [$dealerId]);

        self::assertSame(0, $this->countRows('dealer_profile'));
    }
}

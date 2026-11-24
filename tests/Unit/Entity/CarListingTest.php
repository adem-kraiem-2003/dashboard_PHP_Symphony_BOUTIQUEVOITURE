<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\ListingImage;
use App\Enum\ListingStatus;
use App\Enum\SellerType;
use App\Exception\InvalidListingStatusTransitionException;
use App\Tests\Support\ModelFactory;
use PHPUnit\Framework\TestCase;

final class CarListingTest extends TestCase
{
    public function testNewListingIsADraftPricedInTunisianDinars(): void
    {
        $listing = ModelFactory::listing();

        self::assertSame(ListingStatus::DRAFT, $listing->getStatus());
        self::assertSame('TND', $listing->getCurrency());
        self::assertSame(0, $listing->getViewCount());
        self::assertNull($listing->getPublishedAt());
        self::assertCount(0, $listing->getModerationLogs());
    }

    public function testSlugIsAsciiAndLowerCase(): void
    {
        $listing = ModelFactory::listing(title: 'Citroën C3 Aircross - Première main');

        self::assertSame('citroen-c3-aircross-premiere-main', $listing->getSlug());
    }

    public function testSlugFollowsTheTitle(): void
    {
        $listing = ModelFactory::listing()->setTitle('Golf 8 GTI');

        self::assertSame('golf-8-gti', $listing->getSlug());
    }

    public function testSellerTypeIsDerivedFromTheOwner(): void
    {
        self::assertSame(SellerType::PRIVATE, ModelFactory::listing(ModelFactory::user())->getSellerType());
        self::assertSame(SellerType::DEALER, ModelFactory::listing(ModelFactory::dealer())->getSellerType());
    }

    public function testBrandIsReadThroughTheModel(): void
    {
        $listing = ModelFactory::listing(carModel: ModelFactory::carModel('Kia', 'Picanto'));

        self::assertSame('Kia', $listing->getBrand()->getName());
        self::assertSame('Kia Picanto', $listing->getCarModel()->getFullName());
    }

    public function testListingCannotBePublishedStraightFromDraft(): void
    {
        $listing = ModelFactory::listing();

        $this->expectException(InvalidListingStatusTransitionException::class);
        $listing->changeStatus(ListingStatus::PUBLISHED);
    }

    public function testRefusedTransitionChangesNothing(): void
    {
        $listing = ModelFactory::listing();

        try {
            $listing->changeStatus(ListingStatus::PUBLISHED, ModelFactory::user('admin@example.test'));
            self::fail('The transition should have been refused.');
        } catch (InvalidListingStatusTransitionException) {
        }

        self::assertSame(ListingStatus::DRAFT, $listing->getStatus());
        self::assertCount(0, $listing->getModerationLogs());
        self::assertNull($listing->getPublishedAt());
    }

    public function testModerationWorkflowIsRecordedStepByStep(): void
    {
        $seller = ModelFactory::user('seller@example.test');
        $moderator = ModelFactory::user('moderator@example.test');
        $listing = ModelFactory::listing($seller);

        $listing->changeStatus(ListingStatus::PENDING, $seller);
        $listing->changeStatus(ListingStatus::PUBLISHED, $moderator, 'Photos et description conformes.');

        self::assertSame(ListingStatus::PUBLISHED, $listing->getStatus());
        self::assertNotNull($listing->getPublishedAt());

        $logs = $listing->getModerationLogs();
        self::assertCount(2, $logs);
        self::assertSame(ListingStatus::DRAFT, $logs[0]->getPreviousStatus());
        self::assertSame(ListingStatus::PENDING, $logs[0]->getNewStatus());
        self::assertSame($seller, $logs[0]->getActor());
        self::assertSame(ListingStatus::PENDING, $logs[1]->getPreviousStatus());
        self::assertSame(ListingStatus::PUBLISHED, $logs[1]->getNewStatus());
        self::assertSame($moderator, $logs[1]->getActor());
        self::assertSame('Photos et description conformes.', $logs[1]->getComment());
        self::assertSame($listing, $logs[1]->getListing());
    }

    public function testRejectionCanBeResubmitted(): void
    {
        $listing = ModelFactory::listing();
        $listing->changeStatus(ListingStatus::PENDING);
        $listing->changeStatus(ListingStatus::REJECTED, null, 'Photos floues.');
        $listing->changeStatus(ListingStatus::PENDING);

        self::assertSame(ListingStatus::PENDING, $listing->getStatus());
        self::assertCount(3, $listing->getModerationLogs());
        self::assertNull($listing->getModerationLogs()[2]->getActor());
    }

    public function testReactivationAfterSuspensionKeepsTheOriginalPublicationDate(): void
    {
        $listing = ModelFactory::listing();
        $listing->changeStatus(ListingStatus::PENDING);
        $listing->changeStatus(ListingStatus::PUBLISHED);
        $publishedAt = $listing->getPublishedAt();

        $listing->changeStatus(ListingStatus::SUSPENDED);
        $listing->changeStatus(ListingStatus::PUBLISHED);

        self::assertSame($publishedAt, $listing->getPublishedAt());
    }

    public function testMarkingAsSoldRecordsTheDateAndIsFinal(): void
    {
        $listing = ModelFactory::listing();
        $listing->changeStatus(ListingStatus::PENDING);
        $listing->changeStatus(ListingStatus::PUBLISHED);
        $listing->changeStatus(ListingStatus::SOLD);

        self::assertNotNull($listing->getSoldAt());

        $this->expectException(InvalidListingStatusTransitionException::class);
        $listing->changeStatus(ListingStatus::PUBLISHED);
    }

    public function testTheFirstImageBecomesTheMainImage(): void
    {
        $listing = ModelFactory::listing();
        $first = new ListingImage('first.jpg');
        $second = new ListingImage('second.jpg');

        $listing->addImage($first)->addImage($second);

        self::assertTrue($first->isMain());
        self::assertFalse($second->isMain());
        self::assertSame($first, $listing->getMainImage());
        self::assertSame($listing, $second->getListing());
    }

    public function testImagesKeepTheirInsertionOrderAsPosition(): void
    {
        $listing = ModelFactory::listing();
        $listing->addImage(new ListingImage('a.jpg'))->addImage(new ListingImage('b.jpg'))->addImage(new ListingImage('c.jpg'));

        self::assertSame([0, 1, 2], array_map(static fn (ListingImage $i): int => $i->getPosition(), $listing->getImages()->toArray()));
    }

    public function testAddingTheSameImageTwiceIsIgnored(): void
    {
        $listing = ModelFactory::listing();
        $image = new ListingImage('a.jpg');

        $listing->addImage($image)->addImage($image);

        self::assertCount(1, $listing->getImages());
    }

    public function testAddingAnImageFlaggedAsMainDemotesThePreviousOne(): void
    {
        $listing = ModelFactory::listing();
        $first = new ListingImage('first.jpg');
        $newMain = new ListingImage('cover.jpg', isMain: true);

        $listing->addImage($first)->addImage($newMain);

        self::assertFalse($first->isMain());
        self::assertTrue($newMain->isMain());
        self::assertSame(1, $this->countMainImages($listing->getImages()->toArray()));
    }

    public function testSetMainImageKeepsExactlyOneMainImage(): void
    {
        $listing = ModelFactory::listing();
        $first = new ListingImage('first.jpg');
        $second = new ListingImage('second.jpg');
        $listing->addImage($first)->addImage($second);

        $listing->setMainImage($second);

        self::assertFalse($first->isMain());
        self::assertTrue($second->isMain());
        self::assertSame(1, $this->countMainImages($listing->getImages()->toArray()));
    }

    public function testAnImageOfAnotherListingCannotBecomeTheMainImage(): void
    {
        $listing = ModelFactory::listing();
        $listing->addImage(new ListingImage('mine.jpg'));
        $foreign = new ListingImage('foreign.jpg');
        ModelFactory::listing()->addImage($foreign);

        $this->expectException(\InvalidArgumentException::class);
        $listing->setMainImage($foreign);
    }

    public function testRemovingTheMainImagePromotesTheNextOne(): void
    {
        $listing = ModelFactory::listing();
        $first = new ListingImage('first.jpg');
        $second = new ListingImage('second.jpg');
        $listing->addImage($first)->addImage($second);

        $listing->removeImage($first);

        self::assertCount(1, $listing->getImages());
        self::assertTrue($second->isMain());
        self::assertSame($second, $listing->getMainImage());
    }

    public function testRemovingANonMainImageKeepsTheMainImage(): void
    {
        $listing = ModelFactory::listing();
        $first = new ListingImage('first.jpg');
        $second = new ListingImage('second.jpg');
        $listing->addImage($first)->addImage($second);

        $listing->removeImage($second);

        self::assertSame($first, $listing->getMainImage());
    }

    public function testRemovingTheLastImageLeavesNoMainImage(): void
    {
        $listing = ModelFactory::listing();
        $only = new ListingImage('only.jpg');
        $listing->addImage($only)->removeImage($only);

        self::assertCount(0, $listing->getImages());
        self::assertNull($listing->getMainImage());
    }

    public function testSubmissionDateIsTheCreationDateUntilTheListingIsSent(): void
    {
        $listing = ModelFactory::listing();

        self::assertSame($listing->getCreatedAt(), $listing->getSubmittedAt());
    }

    public function testSubmissionDateIsWhenTheListingWasLastSentToTheModerators(): void
    {
        $listing = ModelFactory::listing();
        $listing->addImage(new ListingImage('a.webp'));
        $listing->changeStatus(ListingStatus::PENDING);
        $listing->changeStatus(ListingStatus::REJECTED, null, 'Non.');
        $listing->changeStatus(ListingStatus::PENDING);

        $lastSending = $listing->getModerationLogs()->last();
        self::assertSame(ListingStatus::PENDING, $lastSending->getNewStatus());
        self::assertSame($lastSending->getCreatedAt(), $listing->getSubmittedAt());
    }

    public function testRefusalCommentIsTheModeratorsMessageWhileTheListingIsRefused(): void
    {
        $listing = ModelFactory::listing();
        $listing->addImage(new ListingImage('a.webp'));
        $listing->changeStatus(ListingStatus::PENDING);
        $listing->changeStatus(ListingStatus::REJECTED, ModelFactory::user('moderator@example.test'), 'Photos trop sombres.');

        self::assertSame('Photos trop sombres.', $listing->getLastRefusalComment());
    }

    public function testRefusalCommentIsTheLastOneAfterASecondRefusal(): void
    {
        $listing = ModelFactory::listing();
        $listing->addImage(new ListingImage('a.webp'));
        $listing->changeStatus(ListingStatus::PENDING);
        $listing->changeStatus(ListingStatus::REJECTED, null, 'Premier message.');
        $listing->changeStatus(ListingStatus::PENDING);
        $listing->changeStatus(ListingStatus::REJECTED, null, 'Second message.');

        self::assertSame('Second message.', $listing->getLastRefusalComment());
    }

    public function testThereIsNoRefusalCommentOutsideTheRefusedStatus(): void
    {
        $listing = ModelFactory::listing();
        self::assertNull($listing->getLastRefusalComment());

        $listing->addImage(new ListingImage('a.webp'));
        $listing->changeStatus(ListingStatus::PENDING);
        $listing->changeStatus(ListingStatus::REJECTED, null, 'Message.');
        $listing->changeStatus(ListingStatus::PENDING);

        self::assertNull($listing->getLastRefusalComment(), 'Sent again: the old message is no longer shown.');
    }

    public function testViewCounterIncrements(): void
    {
        $listing = ModelFactory::listing()->incrementViewCount()->incrementViewCount();

        self::assertSame(2, $listing->getViewCount());
    }

    /**
     * @param list<ListingImage> $images
     */
    private function countMainImages(array $images): int
    {
        return \count(array_filter($images, static fn (ListingImage $i): bool => $i->isMain()));
    }
}

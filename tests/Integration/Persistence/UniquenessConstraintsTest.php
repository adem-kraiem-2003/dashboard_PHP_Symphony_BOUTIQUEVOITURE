<?php

declare(strict_types=1);

namespace App\Tests\Integration\Persistence;

use App\Entity\Brand;
use App\Entity\CarModel;
use App\Entity\Conversation;
use App\Entity\DealerProfile;
use App\Entity\Favorite;
use App\Entity\ListingImage;
use App\Entity\User;
use App\Tests\Integration\PersistenceTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Every uniqueness rule is enforced by the database itself, not only by validation.
 */
final class UniquenessConstraintsTest extends PersistenceTestCase
{
    public function testTwoUsersCannotShareAnEmailEvenWithDifferentCase(): void
    {
        $this->persistUser('same@example.test');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->persistUser('SAME@example.test');
    }

    public function testValidatorReportsATakenEmailBeforeTheDatabaseDoes(): void
    {
        $this->persistUser('taken@example.test');
        $validator = self::getContainer()->get(ValidatorInterface::class);

        $violations = $validator->validate(new User('taken@example.test', 'Autre', 'Personne'));

        self::assertCount(1, $violations);
        self::assertSame('email', $violations[0]->getPropertyPath());
        self::assertSame('Cette adresse e-mail est déjà utilisée.', $violations[0]->getMessage());
    }

    public function testAUserHasAtMostOneDealerProfile(): void
    {
        $user = $this->persistUser('dealer@example.test', flush: false);
        $first = new DealerProfile($user, 'Garage A', '+216 71 000 001', 'Tunis');
        $this->em->persist($first);
        $this->em->flush();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em->persist(new DealerProfile($user, 'Garage B', '+216 71 000 002', 'Sousse'));
        $this->em->flush();
    }

    public function testDealerSlugIsUnique(): void
    {
        foreach (['a@example.test', 'b@example.test'] as $i => $email) {
            $user = $this->persistUser($email, flush: false);
            $profile = new DealerProfile($user, 'Auto Prestige', '+216 71 000 00'.$i, 'Tunis');
            $this->em->persist($profile);
            if (0 === $i) {
                $this->em->flush();
            }
        }

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em->flush();
    }

    public function testBrandNameAndSlugAreUnique(): void
    {
        $this->em->persist(new Brand('Peugeot'));
        $this->em->flush();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em->persist(new Brand('Peugeot'));
        $this->em->flush();
    }

    public function testAModelNameIsUniquePerBrandButReusableAcrossBrands(): void
    {
        $peugeot = new Brand('Peugeot');
        $citroen = new Brand('Citroën');
        $this->em->persist($peugeot);
        $this->em->persist($citroen);
        $this->em->persist(new CarModel($peugeot, '308'));
        $this->em->persist(new CarModel($citroen, '308'));
        $this->em->flush();

        self::assertSame(2, $this->countRows('car_model', "slug = '308'"));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em->persist(new CarModel($peugeot, '308'));
        $this->em->flush();
    }

    public function testAUserCanFavouriteAListingOnlyOnce(): void
    {
        $listing = $this->persistListing();
        $buyer = $this->persistUser('buyer@example.test');
        $this->em->persist(new Favorite($buyer, $listing));
        $this->em->flush();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em->persist(new Favorite($buyer, $listing));
        $this->em->flush();
    }

    public function testABuyerHasASingleConversationPerListing(): void
    {
        $listing = $this->persistListing();
        $buyer = $this->persistUser('buyer@example.test');
        $this->em->persist(new Conversation($listing, $buyer));
        $this->em->flush();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em->persist(new Conversation($listing, $buyer));
        $this->em->flush();
    }

    public function testTwoBuyersCanEachTalkToTheSameSeller(): void
    {
        $listing = $this->persistListing();
        $this->em->persist(new Conversation($listing, $this->persistUser('buyer1@example.test')));
        $this->em->persist(new Conversation($listing, $this->persistUser('buyer2@example.test')));
        $this->em->flush();

        self::assertSame(2, $this->countRows('conversation'));
    }

    public function testAnImageFileNameCannotBeUsedTwice(): void
    {
        // Two listings of the same seller and the same car model (brand and email are unique).
        $seller = $this->persistUser('seller@example.test');
        $carModel = $this->persistCarModel();
        $first = $this->persistListing($seller, $carModel);
        $second = $this->persistListing($seller, $carModel, 'Seconde annonce');
        $first->addImage(new ListingImage('shared.jpg'));
        $this->em->flush();

        $this->expectException(UniqueConstraintViolationException::class);
        $second->addImage(new ListingImage('shared.jpg'));
        $this->em->flush();
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\DealerProfile;
use App\Entity\User;
use App\Tests\Support\ModelFactory;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    public function testEmailIsNormalisedToLowerCaseWithoutSurroundingSpaces(): void
    {
        $user = new User('  Ali.Ben@Example.TEST ', 'Ali', 'Ben');

        self::assertSame('ali.ben@example.test', $user->getEmail());
        self::assertSame('ali.ben@example.test', $user->getUserIdentifier());
    }

    // ------------------------------------------------------------------ the session of a user (isEqualTo)

    public function testUserIsEqualToItsOwnRecordLoadedAgain(): void
    {
        $inSession = ModelFactory::user()->setPassword('hash-of-the-password');
        $fromDatabase = ModelFactory::user()->setPassword('hash-of-the-password');

        self::assertTrue($inSession->isEqualTo($fromDatabase));
    }

    public function testUserKeptInTheSessionKeepsOnlyAFingerprintOfThePasswordAndIsStillEqual(): void
    {
        $fromDatabase = ModelFactory::user()->setPassword('hash-of-the-password');

        $inSession = unserialize(serialize($fromDatabase));

        self::assertNotSame('hash-of-the-password', $inSession->getPassword(), 'The hash itself stays out of the session.');
        self::assertTrue($inSession->isEqualTo($fromDatabase));
    }

    public function testChangingThePasswordEndsTheOtherSessions(): void
    {
        $inSession = unserialize(serialize(ModelFactory::user()->setPassword('old-hash')));
        $fromDatabase = ModelFactory::user()->setPassword('new-hash');

        self::assertFalse($inSession->isEqualTo($fromDatabase));
    }

    public function testDisablingTheAccountEndsItsSessionsAtOnce(): void
    {
        $inSession = unserialize(serialize(ModelFactory::user()->setPassword('hash')));
        $fromDatabase = ModelFactory::user()->setPassword('hash')->setIsActive(false);

        self::assertFalse($inSession->isEqualTo($fromDatabase));
    }

    public function testChangingTheStoredRolesEndsTheSession(): void
    {
        $inSession = unserialize(serialize(ModelFactory::user()->setRoles(['ROLE_MODERATOR'])->setPassword('hash')));
        $demoted = ModelFactory::user()->setPassword('hash');
        $promoted = ModelFactory::user()->setRoles(['ROLE_ADMIN'])->setPassword('hash');

        self::assertFalse($inSession->isEqualTo($demoted), 'A demoted moderator must not keep the rights of his session.');
        self::assertFalse($inSession->isEqualTo($promoted));
    }

    public function testTheSameRolesInAnotherOrderDoNotEndTheSession(): void
    {
        $inSession = unserialize(serialize(ModelFactory::user()->setRoles(['ROLE_ADMIN', 'ROLE_MODERATOR'])->setPassword('hash')));
        $fromDatabase = ModelFactory::user()->setRoles(['ROLE_MODERATOR', 'ROLE_ADMIN'])->setPassword('hash');

        self::assertTrue($inSession->isEqualTo($fromDatabase));
    }

    public function testChangingTheEmailDoesNotEndTheSession(): void
    {
        $inSession = unserialize(serialize(ModelFactory::user('old@example.test')->setPassword('hash')));
        $fromDatabase = ModelFactory::user('new@example.test')->setPassword('hash');

        self::assertTrue($inSession->isEqualTo($fromDatabase));
    }

    public function testRoleUserIsAlwaysPresent(): void
    {
        self::assertSame(['ROLE_USER'], ModelFactory::user()->getRoles());
    }

    public function testStoredRolesAreKeptWithoutDuplicates(): void
    {
        $user = ModelFactory::user()->setRoles(['ROLE_ADMIN', 'ROLE_USER', 'ROLE_ADMIN']);

        self::assertEqualsCanonicalizing(['ROLE_ADMIN', 'ROLE_USER'], $user->getRoles());
    }

    public function testRoleDealerIsDerivedFromTheDealerProfileAndNeverStored(): void
    {
        $user = ModelFactory::user()->setRoles(['ROLE_DEALER']);
        self::assertSame(['ROLE_USER'], $user->getRoles(), 'ROLE_DEALER must not be granted by setRoles().');

        $dealer = ModelFactory::dealer();
        self::assertContains('ROLE_DEALER', $dealer->getRoles());
        self::assertTrue($dealer->isDealer());
    }

    public function testADealerProfileIsOptional(): void
    {
        self::assertNull(ModelFactory::user()->getDealerProfile());
        self::assertFalse(ModelFactory::user()->isDealer());
    }

    public function testCreatingADealerProfileLinksItToItsOwner(): void
    {
        $user = ModelFactory::user();
        $profile = new DealerProfile($user, 'Garage Él Amen', '+216 71 000 000', 'Tunis');

        self::assertSame($profile, $user->getDealerProfile());
        self::assertSame($user, $profile->getOwner());
        self::assertSame('garage-el-amen', $profile->getSlug());
    }

    public function testNewAccountIsActiveAndNotVerified(): void
    {
        $user = ModelFactory::user();

        self::assertTrue($user->isActive());
        self::assertFalse($user->isVerified());
        self::assertNull($user->getUpdatedAt());
    }

    public function testSessionSerialisationNeverContainsTheRawPasswordHash(): void
    {
        $user = ModelFactory::user()->setPassword('$2y$13$secret-hash');

        $data = $user->__serialize();

        self::assertSame(hash('crc32c', '$2y$13$secret-hash'), $data["\0".User::class."\0password"]);
        self::assertStringNotContainsString('secret-hash', serialize($user));
    }

    public function testIsSameAsComparesPersistedUsersById(): void
    {
        $a = ModelFactory::withId(ModelFactory::user('a@example.test'), 7);
        $sameRow = ModelFactory::withId(ModelFactory::user('a@example.test'), 7);
        $other = ModelFactory::withId(ModelFactory::user('b@example.test'), 8);

        self::assertTrue($a->isSameAs($a));
        self::assertTrue($a->isSameAs($sameRow));
        self::assertFalse($a->isSameAs($other));
    }

    public function testTwoUnsavedUsersAreNotTheSameUser(): void
    {
        self::assertFalse(ModelFactory::user('a@example.test')->isSameAs(ModelFactory::user('a@example.test')));
    }
}

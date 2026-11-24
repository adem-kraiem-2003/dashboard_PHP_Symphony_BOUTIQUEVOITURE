<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Security\ListingVoter;
use App\Tests\Support\ModelFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class ListingVoterTest extends TestCase
{
    public function testOwnerMayManageTheirListing(): void
    {
        $owner = ModelFactory::withId(ModelFactory::user('owner@example.test'), 1);
        $listing = ModelFactory::listing($owner);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($owner, $listing));
    }

    public function testAnotherMemberMayNot(): void
    {
        $owner = ModelFactory::withId(ModelFactory::user('owner@example.test'), 1);
        $other = ModelFactory::withId(ModelFactory::user('other@example.test'), 2);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($other, ModelFactory::listing($owner)));
    }

    public function testAdministratorsAreNotOwnersEither(): void
    {
        $owner = ModelFactory::withId(ModelFactory::user('owner@example.test'), 1);
        $admin = ModelFactory::withId(ModelFactory::user('admin@example.test'), 3)->setRoles(['ROLE_ADMIN']);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($admin, ModelFactory::listing($owner)));
    }

    public function testOtherAttributesAndSubjectsAreNotItsBusiness(): void
    {
        $owner = ModelFactory::withId(ModelFactory::user('owner@example.test'), 1);
        $token = new UsernamePasswordToken($owner, 'main', $owner->getRoles());
        $voter = new ListingVoter();

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, ModelFactory::listing($owner), ['SOMETHING_ELSE']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, new \stdClass(), [ListingVoter::MANAGE]));
    }

    private function vote(object $user, object $listing): int
    {
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());

        return (new ListingVoter())->vote($token, $listing, [ListingVoter::MANAGE]);
    }
}

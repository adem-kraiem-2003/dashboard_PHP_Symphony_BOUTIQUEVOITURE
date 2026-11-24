<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\CarListing;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Who may manage a listing (send it for review, mark it sold, delete it): its owner, and nobody else.
 * Moderators act on listings through the back office, with their own role.
 * The id in an address never authorizes anything by itself: every action asks this voter.
 */
final class ListingVoter extends Voter
{
    public const MANAGE = 'LISTING_MANAGE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::MANAGE === $attribute && $subject instanceof CarListing;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        return $user instanceof User && $subject instanceof CarListing && $subject->getOwner()->isSameAs($user);
    }
}

<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Conversation;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Who may read and write in a conversation: the buyer and the seller, and nobody else. Not the moderators, not the
 * administrators: private messages are private. The id in an address never authorizes anything by itself.
 */
final class ConversationVoter extends Voter
{
    public const PARTICIPATE = 'CONVERSATION_PARTICIPATE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::PARTICIPATE === $attribute && $subject instanceof Conversation;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        return $user instanceof User && $subject instanceof Conversation && $subject->isParticipant($user);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Conversation;
use App\Exception\NotAConversationParticipantException;
use App\Exception\SelfMessagingNotAllowedException;
use App\Tests\Support\ModelFactory;
use PHPUnit\Framework\TestCase;

final class ConversationTest extends TestCase
{
    public function testASellerCannotStartAConversationOnTheirOwnListing(): void
    {
        $seller = ModelFactory::user('seller@example.test');
        $listing = ModelFactory::listing($seller);

        $this->expectException(SelfMessagingNotAllowedException::class);
        new Conversation($listing, $seller);
    }

    public function testSelfMessagingIsDetectedEvenWhenTheUserIsAnotherInstanceOfTheSameRow(): void
    {
        $seller = ModelFactory::withId(ModelFactory::user('seller@example.test'), 5);
        $sameRow = ModelFactory::withId(ModelFactory::user('seller@example.test'), 5);

        $this->expectException(SelfMessagingNotAllowedException::class);
        new Conversation(ModelFactory::listing($seller), $sameRow);
    }

    public function testConversationLinksTheBuyerToTheListingOwner(): void
    {
        $seller = ModelFactory::user('seller@example.test');
        $buyer = ModelFactory::user('buyer@example.test');
        $listing = ModelFactory::listing($seller);

        $conversation = new Conversation($listing, $buyer);

        self::assertSame($buyer, $conversation->getBuyer());
        self::assertSame($seller, $conversation->getSeller());
        self::assertSame($listing, $conversation->getListing());
        self::assertCount(0, $conversation->getMessages());
    }

    public function testOnlyTheTwoPartiesAreParticipants(): void
    {
        [$seller, $buyer, $stranger] = [
            ModelFactory::user('seller@example.test'),
            ModelFactory::user('buyer@example.test'),
            ModelFactory::user('stranger@example.test'),
        ];
        $conversation = new Conversation(ModelFactory::listing($seller), $buyer);

        self::assertTrue($conversation->isParticipant($seller));
        self::assertTrue($conversation->isParticipant($buyer));
        self::assertFalse($conversation->isParticipant($stranger));
    }

    public function testAMessageIsStoredAndUpdatesTheConversationActivity(): void
    {
        [$seller, $buyer] = [ModelFactory::user('seller@example.test'), ModelFactory::user('buyer@example.test')];
        $conversation = new Conversation(ModelFactory::listing($seller), $buyer);

        $message = $conversation->addMessage($buyer, 'Bonjour, est-elle toujours disponible ?');

        self::assertCount(1, $conversation->getMessages());
        self::assertSame($buyer, $message->getSender());
        self::assertSame($conversation, $message->getConversation());
        self::assertSame('Bonjour, est-elle toujours disponible ?', $message->getContent());
        self::assertSame($message->getCreatedAt(), $conversation->getLastMessageAt());
    }

    public function testSendingAMessageMarksTheConversationAsReadForTheSenderOnly(): void
    {
        [$seller, $buyer] = [ModelFactory::user('seller@example.test'), ModelFactory::user('buyer@example.test')];
        $conversation = new Conversation(ModelFactory::listing($seller), $buyer);

        $conversation->addMessage($buyer, 'Bonjour');

        self::assertNotNull($conversation->getBuyerLastReadAt());
        self::assertNull($conversation->getSellerLastReadAt());

        $conversation->markReadBy($seller);
        self::assertNotNull($conversation->getSellerLastReadAt());
    }

    public function testAStrangerCannotWriteInAPrivateConversation(): void
    {
        $conversation = new Conversation(ModelFactory::listing(ModelFactory::user('seller@example.test')), ModelFactory::user('buyer@example.test'));

        try {
            $conversation->addMessage(ModelFactory::user('stranger@example.test'), 'Je lis votre discussion.');
            self::fail('A non participant must not be able to write.');
        } catch (NotAConversationParticipantException) {
        }

        self::assertCount(0, $conversation->getMessages());
    }

    public function testAStrangerCannotMarkTheConversationAsRead(): void
    {
        $conversation = new Conversation(ModelFactory::listing(ModelFactory::user('seller@example.test')), ModelFactory::user('buyer@example.test'));

        $this->expectException(NotAConversationParticipantException::class);
        $conversation->markReadBy(ModelFactory::user('stranger@example.test'));
    }

    public function testTheOtherParticipantIsTheCounterpart(): void
    {
        [$seller, $buyer] = [ModelFactory::user('seller@example.test'), ModelFactory::user('buyer@example.test')];
        $conversation = new Conversation(ModelFactory::listing($seller), $buyer);

        self::assertSame($seller, $conversation->getOtherParticipant($buyer));
        self::assertSame($buyer, $conversation->getOtherParticipant($seller));

        $this->expectException(NotAConversationParticipantException::class);
        $conversation->getOtherParticipant(ModelFactory::user('stranger@example.test'));
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CarListing;
use App\Entity\Conversation;
use App\Entity\User;
use App\Enum\ListingStatus;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The private messages between a buyer and a seller: writing from a listing, the inbox, what is unread,
 * and who may read.
 */
final class MessagingTest extends FunctionalTestCase
{
    // ------------------------------------------------------------------ writing from a listing

    public function testListingPageOffersTheRightThingToEachVisitor(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $listing = $this->listing($seller);
        $address = '/annonces/'.$listing->getId().'-'.$listing->getSlug();

        $crawler = $client->request('GET', $address);
        self::assertCount(0, $crawler->filter('form.contact-form'), 'A visitor cannot write.');
        self::assertCount(1, $crawler->filter('.listing-detail__actions:not(.listing-detail__actions--secondary) a[href="/connexion"]'), 'But is sent to sign in.');

        $client->loginUser($seller);
        $crawler = $client->request('GET', $address);
        self::assertCount(0, $crawler->filter('form.contact-form'), 'A seller does not write to themselves.');
        self::assertCount(0, $crawler->filter('.listing-detail__actions a[href="#ecrire"]'));

        $client->loginUser($this->user('buyer@example.test'));
        $crawler = $client->request('GET', $address);
        self::assertSame('/annonces/'.$listing->getId().'/contacter', $crawler->filter('form.contact-form')->attr('action'));
        self::assertCount(1, $crawler->filter('.listing-detail__actions a[href="#ecrire"]'));
        self::assertCount(0, $crawler->filter('main [data-soon]'), 'The message button works.');
    }

    public function testBuyerWritesToTheSellerAndStartsAConversation(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test', [], 'Leila', 'Vendeuse');
        $buyer = $this->user('buyer@example.test', [], 'Sami', 'Acheteur');
        $listing = $this->listing($seller, 'Peugeot 208 Allure');
        $client->loginUser($buyer);

        $crawler = $client->request('GET', '/annonces/'.$listing->getId().'-'.$listing->getSlug());
        $client->submit($crawler->filter('form.contact-form')->form(['content' => '  Bonjour, est-elle disponible ?  ']));

        $conversations = $this->em()->getRepository(Conversation::class)->findAll();
        self::assertCount(1, $conversations);
        self::assertSame($buyer->getId(), $conversations[0]->getBuyer()->getId());
        self::assertSame($seller->getId(), $conversations[0]->getSeller()->getId());
        self::assertSame($listing->getId(), $conversations[0]->getListing()?->getId());
        self::assertCount(1, $conversations[0]->getMessages());
        self::assertSame('Bonjour, est-elle disponible ?', $conversations[0]->getMessages()->first()->getContent(), 'Trimmed.');
        self::assertResponseRedirects('/messages/'.$conversations[0]->getId());

        $crawler = $client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'message est envoyé');
        self::assertSelectorTextContains('.thread__title', 'Peugeot 208 Allure');
        self::assertSelectorTextContains('.thread__label', 'Leila Vendeuse');
        self::assertCount(1, $crawler->filter('.bubble--mine'));
        self::assertSelectorTextContains('.bubble__text', 'Bonjour, est-elle disponible ?');
        self::assertSelectorNotExists('.conversation__unread', 'Nothing is unread for the person who wrote.');
    }

    public function testASecondMessageAboutTheSameListingContinuesTheSameConversation(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));
        $client->loginUser($this->user('buyer@example.test'));
        $address = '/annonces/'.$listing->getId().'-'.$listing->getSlug();

        foreach (['Premier message', 'Second message'] as $text) {
            $crawler = $client->request('GET', $address);
            $client->submit($crawler->filter('form.contact-form')->form(['content' => $text]));
        }

        $conversations = $this->em()->getRepository(Conversation::class)->findAll();
        self::assertCount(1, $conversations);
        self::assertSame(['Premier message', 'Second message'], $conversations[0]->getMessages()->map(static fn ($message): string => $message->getContent())->toArray());
    }

    public function testEachListingAndEachBuyerGetsTheirOwnConversation(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $first = $this->listing($seller, 'Une');
        $second = $this->listing($seller, 'Deux');
        foreach (['one@example.test', 'two@example.test'] as $email) {
            $client->loginUser($this->user($email));
            foreach ([$first, $second] as $listing) {
                $this->post($client, '/annonces/'.$listing->getId().'/contacter', ['content' => 'Bonjour']);
            }
        }

        self::assertSame(4, $this->em()->getRepository(Conversation::class)->count([]));
    }

    public function testASellerCannotWriteToThemselves(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $listing = $this->listing($seller);
        $client->loginUser($seller);

        $this->post($client, '/annonces/'.$listing->getId().'/contacter', ['content' => 'Bonjour moi']);

        self::assertResponseRedirects('/annonces/'.$listing->getId().'-'.$listing->getSlug());
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'vous ne pouvez pas vous écrire à vous-même');
        self::assertSame(0, $this->em()->getRepository(Conversation::class)->count([]));
    }

    public function testBlankOrTooLongMessagesAreRefused(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));
        $client->loginUser($this->user('buyer@example.test'));
        $address = '/annonces/'.$listing->getId().'/contacter';

        foreach (['', "  \n  "] as $content) {
            $this->post($client, $address, ['content' => $content]);
            $client->followRedirect();
            self::assertSelectorTextContains('.flash--error', 'Écrivez un message');
        }
        $this->post($client, $address, ['content' => str_repeat('a', 2001)]);
        $client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'trop long (2000 caractères au maximum)');
        self::assertSame(0, $this->em()->getRepository(Conversation::class)->count([]), 'Nothing was created.');

        $this->post($client, $address, ['content' => str_repeat('a', 2000)]);
        self::assertSame(1, $this->em()->getRepository(Conversation::class)->count([]));
    }

    public function testOnlyAPublishedListingCanBeWrittenAbout(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $draft = $this->listing($seller, 'Brouillon', ListingStatus::DRAFT);
        $client->loginUser($this->user('buyer@example.test'));

        $this->post($client, '/annonces/'.$draft->getId().'/contacter', ['content' => 'Bonjour']);
        self::assertResponseStatusCodeSame(404);
        $this->post($client, '/annonces/999999/contacter', ['content' => 'Bonjour']);
        self::assertResponseStatusCodeSame(404);
        self::assertSame(0, $this->em()->getRepository(Conversation::class)->count([]));
    }

    public function testWritingNeedsSigningInTheTokenAndAPost(): void
    {
        $client = $this->start();
        $listing = $this->listing($this->user('seller@example.test'));

        $client->request('POST', '/annonces/'.$listing->getId().'/contacter', ['content' => 'Bonjour']);
        self::assertResponseRedirects('/connexion');

        $client->loginUser($this->user('buyer@example.test'));
        $client->request('POST', '/annonces/'.$listing->getId().'/contacter', ['content' => 'Bonjour']);
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/annonces/'.$listing->getId().'/contacter');
        self::assertResponseStatusCodeSame(405);
        self::assertSame(0, $this->em()->getRepository(Conversation::class)->count([]));
    }

    // ------------------------------------------------------------------ the inbox, unread messages

    public function testSellerSeesWhatIsUnreadAndOpeningTheConversationReadsIt(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $buyer = $this->user('buyer@example.test');
        $listing = $this->listing($seller, 'Peugeot 208 Allure');
        $conversation = $this->conversation($listing, $buyer, 'Bonjour');
        $client->loginUser($seller);

        $crawler = $client->request('GET', '/compte');
        self::assertStringStartsWith('1', trim($crawler->filter('.space-nav__count')->text()), 'One conversation has something unread.');

        // The inbox opens the most recent conversation: reading it.
        $crawler = $client->request('GET', '/messages');
        self::assertSelectorTextContains('.bubble__text', 'Bonjour');
        self::assertCount(0, $client->request('GET', '/compte')->filter('.space-nav__count'));
        self::assertFalse($this->reload($conversation)->isUnreadFor($seller));
        self::assertCount(0, $crawler->filter('.conversation__unread'), 'Opened: no more dot in the list.');
    }

    public function testSellerRepliesAndTheBuyerHasSomethingUnread(): void
    {
        $client = $this->start();
        $seller = $this->user('seller@example.test');
        $buyer = $this->user('buyer@example.test');
        $conversation = $this->conversation($this->listing($seller), $buyer, 'Bonjour');
        // Dates are kept to the second: the first message must be older than the reply for the reply to count as new.
        $this->setLastMessageAt($conversation, '-1 hour');
        $client->loginUser($seller);

        $crawler = $client->request('GET', '/messages/'.$conversation->getId());
        $client->submit($crawler->filter('.thread__composer')->form(['content' => 'Oui, elle est disponible.']));

        self::assertResponseRedirects('/messages/'.$conversation->getId());
        $messages = $this->reload($conversation)->getMessages();
        self::assertCount(2, $messages);
        self::assertSame($seller->getId(), $messages->last()->getSender()->getId());

        $client->loginUser($buyer);
        $crawler = $client->request('GET', '/compte');
        self::assertStringStartsWith('1', trim($crawler->filter('.space-nav__count')->text()));
        $crawler = $client->request('GET', '/messages/'.$conversation->getId());
        self::assertSame(['Bonjour', 'Oui, elle est disponible.'], $crawler->filter('.bubble__text')->each(static fn (Crawler $text): string => trim($text->text())));
        self::assertCount(1, $crawler->filter('.bubble--mine'), 'Only the buyer\'s own message is on the right.');
    }

    public function testInboxListsOnlyTheMembersConversationsMostRecentFirstWithAPreview(): void
    {
        $client = $this->start();
        $member = $this->user('member@example.test');
        $seller = $this->user('seller@example.test', [], 'Leila', 'Vendeuse');
        $old = $this->conversation($this->listing($seller, 'Ancienne annonce'), $member, 'Vieux message');
        $recent = $this->conversation($this->listing($seller, 'Annonce récente'), $member, str_repeat('x', 100));
        $this->conversation($this->listing($seller, 'Pas pour moi'), $this->user('stranger@example.test'), 'Secret');
        $this->setLastMessageAt($old, '-3 days');
        $this->setLastMessageAt($recent, '-1 hour');
        $client->loginUser($member);

        $crawler = $client->request('GET', '/messages');

        self::assertSame(['Annonce récente', 'Ancienne annonce'], $crawler->filter('.conversation__listing')->each(static fn (Crawler $listing): string => trim($listing->text())));
        self::assertStringNotContainsString('Secret', $crawler->html());
        self::assertSame(str_repeat('x', 80).'…', trim($crawler->filter('.conversation__preview')->eq(0)->text()), 'A long message is cut in the list.');
        self::assertCount(1, $crawler->filter('.conversation.is-current'));
        self::assertSelectorTextContains('.conversation.is-current', 'Annonce récente');
        self::assertSelectorTextContains('.conversation__name', 'Leila Vendeuse');

        $crawler = $client->request('GET', '/messages/'.$old->getId());
        self::assertSelectorTextContains('.conversation.is-current', 'Ancienne annonce');
        self::assertSelectorTextContains('.bubble__text', 'Vieux message');
    }

    public function testASellerWhoIsADealerAppearsUnderTheirCompanyName(): void
    {
        $client = $this->start();
        $buyer = $this->user('buyer@example.test');
        $conversation = $this->conversation($this->listing($this->dealer()), $buyer, 'Bonjour');
        $client->loginUser($buyer);

        $client->request('GET', '/messages/'.$conversation->getId());

        self::assertSelectorTextContains('.thread__label', 'Garage El Amen');
        self::assertSelectorTextContains('.conversation__name', 'Garage El Amen');
    }

    public function testMessageTextIsEscapedAndLineBreaksAreKept(): void
    {
        $client = $this->start();
        $buyer = $this->user('buyer@example.test');
        $conversation = $this->conversation($this->listing($this->user('seller@example.test')), $buyer, "<script>alert('x')</script>\nDeuxième ligne");
        $client->loginUser($buyer);

        $crawler = $client->request('GET', '/messages/'.$conversation->getId());

        $html = $crawler->filter('.bubble__text')->html();
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringContainsString('<br', $html);
    }

    public function testConversationOutlivesTheDeletionOfItsListing(): void
    {
        $client = $this->start();
        $buyer = $this->user('buyer@example.test');
        $listing = $this->listing($this->user('seller@example.test'), 'Bientôt supprimée');
        $conversation = $this->conversation($listing, $buyer, 'Bonjour');
        $this->change($listing, static fn (CarListing $managed) => null);
        $em = $this->currentEm();
        $em->remove($em->find(CarListing::class, $listing->getId()));
        $em->flush();
        // The first request uses the entity manager of the test: forget what it knows, as a real request would.
        $this->em();
        $client->loginUser($buyer);

        $crawler = $client->request('GET', '/messages/'.$conversation->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.thread__title', 'Annonce supprimée');
        self::assertSelectorTextContains('.bubble__text', 'Bonjour');
        self::assertCount(0, $crawler->filter('.thread__head a'));
    }

    public function testEmptyInboxSaysSo(): void
    {
        $client = $this->start();
        $client->loginUser($this->user('member@example.test'));

        $client->request('GET', '/messages');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.empty-state', 'Aucune conversation');
        self::assertSelectorNotExists('.inbox');
    }

    public function testDealerDashboardCountsTheUnreadConversations(): void
    {
        $client = $this->start();
        $dealer = $this->dealer();
        $listing = $this->listing($dealer);
        $this->conversation($listing, $this->user('one@example.test'), 'Bonjour');
        $this->conversation($listing, $this->user('two@example.test'), 'Bonsoir');
        $client->loginUser($dealer);

        $crawler = $client->request('GET', '/compte/pro');

        self::assertSame(['1', '0', '0', '2'], $crawler->filter('.kpi__value')->each(static fn (Crawler $value): string => trim($value->text())), 'Published, waiting, views, unread.');
    }

    // ------------------------------------------------------------------ privacy

    public function testOnlyTheTwoParticipantsCanReadOrWrite(): void
    {
        $client = $this->start();
        $conversation = $this->conversation($this->listing($this->user('seller@example.test')), $this->user('buyer@example.test'), 'Message privé');

        foreach ([
            $this->user('stranger@example.test'),
            $this->user('moderator@example.test', ['ROLE_MODERATOR']),
            $this->user('admin@example.test', ['ROLE_ADMIN']),
        ] as $outsider) {
            $client->loginUser($outsider);
            $client->request('GET', '/messages/'.$conversation->getId());
            self::assertResponseStatusCodeSame(403, $outsider->getEmail());
            $this->post($client, '/messages/'.$conversation->getId().'/envoyer', ['content' => 'Je m\'invite']);
            self::assertResponseStatusCodeSame(403, $outsider->getEmail());
        }

        self::assertCount(1, $this->reload($conversation)->getMessages());
    }

    public function testVisitorsAreSentToSignInAndUnknownConversationsAreNotFound(): void
    {
        $client = $this->start();
        $conversation = $this->conversation($this->listing($this->user('seller@example.test')), $this->user('buyer@example.test'), 'Bonjour');

        foreach (['/messages', '/messages/'.$conversation->getId()] as $address) {
            $client->request('GET', $address);
            self::assertResponseRedirects('/connexion', null, $address);
        }
        $client->request('POST', '/messages/'.$conversation->getId().'/envoyer', ['content' => 'x']);
        self::assertResponseRedirects('/connexion');

        $client->loginUser($this->user('member@example.test'));
        $client->request('GET', '/messages/999999');
        self::assertResponseStatusCodeSame(404);
        $this->post($client, '/messages/999999/envoyer', ['content' => 'x']);
        self::assertResponseStatusCodeSame(404);
    }

    public function testSendingNeedsTheTokenAndNeverEmptyOrLongText(): void
    {
        $client = $this->start();
        $buyer = $this->user('buyer@example.test');
        $conversation = $this->conversation($this->listing($this->user('seller@example.test')), $buyer, 'Bonjour');
        $client->loginUser($buyer);

        $client->request('POST', '/messages/'.$conversation->getId().'/envoyer', ['content' => 'Sans jeton']);
        self::assertResponseStatusCodeSame(403);

        foreach (['', str_repeat('a', 2001)] as $content) {
            $this->post($client, '/messages/'.$conversation->getId().'/envoyer', ['content' => $content]);
            self::assertResponseRedirects('/messages/'.$conversation->getId());
            $client->followRedirect();
            self::assertSelectorExists('.flash--error');
        }
        self::assertCount(1, $this->reload($conversation)->getMessages());
    }

    // ------------------------------------------------------------------ helpers

    /**
     * A conversation in the database: the buyer wrote the first message.
     */
    private function conversation(CarListing $listing, User $buyer, string $firstMessage): Conversation
    {
        $em = $this->currentEm();
        $conversation = new Conversation($em->getReference(CarListing::class, $listing->getId()), $em->getReference(User::class, $buyer->getId()));
        $conversation->addMessage($em->getReference(User::class, $buyer->getId()), $firstMessage);
        $em->persist($conversation);
        $em->flush();

        return $conversation;
    }

    private function setLastMessageAt(Conversation $conversation, string $when): void
    {
        $em = $this->currentEm();
        $managed = $em->find(Conversation::class, $conversation->getId());
        $date = new \DateTimeImmutable($when);
        (new \ReflectionProperty($managed, 'lastMessageAt'))->setValue($managed, $date);
        // The buyer wrote it, so for them it is read; a date in the past keeps it that way.
        (new \ReflectionProperty($managed, 'buyerLastReadAt'))->setValue($managed, $date);
        $em->flush();
    }
}

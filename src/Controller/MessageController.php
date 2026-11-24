<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\CarListing;
use App\Entity\Conversation;
use App\Entity\Message;
use App\Entity\User;
use App\Exception\SelfMessagingNotAllowedException;
use App\Repository\CarListingRepository;
use App\Repository\ConversationRepository;
use App\Security\ConversationVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The private messages between a buyer and a seller, always about one listing. Signed-in members only
 * (access_control in security.yaml); a conversation can be opened only by its two participants (ConversationVoter).
 */
final class MessageController extends AbstractController
{
    /**
     * The inbox: the list of conversations, with the most recent one open. "/messages/{id}" opens another.
     */
    #[Route('/messages', name: 'message_index', methods: ['GET'])]
    #[Route('/messages/{id}', name: 'message_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function index(ConversationRepository $conversations, EntityManagerInterface $entityManager, ?int $id = null): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $all = $conversations->findOfMember($user);

        $opened = null;
        if (null !== $id) {
            $opened = $conversations->find($id);
            if (!$opened instanceof Conversation) {
                throw $this->createNotFoundException();
            }
            $this->denyAccessUnlessGranted(ConversationVoter::PARTICIPATE, $opened);
        } elseif ([] !== $all) {
            $opened = $all[0];
        }

        // Opening a conversation is reading it.
        if (null !== $opened) {
            $opened->markReadBy($user);
            $entityManager->flush();
        }

        return $this->render('message/index.html.twig', ['conversations' => $all, 'opened' => $opened]);
    }

    #[Route('/messages/{id}/envoyer', name: 'message_send', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function send(int $id, Request $request, ConversationRepository $conversations, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        $this->checkToken($request);
        $conversation = $conversations->find($id);
        if (!$conversation instanceof Conversation) {
            throw $this->createNotFoundException();
        }
        $this->denyAccessUnlessGranted(ConversationVoter::PARTICIPATE, $conversation);

        $error = $this->contentError($request, $translator);
        if (null === $error) {
            /** @var User $user */
            $user = $this->getUser();
            $conversation->addMessage($user, $this->content($request));
            $entityManager->flush();
        } else {
            $this->addFlash('error', $error);
        }

        return $this->redirectToRoute('message_show', ['id' => $conversation->getId()]);
    }

    /**
     * Writes to the seller of a listing: starts the conversation, or continues the one the buyer already has about it.
     */
    #[Route('/annonces/{id}/contacter', name: 'message_start', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function start(
        int $id,
        Request $request,
        CarListingRepository $listings,
        ConversationRepository $conversations,
        EntityManagerInterface $entityManager,
        TranslatorInterface $translator,
    ): Response {
        $this->checkToken($request);
        // Only a published listing can be written about: it is the only kind a visitor can see.
        $listing = $listings->findOnePublished($id);
        if (!$listing instanceof CarListing) {
            throw $this->createNotFoundException();
        }
        $backToListing = $this->redirectToRoute('listing_show', ['id' => $listing->getId(), 'slug' => $listing->getSlug()]);

        /** @var User $user */
        $user = $this->getUser();
        $error = $this->contentError($request, $translator);
        if (null !== $error) {
            $this->addFlash('error', $error);

            return $backToListing;
        }

        $conversation = $conversations->findOneAbout($listing, $user);
        if (null === $conversation) {
            try {
                $conversation = new Conversation($listing, $user);
            } catch (SelfMessagingNotAllowedException) {
                $this->addFlash('error', $translator->trans('messages.own_listing'));

                return $backToListing;
            }
            $entityManager->persist($conversation);
        }
        $conversation->addMessage($user, $this->content($request));
        $entityManager->flush();
        $this->addFlash('success', $translator->trans('messages.sent'));

        return $this->redirectToRoute('message_show', ['id' => $conversation->getId()]);
    }

    private function content(Request $request): string
    {
        return trim($request->request->getString('content'));
    }

    /**
     * The message to show when what was typed cannot be sent, or null when it can.
     */
    private function contentError(Request $request, TranslatorInterface $translator): ?string
    {
        $content = $this->content($request);
        if ('' === $content) {
            return $translator->trans('messages.blank');
        }
        if (mb_strlen($content) > Message::MAX_LENGTH) {
            return $translator->trans('messages.too_long', ['%max%' => Message::MAX_LENGTH]);
        }

        return null;
    }

    private function checkToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use App\Repository\CarListingRepository;
use App\Repository\CarOrderRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class UserController extends AbstractController
{
    #[Route('/admin/utilisateurs', name: 'admin_users', methods: ['GET'])]
    public function index(UserRepository $users): Response
    {
        $clients = array_filter(
            $users->findBy([], ['createdAt' => 'DESC']),
            static fn (User $user): bool => !\in_array('ROLE_ADMIN', $user->getRoles(), true),
        );

        return $this->render('admin/users.html.twig', ['users' => $clients]);
    }

    #[Route('/admin/utilisateurs/{id}/details', name: 'admin_user_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, UserRepository $users, CarOrderRepository $orders): Response
    {
        $user = $users->find($id);
        if (null === $user || \in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            throw $this->createNotFoundException();
        }

        return $this->render('admin/user_show.html.twig', [
            'user' => $user,
            'orders' => $orders->findForBuyer($user),
        ]);
    }

    #[Route('/admin/utilisateurs/{id}/activer', name: 'admin_user_toggle', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggle(int $id, Request $request, UserRepository $users, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $user = $users->find($id);
        if (null === $user) {
            throw $this->createNotFoundException();
        }
        if ($user->getId() === $this->getUser()->getId() || \in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            throw $this->createAccessDeniedException();
        }

        $user->setActive(!$user->isActive());
        $entityManager->flush();
        $this->addFlash('success', $user->isActive() ? 'Le compte client est activé.' : 'Le compte client est désactivé.');

        return $this->redirectToRoute('admin_users');
    }

    #[Route('/admin/utilisateurs/{id}/supprimer', name: 'admin_user_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(
        int $id,
        Request $request,
        UserRepository $users,
        CarListingRepository $listings,
        CarOrderRepository $orders,
        EntityManagerInterface $entityManager,
    ): Response {
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $user = $users->find($id);
        if (null === $user) {
            throw $this->createNotFoundException();
        }
        if ($user->getId() === $this->getUser()->getId() || \in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            throw $this->createAccessDeniedException();
        }

        if (0 < $listings->count(['owner' => $user]) || 0 < $orders->count(['buyer' => $user])) {
            $this->addFlash('error', 'Ce client a des annonces ou des commandes. Désactivez son compte pour conserver son historique.');

            return $this->redirectToRoute('admin_users');
        }

        $entityManager->remove($user);
        $entityManager->flush();
        $this->addFlash('success', 'Le compte client est supprimé.');

        return $this->redirectToRoute('admin_users');
    }
}

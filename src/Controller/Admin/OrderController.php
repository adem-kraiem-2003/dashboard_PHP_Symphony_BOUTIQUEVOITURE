<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\CarListing;
use App\Repository\CarOrderRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;

final class OrderController extends AbstractController
{
    #[Route('/admin/commandes', name: 'admin_orders', methods: ['GET'])]
    public function index(CarOrderRepository $orders): Response
    {
        return $this->render('admin/orders.html.twig', ['orders' => $orders->findAllForAdmin()]);
    }

    #[Route('/admin/commandes/{id}/details', name: 'admin_order_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, CarOrderRepository $orders): Response
    {
        $order = $orders->findOneForAdmin($id);
        if (null === $order) {
            throw $this->createNotFoundException();
        }

        return $this->render('admin/order_show.html.twig', ['order' => $order]);
    }

    #[Route('/admin/commandes/{id}/traiter', name: 'admin_order_process', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function process(int $id, Request $request, CarOrderRepository $orders, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('order-'.$id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $status = $request->request->getString('status');
        if (!\in_array($status, ['accepted', 'cancelled'], true)) {
            throw new BadRequestHttpException('Statut de commande invalide.');
        }

        $listingId = $orders->findListingId($id);
        if (null === $listingId) {
            throw $this->createNotFoundException();
        }

        $result = $entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($id, $listingId, $status): string {
            $listing = $entityManager->find(CarListing::class, $listingId, LockMode::PESSIMISTIC_WRITE);
            if (null === $listing) {
                return 'missing';
            }
            $entityManager->refresh($listing, LockMode::PESSIMISTIC_WRITE);
            $order = $entityManager->find(CarOrder::class, $id, LockMode::PESSIMISTIC_WRITE);
            if (null === $order) {
                return 'missing';
            }
            $entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);
            if ('pending' !== $order->getStatus()) {
                return 'processed';
            }
            if ('accepted' === $status && 'published' !== $listing->getStatus()) {
                return 'unavailable';
            }

            $order->setStatus($status);
            if ('accepted' === $status) {
                $listing->setStatus('sold');
            }

            return 'updated';
        });

        if ('missing' === $result) {
            throw $this->createNotFoundException();
        }
        if ('unavailable' === $result) {
            $this->addFlash('error', 'Cette voiture n’est plus disponible ; la commande n’a pas été acceptée.');
        } elseif ('processed' === $result) {
            $this->addFlash('error', 'Cette commande a déjà été traitée.');
        } else {
            $this->addFlash('success', 'La commande est traitée.');
        }

        return $this->redirectToRoute('admin_order_show', ['id' => $id]);
    }
}

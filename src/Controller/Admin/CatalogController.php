<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Brand;
use App\Entity\CarModel;
use App\Repository\BrandRepository;
use App\Support\Slug;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CatalogController extends AbstractController
{
    private const MAX_NAME_LENGTH = 80;

    #[Route('/admin/marques', name: 'admin_brands', methods: ['GET'])]
    public function index(BrandRepository $brands): Response
    {
        return $this->render('admin/brands.html.twig', ['brands' => $brands->findAllWithModels()]);
    }

    #[Route('/admin/marques/ajouter', name: 'admin_brand_create', methods: ['POST'])]
    public function createBrand(Request $request, BrandRepository $brands, EntityManagerInterface $entityManager): Response
    {
        $this->checkToken($request);
        $name = $this->name($request);

        if (null === $name) {
            $this->addFlash('error', 'Indiquez un nom ('.self::MAX_NAME_LENGTH.' caractères au maximum).');
        } elseif (null !== $brands->findOneBy(['slug' => Slug::from($name)]) || null !== $brands->findOneBy(['name' => $name])) {
            $this->addFlash('error', 'La marque '.$name.' existe déjà.');
        } else {
            $entityManager->persist(new Brand($name));
            $entityManager->flush();
            $this->addFlash('success', 'La marque '.$name.' est ajoutée.');
        }

        return $this->redirectToRoute('admin_brands');
    }

    #[Route('/admin/marques/{id}/modeles', name: 'admin_model_create', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function createModel(int $id, Request $request, BrandRepository $brands, EntityManagerInterface $entityManager): Response
    {
        $this->checkToken($request);
        $brand = $brands->find($id);
        if (null === $brand) {
            throw $this->createNotFoundException();
        }
        $name = $this->name($request);

        if (null === $name) {
            $this->addFlash('error', 'Indiquez un nom ('.self::MAX_NAME_LENGTH.' caractères au maximum).');
        } elseif (null !== $entityManager->getRepository(CarModel::class)->findOneBy(['brand' => $brand, 'slug' => Slug::from($name)])) {
            $this->addFlash('error', 'Le modèle '.$name.' existe déjà pour '.$brand->getName().'.');
        } else {
            $entityManager->persist(new CarModel($brand, $name));
            $entityManager->flush();
            $this->addFlash('success', 'Le modèle '.$name.' est ajouté à '.$brand->getName().'.');
        }

        return $this->redirectToRoute('admin_brands');
    }

    #[Route('/admin/marques/{id}/basculer', name: 'admin_brand_toggle', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggleBrand(int $id, Request $request, BrandRepository $brands, EntityManagerInterface $entityManager): Response
    {
        $this->checkToken($request);
        $brand = $brands->find($id);
        if (null === $brand) {
            throw $this->createNotFoundException();
        }

        $brand->setIsActive(!$brand->isActive());
        $entityManager->flush();
        $this->addFlash('success', $brand->isActive()
            ? 'La marque '.$brand->getName().' est de nouveau proposée.'
            : 'La marque '.$brand->getName().' n\'est plus proposée.');

        return $this->redirectToRoute('admin_brands');
    }

    #[Route('/admin/modeles/{id}/basculer', name: 'admin_model_toggle', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggleModel(int $id, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->checkToken($request);
        $model = $entityManager->getRepository(CarModel::class)->find($id);
        if (null === $model) {
            throw $this->createNotFoundException();
        }

        $model->setIsActive(!$model->isActive());
        $entityManager->flush();
        $this->addFlash('success', $model->isActive()
            ? 'Le modèle '.$model->getFullName().' est de nouveau proposé.'
            : 'Le modèle '.$model->getFullName().' n\'est plus proposé.');

        return $this->redirectToRoute('admin_brands');
    }

    private function name(Request $request): ?string
    {
        $name = trim($request->request->getString('name'));

        return '' === $name || mb_strlen($name) > self::MAX_NAME_LENGTH || '' === Slug::from($name) ? null : $name;
    }

    private function checkToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }
}

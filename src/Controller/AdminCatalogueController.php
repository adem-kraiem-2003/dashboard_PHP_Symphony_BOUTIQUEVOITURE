<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Brand;
use App\Entity\CarModel;
use App\Repository\BrandRepository;
use App\Support\Slug;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The list of brands and models offered to sellers and to the search forms (administrators only: /admin/marques
 * and /admin/modeles are under ROLE_ADMIN in config/packages/security.yaml).
 *
 * A brand or a model is never deleted: listings point to it. It is deactivated instead: it disappears from the
 * search and publish forms, and the listings that already use it stay as they are.
 */
final class AdminCatalogueController extends AbstractController
{
    private const MAX_NAME_LENGTH = 80;

    #[Route('/admin/marques', name: 'admin_brands', methods: ['GET'])]
    public function index(BrandRepository $brands): Response
    {
        return $this->render('admin/brands.html.twig', ['brands' => $brands->findAllWithModels()]);
    }

    #[Route('/admin/marques/ajouter', name: 'admin_brand_create', methods: ['POST'])]
    public function createBrand(Request $request, BrandRepository $brands, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        $this->checkToken($request);
        $name = $this->name($request);

        if (null === $name) {
            $this->addFlash('error', $translator->trans('admin_flash.name_invalid', ['%max%' => self::MAX_NAME_LENGTH]));
        } elseif (null !== $brands->findOneBy(['slug' => Slug::from($name)]) || null !== $brands->findOneBy(['name' => $name])) {
            $this->addFlash('error', $translator->trans('admin_flash.brand_exists', ['%name%' => $name]));
        } else {
            $entityManager->persist(new Brand($name));
            $entityManager->flush();
            $this->addFlash('success', $translator->trans('admin_flash.brand_created', ['%name%' => $name]));
        }

        return $this->redirectToRoute('admin_brands');
    }

    #[Route('/admin/marques/{id}/modeles', name: 'admin_model_create', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function createModel(int $id, Request $request, BrandRepository $brands, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        $this->checkToken($request);
        $brand = $brands->find($id);
        if (!$brand instanceof Brand) {
            throw $this->createNotFoundException();
        }
        $name = $this->name($request);

        if (null === $name) {
            $this->addFlash('error', $translator->trans('admin_flash.name_invalid', ['%max%' => self::MAX_NAME_LENGTH]));
        } elseif (null !== $entityManager->getRepository(CarModel::class)->findOneBy(['brand' => $brand, 'slug' => Slug::from($name)])) {
            $this->addFlash('error', $translator->trans('admin_flash.model_exists', ['%name%' => $name, '%brand%' => $brand->getName()]));
        } else {
            $entityManager->persist(new CarModel($brand, $name));
            $entityManager->flush();
            $this->addFlash('success', $translator->trans('admin_flash.model_created', ['%name%' => $name, '%brand%' => $brand->getName()]));
        }

        return $this->redirectToRoute('admin_brands');
    }

    #[Route('/admin/marques/{id}/basculer', name: 'admin_brand_toggle', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggleBrand(int $id, Request $request, BrandRepository $brands, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        $this->checkToken($request);
        $brand = $brands->find($id);
        if (!$brand instanceof Brand) {
            throw $this->createNotFoundException();
        }

        $brand->setIsActive(!$brand->isActive());
        $entityManager->flush();
        $this->addFlash('success', $translator->trans($brand->isActive() ? 'admin_flash.brand_activated' : 'admin_flash.brand_deactivated', ['%name%' => $brand->getName()]));

        return $this->redirectToRoute('admin_brands');
    }

    #[Route('/admin/modeles/{id}/basculer', name: 'admin_model_toggle', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggleModel(int $id, Request $request, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        $this->checkToken($request);
        $model = $entityManager->getRepository(CarModel::class)->find($id);
        if (!$model instanceof CarModel) {
            throw $this->createNotFoundException();
        }

        $model->setIsActive(!$model->isActive());
        $entityManager->flush();
        $this->addFlash('success', $translator->trans($model->isActive() ? 'admin_flash.model_activated' : 'admin_flash.model_deactivated', ['%name%' => $model->getFullName()]));

        return $this->redirectToRoute('admin_brands');
    }

    /**
     * The name typed in a form: trimmed, not empty, not too long, and with at least one letter or digit
     * (the slug made from it must not be empty). Null when it is not acceptable.
     */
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

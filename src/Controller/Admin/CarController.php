<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Catalog\ReferenceCatalogue;
use App\Entity\CarListing;
use App\Entity\CarModel;
use App\Entity\ListingImage;
use App\Entity\User;
use App\Repository\CarListingRepository;
use App\Repository\CarModelRepository;
use App\Repository\CarOrderRepository;
use App\Service\ListingPhotoStorage;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;

final class CarController extends AbstractController
{
    private const CARS_PER_PAGE = 10;

    #[Route('/admin', name: 'admin_cars', methods: ['GET'])]
    public function index(Request $request, CarListingRepository $listings): Response
    {
        $search = trim($request->query->getString('q'));
        $page = max(1, $request->query->getInt('page', 1));
        $cars = $listings->searchForAdmin($search, $page, self::CARS_PER_PAGE);
        $total = \count($cars);
        $pages = max(1, (int) ceil($total / self::CARS_PER_PAGE));

        if ($page > $pages) {
            $page = $pages;
            $cars = $listings->searchForAdmin($search, $page, self::CARS_PER_PAGE);
        }

        return $this->render('admin/cars.html.twig', [
            'cars' => $cars,
            'search' => $search,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
        ]);
    }

    #[Route('/admin/voitures/nouvelle', name: 'admin_car_new', methods: ['GET', 'POST'])]
    public function new(Request $request, FormFactoryInterface $formFactory, CarModelRepository $models, EntityManagerInterface $entityManager, ListingPhotoStorage $photoStorage): Response
    {
        $listing = new CarListing();
        $form = $this->carForm($formFactory, $listing, $models);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var User $admin */
            $admin = $this->getUser();
            $listing->setOwner($admin)->setStatus('published');
            if (!$this->savePhoto($form->get('photo')->getData(), $listing, $photoStorage, $form)) {
                return $this->render('admin/car_form.html.twig', ['form' => $form, 'listing' => $listing]);
            }

            $entityManager->persist($listing);
            $entityManager->flush();
            $this->addFlash('success', 'La voiture est ajoutée au catalogue.');

            return $this->redirectToRoute('admin_cars');
        }

        return $this->render('admin/car_form.html.twig', ['form' => $form, 'listing' => $listing]);
    }

    #[Route('/admin/voitures/{id}/modifier', name: 'admin_car_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(int $id, Request $request, FormFactoryInterface $formFactory, CarModelRepository $models, CarListingRepository $listings, EntityManagerInterface $entityManager, ListingPhotoStorage $photoStorage): Response
    {
        $listing = $listings->find($id);
        if (null === $listing) {
            throw $this->createNotFoundException();
        }

        $form = $this->carForm($formFactory, $listing, $models);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $oldPhotos = [];
            if (null !== $photo = $form->get('photo')->getData()) {
                foreach ($listing->getImages() as $image) {
                    $oldPhotos[] = $image->getFilename();
                    $listing->removeImage($image);
                }
                if (!$this->savePhoto($photo, $listing, $photoStorage, $form)) {
                    return $this->render('admin/car_form.html.twig', ['form' => $form, 'listing' => $listing]);
                }
            }

            $entityManager->flush();
            foreach ($oldPhotos as $oldPhoto) {
                $photoStorage->delete($oldPhoto);
            }
            $this->addFlash('success', 'Les informations de la voiture sont enregistrées.');

            return $this->redirectToRoute('admin_cars');
        }

        return $this->render('admin/car_form.html.twig', ['form' => $form, 'listing' => $listing]);
    }

    #[Route('/admin/voitures/{id}/disponibilite', name: 'admin_car_toggle', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggleAvailability(int $id, Request $request, CarOrderRepository $orders, EntityManagerInterface $entityManager): Response
    {
        $this->checkToken($request);

        // Regroupe le verrouillage, la vérification des commandes et le changement de statut.
        $result = $entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($id, $orders): string {
            $listing = $entityManager->find(CarListing::class, $id, LockMode::PESSIMISTIC_WRITE);
            if (null === $listing) {
                return 'missing';
            }
            $entityManager->refresh($listing, LockMode::PESSIMISTIC_WRITE);

            $makingAvailable = 'published' !== $listing->getStatus();
            if ($makingAvailable && $orders->hasAcceptedForListing($listing)) {
                return 'accepted_order';
            }

            $listing->setStatus($makingAvailable ? 'published' : 'sold');

            return 'changed';
        });

        if ('missing' === $result) {
            throw $this->createNotFoundException();
        }
        if ('accepted_order' === $result) {
            $this->addFlash('error', 'Une voiture associée à une commande acceptée ne peut pas redevenir disponible.');
        } else {
            $this->addFlash('success', 'La disponibilité de la voiture est modifiée.');
        }

        return $this->redirectToRoute('admin_cars');
    }

    private function carForm(FormFactoryInterface $formFactory, CarListing $listing, CarModelRepository $models): FormInterface
    {
        $years = range((int) date('Y') + 1, CarListing::MIN_YEAR);
        $builder = $formFactory->createNamedBuilder('car', FormType::class, $listing, [
            'data_class' => CarListing::class,
        ])
            ->add('carModel', EntityType::class, [
                'class' => CarModel::class,
                'query_builder' => static fn (CarModelRepository $repository) => $repository->createQueryBuilder('m')
                    ->join('m.brand', 'b')
                    ->andWhere('m.isActive = true')
                    ->andWhere('b.isActive = true')
                    ->orderBy('b.name', 'ASC')
                    ->addOrderBy('m.name', 'ASC'),
                'choice_label' => 'fullName',
                'group_by' => static fn (CarModel $model): string => $model->getBrand()->getName(),
                'label' => 'Marque et modèle',
                'placeholder' => 'Choisir un modèle',
            ])
            ->add('title', TextType::class, ['label' => 'Titre'])
            ->add('description', TextareaType::class, ['label' => 'Description'])
            ->add('price', IntegerType::class, ['label' => 'Prix (TND)', 'attr' => ['min' => 1]])
            ->add('year', ChoiceType::class, [
                'label' => 'Année',
                'choices' => array_combine($years, $years),
                'choice_translation_domain' => false,
            ])
            ->add('mileage', IntegerType::class, ['label' => 'Kilométrage', 'attr' => ['min' => 0]])
            ->add('fuelType', ChoiceType::class, [
                'label' => 'Carburant',
                'choices' => array_flip(ReferenceCatalogue::FUEL_TYPES),
            ])
            ->add('transmission', ChoiceType::class, [
                'label' => 'Boîte de vitesses',
                'choices' => array_flip(ReferenceCatalogue::TRANSMISSIONS),
            ])
            ->add('bodyType', ChoiceType::class, [
                'label' => 'Carrosserie',
                'choices' => array_flip(ReferenceCatalogue::BODY_TYPES),
            ])
            ->add('condition', ChoiceType::class, [
                'label' => 'État',
                'choices' => array_flip(ReferenceCatalogue::CONDITIONS),
            ])
            ->add('region', TextType::class, ['label' => 'Gouvernorat'])
            ->add('city', TextType::class, ['label' => 'Ville'])
            ->add('contactPhone', TelType::class, ['label' => 'Téléphone de contact'])
            ->add('photo', FileType::class, [
                'label' => 'Photo principale',
                'mapped' => false,
                'required' => false,
                'constraints' => [
                    new Assert\Image(maxSize: '5M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp']),
                ],
            ])
            ->add('save', SubmitType::class, ['label' => 'Enregistrer']);

        return $builder->getForm();
    }

    private function savePhoto(?UploadedFile $photo, CarListing $listing, ListingPhotoStorage $storage, FormInterface $form): bool
    {
        if (null === $photo) {
            return true;
        }

        $filename = $storage->store($photo);
        if (null === $filename) {
            $form->get('photo')->addError(new FormError('La photo ne peut pas être lue.'));

            return false;
        }

        $listing->addImage(new ListingImage($filename));

        return true;
    }

    private function checkToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }
}

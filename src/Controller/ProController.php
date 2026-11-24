<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\DealerProfile;
use App\Entity\User;
use App\Enum\ListingStatus;
use App\Form\DealerProfileData;
use App\Form\DealerProfileType;
use App\Repository\CarListingRepository;
use App\Repository\DealerProfileRepository;
use App\Service\ListingPhotoStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The professional space of a dealer: creating it, the dashboard, the public profile.
 * Anonymous visitors are sent to the sign-in page (access_control in security.yaml); the dashboard and the
 * profile form also need ROLE_DEALER, which a member gets by creating a professional space (User::getRoles()).
 */
final class ProController extends AbstractController
{
    #[Route('/compte/pro', name: 'account_pro', methods: ['GET'])]
    #[IsGranted('ROLE_DEALER')]
    public function dashboard(CarListingRepository $listings): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $profile = $user->getDealerProfile();
        \assert($profile instanceof DealerProfile);

        $mine = $listings->findByOwner($user);
        $counts = array_count_values(array_map(static fn ($listing): string => $listing->getStatus()->value, $mine));

        return $this->render('account/pro.html.twig', [
            'profile' => $profile,
            'stats' => [
                'active' => $counts[ListingStatus::PUBLISHED->value] ?? 0,
                'pending' => $counts[ListingStatus::PENDING->value] ?? 0,
                'views' => $listings->totalViewsOfPublishedBy($user),
            ],
            'recent' => \array_slice($mine, 0, 4),
            // What makes a public profile worth reading, and whether the dealer wrote it.
            'checklist' => [
                'description' => null !== $profile->getDescription(),
                'address' => null !== $profile->getAddress(),
                'contact' => null !== $profile->getContactEmail() || null !== $profile->getWebsite(),
            ],
        ]);
    }

    #[Route('/compte/pro/creer', name: 'account_pro_create', methods: ['GET', 'POST'])]
    public function create(
        Request $request,
        DealerProfileRepository $dealers,
        EntityManagerInterface $entityManager,
        Security $security,
        TranslatorInterface $translator,
        #[Autowire(service: 'app.dealer_logo_storage')]
        ListingPhotoStorage $logos,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        if ($user->isDealer()) {
            return $this->redirectToRoute('account_pro');
        }

        $data = new DealerProfileData();
        $data->phone = $user->getPhone();
        $form = $this->createForm(DealerProfileType::class, $data, ['submit_label' => 'dealer_form.create']);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $logo = null;
            try {
                $logo = null === $data->logo ? null : $logos->store($data->logo);
            } catch (\InvalidArgumentException) {
                $form->get('logo')->addError(new FormError($translator->trans('dealer_form.logo_unreadable', [], 'validators')));

                return $this->render('account/pro_form.html.twig', ['form' => $form, 'creating' => true]);
            }

            // The form is valid, so these fields are filled in.
            $profile = new DealerProfile($user, (string) $data->companyName, (string) $data->phone, (string) $data->city);
            $profile->setSlug($dealers->uniqueSlugFor((string) $data->companyName));
            $data->copyTo($profile);
            $profile->setLogoFilename($logo);
            try {
                $entityManager->persist($profile);
                $entityManager->flush();
            } catch (\Throwable $error) {
                // Nothing was saved: the file must not stay behind.
                if (null !== $logo) {
                    $logos->delete($logo);
                }

                throw $error;
            }

            // The member now has the role of a dealer: sign in again so that the session knows it.
            $security->login($user, 'form_login', 'main');
            $this->addFlash('success', $translator->trans('flash.pro_created'));

            return $this->redirectToRoute('account_pro');
        }

        return $this->render('account/pro_form.html.twig', ['form' => $form, 'creating' => true]);
    }

    #[Route('/compte/pro/profil', name: 'account_pro_profile', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_DEALER')]
    public function profile(
        Request $request,
        EntityManagerInterface $entityManager,
        TranslatorInterface $translator,
        #[Autowire(service: 'app.dealer_logo_storage')]
        ListingPhotoStorage $logos,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();
        $profile = $user->getDealerProfile();
        \assert($profile instanceof DealerProfile);

        $data = DealerProfileData::from($profile);
        $form = $this->createForm(DealerProfileType::class, $data, ['has_logo' => null !== $profile->getLogoFilename()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $newLogo = null;
            try {
                $newLogo = null === $data->logo ? null : $logos->store($data->logo);
            } catch (\InvalidArgumentException) {
                $form->get('logo')->addError(new FormError($translator->trans('dealer_form.logo_unreadable', [], 'validators')));

                return $this->render('account/pro_form.html.twig', ['form' => $form, 'creating' => false, 'profile' => $profile]);
            }

            $data->copyTo($profile);
            // A new logo replaces the old one; the box "remove" takes it off; otherwise it stays.
            $oldLogo = $profile->getLogoFilename();
            if (null !== $newLogo) {
                $profile->setLogoFilename($newLogo);
            } elseif ($data->removeLogo) {
                $profile->setLogoFilename(null);
            }

            try {
                $entityManager->flush();
            } catch (\Throwable $error) {
                if (null !== $newLogo) {
                    $logos->delete($newLogo);
                }

                throw $error;
            }
            // The old file goes only once the new state is saved.
            if (null !== $oldLogo && $oldLogo !== $profile->getLogoFilename()) {
                $logos->delete($oldLogo);
            }
            $this->addFlash('success', $translator->trans('flash.pro_saved'));

            return $this->redirectToRoute('account_pro');
        }

        return $this->render('account/pro_form.html.twig', ['form' => $form, 'creating' => false, 'profile' => $profile]);
    }
}

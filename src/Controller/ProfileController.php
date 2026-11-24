<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Form\ChangePasswordData;
use App\Form\ChangePasswordType;
use App\Form\DeactivateAccountData;
use App\Form\DeactivateAccountType;
use App\Form\ProfileData;
use App\Form\ProfileType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The member's profile page: personal information, password, and deactivating the account.
 * Three forms on one page, all sent to the same address; each one is recognised by its own name.
 * Anonymous visitors are sent to the sign-in page (access_control in security.yaml).
 */
final class ProfileController extends AbstractController
{
    #[Route('/compte/profil', name: 'account_profile', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
        Security $security,
        TranslatorInterface $translator,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $profile = new ProfileData();
        $profile->id = $user->getId();
        $profile->firstName = $user->getFirstName();
        $profile->lastName = $user->getLastName();
        $profile->email = $user->getEmail();
        $profile->phone = $user->getPhone();

        $profileForm = $this->createForm(ProfileType::class, $profile);
        $passwordForm = $this->createForm(ChangePasswordType::class, new ChangePasswordData());
        $deactivateForm = $this->createForm(DeactivateAccountType::class, new DeactivateAccountData());

        $profileForm->handleRequest($request);
        if ($profileForm->isSubmitted() && $profileForm->isValid()) {
            $user->setFirstName((string) $profile->firstName);
            $user->setLastName((string) $profile->lastName);
            $user->setEmail((string) $profile->email);
            $user->setPhone('' === trim((string) $profile->phone) ? null : trim((string) $profile->phone));
            $entityManager->flush();
            $this->addFlash('success', $translator->trans('flash.profile_saved'));

            return $this->redirectToRoute('account_profile');
        }

        $passwordForm->handleRequest($request);
        if ($passwordForm->isSubmitted() && $passwordForm->isValid()) {
            /** @var ChangePasswordData $data */
            $data = $passwordForm->getData();
            $user->setPassword($passwordHasher->hashPassword($user, (string) $data->newPassword));
            $entityManager->flush();
            // The session of a member whose password changed is no longer valid: sign the member in again.
            $security->login($user, 'form_login', 'main');
            $this->addFlash('success', $translator->trans('flash.password_changed'));

            return $this->redirectToRoute('account_profile');
        }

        $deactivateForm->handleRequest($request);
        if ($deactivateForm->isSubmitted() && $deactivateForm->isValid()) {
            // The last administrator must not lock everybody out of the back office by mistake.
            if (\in_array('ROLE_ADMIN', $user->getRoles(), true)) {
                $deactivateForm->addError(new FormError($translator->trans('profile.admin_cannot_deactivate', [], 'validators')));
            } else {
                $user->setIsActive(false);
                $entityManager->flush();
                $security->logout(false);
                $this->addFlash('info', $translator->trans('flash.account_deactivated'));

                return $this->redirectToRoute('app_login');
            }
        }

        return $this->render('account/profile.html.twig', [
            'profile_form' => $profileForm,
            'password_form' => $passwordForm,
            'deactivate_form' => $deactivateForm,
        ]);
    }
}

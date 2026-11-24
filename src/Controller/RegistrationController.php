<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Form\RegistrationData;
use App\Form\RegistrationType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationController extends AbstractController
{
    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $entityManager,
        Security $security,
    ): Response {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_account');
        }

        $data = new RegistrationData();
        $form = $this->createForm(RegistrationType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // The form is valid, so these fields are filled in.
            $user = new User((string) $data->email, (string) $data->firstName, (string) $data->lastName);
            $user->setPhone('' === (string) $data->phone ? null : $data->phone);
            $user->setPassword($passwordHasher->hashPassword($user, (string) $data->plainPassword));

            $entityManager->persist($user);
            $entityManager->flush();

            // The new member is signed in at once and sent to the account page.
            return $security->login($user, 'form_login', 'main') ?? $this->redirectToRoute('app_account');
        }

        return $this->render('registration/register.html.twig', ['form' => $form]);
    }
}

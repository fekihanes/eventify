<?php

namespace App\Controller;

use App\Entity\Event;
use App\Entity\User;
use App\Form\ChangePasswordType;
use App\Form\ProfileType;
use App\Repository\RegistrationRepository;
use App\Service\ImageUploadException;
use App\Service\ImageUploader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/user', name: 'app_user_')]
class UserController extends AbstractController
{
    #[Route('', name: 'dashboard', methods: ['GET'])]
    public function dashboard(RegistrationRepository $registrationRepository): Response
    {
        $user = $this->getCurrentUser();
        $registrations = $registrationRepository->findConfirmedByUser($user);
        $favorites = $registrationRepository->findFavoritesByUser($user);

        $upcomingRegistrations = [];
        $pastRegistrations = [];
        foreach ($registrations as $registration) {
            if ($registration->getEvent()?->isUpcoming()) {
                $upcomingRegistrations[] = $registration;
            } else {
                $pastRegistrations[] = $registration;
            }
        }

        $events = array_map(static fn ($registration): Event => $registration->getEvent(), $favorites);
        $flags = $registrationRepository->getFlagsForUser($user, $events);

        return $this->render('user/dashboard.html.twig', [
            'upcomingRegistrations' => $upcomingRegistrations,
            'pastRegistrations' => $pastRegistrations,
            'favoriteCount' => count($favorites),
            'flags' => $flags,
            'nextRegistration' => $upcomingRegistrations[0] ?? null,
        ]);
    }

    #[Route('/registrations', name: 'registrations', methods: ['GET'])]
    public function registrations(RegistrationRepository $registrationRepository): Response
    {
        $user = $this->getCurrentUser();
        $registrations = $registrationRepository->findConfirmedByUser($user);
        $events = array_map(static fn ($registration): Event => $registration->getEvent(), $registrations);
        $flags = $registrationRepository->getFlagsForUser($user, $events);

        return $this->render('user/registrations.html.twig', [
            'registrations' => $registrations,
            'flags' => $flags,
        ]);
    }

    #[Route('/favorites', name: 'favorites', methods: ['GET'])]
    public function favorites(RegistrationRepository $registrationRepository): Response
    {
        $user = $this->getCurrentUser();
        $favorites = $registrationRepository->findFavoritesByUser($user);
        $events = array_map(static fn ($registration): Event => $registration->getEvent(), $favorites);
        $flags = $registrationRepository->getFlagsForUser($user, $events);

        return $this->render('user/favorites.html.twig', [
            'events' => $events,
            'flags' => $flags,
        ]);
    }

    #[Route('/profile', name: 'profile', methods: ['GET', 'POST'])]
    public function profile(
        Request $request,
        EntityManagerInterface $entityManager,
        ImageUploader $imageUploader,
    ): Response {
        $user = $this->getCurrentUser();
        $form = $this->createForm(ProfileType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile|null $imageFile */
            $imageFile = $form->get('profileImage')->getData();

            if ($imageFile instanceof UploadedFile) {
                $oldImage = $user->getProfileImage();
                try {
                    $filename = $imageUploader->upload($imageFile, 'profiles');
                    $user->setProfileImage($filename);
                    $entityManager->flush();
                    $imageUploader->delete('profiles', $oldImage);
                    $this->addFlash('success', 'Your profile has been updated.');
                } catch (ImageUploadException $exception) {
                    $entityManager->flush();
                    $this->addFlash('error', 'Your information was saved, but the photo could not be uploaded: '.$exception->getMessage());
                }
            } else {
                $entityManager->flush();
                $this->addFlash('success', 'Your profile has been updated.');
            }

            return $this->redirectToRoute('app_user_profile');
        }

        $passwordForm = $this->createForm(ChangePasswordType::class, null, [
            'action' => $this->generateUrl('app_user_password'),
        ]);

        return $this->render('user/profile.html.twig', [
            'profileForm' => $form,
            'passwordForm' => $passwordForm,
        ]);
    }

    #[Route('/profile/password', name: 'password', methods: ['POST'])]
    public function changePassword(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $entityManager,
    ): Response {
        $user = $this->getCurrentUser();
        $form = $this->createForm(ChangePasswordType::class, null, [
            'action' => $this->generateUrl('app_user_password'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $currentPassword = (string) $form->get('currentPassword')->getData();

            if (!$passwordHasher->isPasswordValid($user, $currentPassword)) {
                $form->get('currentPassword')->addError(new FormError('Your current password is incorrect.'));
            } else {
                $user->setPassword($passwordHasher->hashPassword($user, (string) $form->get('newPassword')->getData()));
                $entityManager->flush();
                $this->addFlash('success', 'Your password has been changed.');

                return $this->redirectToRoute('app_user_profile');
            }
        }

        $profileForm = $this->createForm(ProfileType::class, $user);

        return $this->render('user/profile.html.twig', [
            'profileForm' => $profileForm,
            'passwordForm' => $form,
        ]);
    }

    private function getCurrentUser(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}

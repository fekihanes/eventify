<?php

namespace App\Controller\Admin;

use App\Entity\User;
use App\Repository\EventRepository;
use App\Repository\UserRepository;
use App\Service\ImageUploader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/users', name: 'app_admin_user_')]
class UserController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request, UserRepository $userRepository): Response
    {
        $search = trim((string) $request->query->get('q', ''));
        $page = max(1, $request->query->getInt('page', 1));
        $result = $userRepository->findPaginated($search !== '' ? $search : null, $page, 10);

        return $this->render('admin/users/index.html.twig', [
            'users' => $result['items'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'search' => $search,
            'pagination_route' => 'app_admin_user_index',
            'pagination_query' => $search !== '' ? ['q' => $search] : [],
        ]);
    }

    #[Route('/{id}/role', name: 'toggle_role', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggleRole(
        int $id,
        Request $request,
        UserRepository $userRepository,
        EntityManagerInterface $entityManager,
    ): Response {
        $user = $userRepository->find($id);
        if (!$user instanceof User) {
            throw $this->createNotFoundException('This user could not be found.');
        }

        if (!$this->isCsrfTokenValid('toggle-role-'.$user->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_admin_user_index');
        }

        $current = $this->getUser();
        if ($current instanceof User && $current->getId() === $user->getId()) {
            $this->addFlash('error', 'You cannot change your own role.');

            return $this->redirectToRoute('app_admin_user_index');
        }

        if ($user->isAdmin()) {
            $user->setRoles([User::ROLE_USER]);
            $this->addFlash('success', sprintf('%s is now a regular user.', $user->getFullName()));
        } else {
            $user->setRoles([User::ROLE_USER, User::ROLE_ADMIN]);
            $this->addFlash('success', sprintf('%s is now an administrator.', $user->getFullName()));
        }

        $entityManager->flush();

        return $this->redirectToRoute('app_admin_user_index');
    }

    #[Route('/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(
        int $id,
        Request $request,
        UserRepository $userRepository,
        EventRepository $eventRepository,
        EntityManagerInterface $entityManager,
        ImageUploader $imageUploader,
    ): Response {
        $user = $userRepository->find($id);
        if (!$user instanceof User) {
            throw $this->createNotFoundException('This user could not be found.');
        }

        if (!$this->isCsrfTokenValid('delete-user-'.$user->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_admin_user_index');
        }

        $current = $this->getUser();
        if ($current instanceof User && $current->getId() === $user->getId()) {
            $this->addFlash('error', 'You cannot delete your own account from the admin panel.');

            return $this->redirectToRoute('app_admin_user_index');
        }

        if ($eventRepository->countOrganizedBy($user) > 0) {
            $this->addFlash('error', 'This user organizes events. Reassign or delete those events before deleting the account.');

            return $this->redirectToRoute('app_admin_user_index');
        }

        $name = $user->getFullName();
        $profileImage = $user->getProfileImage();
        $entityManager->remove($user);
        $entityManager->flush();
        $imageUploader->delete('profiles', $profileImage);

        $this->addFlash('success', sprintf('User "%s" has been deleted.', $name));

        return $this->redirectToRoute('app_admin_user_index');
    }
}

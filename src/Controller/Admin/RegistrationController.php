<?php

namespace App\Controller\Admin;

use App\Entity\Registration;
use App\Repository\RegistrationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/registrations', name: 'app_admin_registration_')]
class RegistrationController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request, RegistrationRepository $registrationRepository): Response
    {
        $status = (string) $request->query->get('status', 'all');
        if (!in_array($status, ['all', 'confirmed', 'favorite'], true)) {
            $status = 'all';
        }

        return $this->render('admin/registrations/index.html.twig', [
            'registrations' => $registrationRepository->findFilteredForAdmin($status === 'all' ? null : $status, 200),
            'status' => $status,
            'confirmedTotal' => $registrationRepository->countConfirmed(),
        ]);
    }

    #[Route('/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(
        int $id,
        Request $request,
        RegistrationRepository $registrationRepository,
        EntityManagerInterface $entityManager,
    ): Response {
        $registration = $registrationRepository->find($id);
        if (!$registration instanceof Registration) {
            throw $this->createNotFoundException('This registration could not be found.');
        }

        if (!$this->isCsrfTokenValid('delete-registration-'.$registration->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_admin_registration_index');
        }

        $entityManager->remove($registration);
        $entityManager->flush();
        $this->addFlash('success', 'The entry has been removed.');

        return $this->redirectToRoute('app_admin_registration_index');
    }
}

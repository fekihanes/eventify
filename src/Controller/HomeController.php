<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\CategoryRepository;
use App\Repository\EventRepository;
use App\Repository\RegistrationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(
        EventRepository $eventRepository,
        CategoryRepository $categoryRepository,
        RegistrationRepository $registrationRepository,
    ): Response {
        $featured = $eventRepository->findUpcoming(3);
        $upcoming = $eventRepository->findUpcoming(8);
        $popular = $eventRepository->findPopular(4);
        $categories = $categoryRepository->findAllWithEventCount();

        $user = $this->getUser();
        $flags = $user instanceof User
            ? $registrationRepository->getFlagsForUser($user, array_merge($featured, $upcoming, $popular))
            : [];

        return $this->render('home/index.html.twig', [
            'featured' => $featured,
            'upcoming' => $upcoming,
            'popular' => $popular,
            'categories' => $categories,
            'flags' => $flags,
            'upcomingCount' => $eventRepository->countUpcoming(),
            'categoriesCount' => count($categories),
        ]);
    }
}

<?php

namespace App\Controller;

use App\Entity\Category;
use App\Entity\User;
use App\Repository\CategoryRepository;
use App\Repository\EventRepository;
use App\Repository\RegistrationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class CategoryController extends AbstractController
{
    #[Route('/categories', name: 'app_category_index', methods: ['GET'])]
    public function index(CategoryRepository $categoryRepository): Response
    {
        return $this->render('category/index.html.twig', [
            'categories' => $categoryRepository->findAllWithEventCount(),
        ]);
    }

    #[Route('/categories/{id}', name: 'app_category_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(
        int $id,
        Request $request,
        CategoryRepository $categoryRepository,
        EventRepository $eventRepository,
        RegistrationRepository $registrationRepository,
    ): Response {
        $category = $categoryRepository->find($id);
        if (!$category instanceof Category) {
            throw $this->createNotFoundException('This category could not be found.');
        }

        $time = (string) $request->query->get('time', 'upcoming');
        if (!in_array($time, ['upcoming', 'past', 'all'], true)) {
            $time = 'upcoming';
        }

        $page = max(1, $request->query->getInt('page', 1));
        $result = $eventRepository->findFiltered(
            ['category' => $category->getId(), 'time' => $time],
            $page,
            9
        );

        $user = $this->getUser();
        $flags = $user instanceof User
            ? $registrationRepository->getFlagsForUser($user, $result['items'])
            : [];

        return $this->render('category/show.html.twig', [
            'category' => $category,
            'events' => $result['items'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'time' => $time,
            'flags' => $flags,
            'pagination_route' => 'app_category_show',
            'pagination_query' => array_filter(['id' => $category->getId(), 'time' => $time]),
        ]);
    }
}

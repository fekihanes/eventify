<?php

namespace App\Controller;

use App\Entity\Event;
use App\Entity\User;
use App\Repository\CategoryRepository;
use App\Repository\EventRepository;
use App\Repository\RegistrationRepository;
use App\Service\RegistrationException;
use App\Service\RegistrationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class EventController extends AbstractController
{
    #[Route('/events', name: 'app_event_index', methods: ['GET'])]
    public function index(
        Request $request,
        EventRepository $eventRepository,
        CategoryRepository $categoryRepository,
        RegistrationRepository $registrationRepository,
    ): Response {
        $time = (string) $request->query->get('time', 'upcoming');
        if (!in_array($time, ['upcoming', 'past', 'all'], true)) {
            $time = 'upcoming';
        }

        $category = $request->query->get('category');
        $minPrice = $request->query->get('min_price');
        $maxPrice = $request->query->get('max_price');

        $filters = [
            'q' => trim((string) $request->query->get('q', '')),
            'category' => is_numeric($category) ? (int) $category : null,
            'date_from' => trim((string) $request->query->get('date_from', '')),
            'date_to' => trim((string) $request->query->get('date_to', '')),
            'min_price' => is_numeric($minPrice) ? (float) $minPrice : null,
            'max_price' => is_numeric($maxPrice) ? (float) $maxPrice : null,
            'time' => $time,
        ];

        $page = max(1, $request->query->getInt('page', 1));
        $result = $eventRepository->findFiltered($filters, $page, 12);

        $user = $this->getUser();
        $flags = $user instanceof User
            ? $registrationRepository->getFlagsForUser($user, $result['items'])
            : [];

        $query = array_filter([
            'q' => $filters['q'],
            'category' => $filters['category'],
            'date_from' => $filters['date_from'],
            'date_to' => $filters['date_to'],
            'min_price' => $minPrice !== null && $minPrice !== '' ? $minPrice : null,
            'max_price' => $maxPrice !== null && $maxPrice !== '' ? $maxPrice : null,
            'time' => $time,
        ], static fn($value): bool => $value !== null && $value !== '');

        return $this->render('event/index.html.twig', [
            'events' => $result['items'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'filters' => $filters,
            'categories' => $categoryRepository->findAllOrdered(),
            'flags' => $flags,
            'pagination_route' => 'app_event_index',
            'pagination_query' => $query,
        ]);
    }

    #[Route('/events/{id}', name: 'app_event_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(
        int $id,
        EventRepository $eventRepository,
        RegistrationRepository $registrationRepository,
    ): Response {
        $event = $eventRepository->find($id);
        if (!$event instanceof Event) {
            throw $this->createNotFoundException('This event could not be found.');
        }

        $related = array_values(array_filter(
            $eventRepository->findByCategory($event->getCategory(), 4),
            static fn(Event $candidate): bool => $candidate->getId() !== $event->getId()
        ));
        $related = array_slice($related, 0, 3);

        $user = $this->getUser();
        $registration = null;
        $flags = [];
        if ($user instanceof User) {
            $registration = $registrationRepository->findOneForUserAndEvent($user, $event);
            $flags = $registrationRepository->getFlagsForUser($user, array_merge([$event], $related));
        }

        $registered = $registration?->isRegistered() ?? false;
        $favorite = $registration?->isFavorite() ?? false;

        return $this->render('event/show.html.twig', [
            'event' => $event,
            'related' => $related,
            'flags' => $flags,
            'registered' => $registered,
            'favorite' => $favorite,
        ]);
    }

    #[Route('/events/{id}/register', name: 'app_event_register', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function register(
        int $id,
        Request $request,
        EventRepository $eventRepository,
        RegistrationService $registrationService,
    ): Response {
        $event = $eventRepository->find($id);
        if (!$event instanceof Event) {
            throw $this->createNotFoundException('This event could not be found.');
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            $this->addFlash('error', 'Please log in to register for an event.');

            return $this->redirectToRoute('app_login');
        }

        if (!$this->isCsrfTokenValid('event-register-' . $event->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_event_show', ['id' => $event->getId()]);
        }

        try {
            $registrationService->register($user, $event);
            $this->addFlash('success', sprintf('You are registered for "%s". We saved your spot!', $event->getTitle()));
        } catch (RegistrationException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_event_show', ['id' => $event->getId()]);
    }

    #[Route('/events/{id}/cancel', name: 'app_event_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(
        int $id,
        Request $request,
        EventRepository $eventRepository,
        RegistrationService $registrationService,
    ): Response {
        $event = $eventRepository->find($id);
        if (!$event instanceof Event) {
            throw $this->createNotFoundException('This event could not be found.');
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            $this->addFlash('error', 'Please log in to manage your registrations.');

            return $this->redirectToRoute('app_login');
        }

        if (!$this->isCsrfTokenValid('event-cancel-' . $event->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_event_show', ['id' => $event->getId()]);
        }

        try {
            $registrationService->cancel($user, $event);
            $this->addFlash('success', sprintf('Your registration for "%s" has been cancelled.', $event->getTitle()));
        } catch (RegistrationException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_event_show', ['id' => $event->getId()]);
    }

    #[Route('/events/{id}/favorite', name: 'app_event_favorite', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggleFavorite(
        int $id,
        Request $request,
        EventRepository $eventRepository,
        RegistrationService $registrationService,
    ): Response {
        $event = $eventRepository->find($id);
        if (!$event instanceof Event) {
            throw $this->createNotFoundException('This event could not be found.');
        }

        $user = $this->getUser();

        if (!$user instanceof User) {
            if ('XMLHttpRequest' === $request->headers->get('X-Requested-With')) {
                return new JsonResponse([
                    'error' => 'authentication_required',
                    'message' => 'Please log in to save events to your favorites.',
                    'loginUrl' => $this->generateUrl('app_login'),
                ], Response::HTTP_UNAUTHORIZED);
            }
            $this->addFlash('error', 'Please log in to save events to your favorites.');

            return $this->redirectToRoute('app_login');
        }

        $token = (string) ($request->headers->get('X-CSRF-Token') ?? $request->request->get('_token'));
        if (!$this->isCsrfTokenValid('event-favorite-' . $event->getId(), $token)) {
            if ('XMLHttpRequest' === $request->headers->get('X-Requested-With')) {
                return new JsonResponse(['error' => 'invalid_token', 'message' => 'Invalid security token. Please refresh the page.'], Response::HTTP_FORBIDDEN);
            }
            $this->addFlash('error', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_event_show', ['id' => $event->getId()]);
        }

        try {
            $favorite = $registrationService->toggleFavorite($user, $event);
            $message = $favorite ? 'Added to your favorites.' : 'Removed from your favorites.';

            if ('XMLHttpRequest' === $request->headers->get('X-Requested-With')) {
                return new JsonResponse(['favorite' => $favorite, 'message' => $message]);
            }

            $this->addFlash('success', $message);
        } catch (RegistrationException $exception) {
            if ('XMLHttpRequest' === $request->headers->get('X-Requested-With')) {
                return new JsonResponse(['error' => 'favorite_failed', 'message' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
            }
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_event_show', ['id' => $event->getId()]);
    }
}

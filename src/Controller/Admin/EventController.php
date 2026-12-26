<?php

namespace App\Controller\Admin;

use App\Entity\Event;
use App\Entity\User;
use App\Form\EventType;
use App\Repository\CategoryRepository;
use App\Repository\EventRepository;
use App\Service\ImageUploadException;
use App\Service\ImageUploader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/events', name: 'app_admin_event_')]
class EventController extends AbstractController
{
    private const MAX_IMAGES = 6;

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(
        Request $request,
        EventRepository $eventRepository,
        CategoryRepository $categoryRepository,
    ): Response {
        $time = (string) $request->query->get('time', 'all');
        if (!in_array($time, ['all', 'upcoming', 'past'], true)) {
            $time = 'all';
        }

        $category = $request->query->get('category');
        $filters = [
            'q' => trim((string) $request->query->get('q', '')),
            'category' => is_numeric($category) ? (int) $category : null,
            'time' => $time,
        ];

        $page = max(1, $request->query->getInt('page', 1));
        $result = $eventRepository->findFiltered($filters, $page, 10, false);

        $query = array_filter([
            'q' => $filters['q'],
            'category' => $filters['category'],
            'time' => $time,
        ], static fn ($value): bool => $value !== null && $value !== '');

        return $this->render('admin/events/index.html.twig', [
            'events' => $result['items'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'filters' => $filters,
            'categories' => $categoryRepository->findAllOrdered(),
            'pagination_route' => 'app_admin_event_index',
            'pagination_query' => $query,
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        ImageUploader $imageUploader,
    ): Response {
        $event = new Event();
        $form = $this->createForm(EventType::class, $event);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var list<UploadedFile> $files */
            $files = array_values(array_filter(
                $form->get('images')->getData() ?? [],
                static fn ($file): bool => $file instanceof UploadedFile
            ));

            if (count($files) > self::MAX_IMAGES) {
                $form->get('images')->addError(new FormError(sprintf('You can upload up to %d images per event.', self::MAX_IMAGES)));
            } else {
                $uploaded = [];
                try {
                    foreach ($files as $file) {
                        $uploaded[] = $imageUploader->upload($file, 'events');
                    }

                    $organizer = $this->getUser();
                    if (!$organizer instanceof User) {
                        throw $this->createAccessDeniedException();
                    }

                    $event->setImages($uploaded);
                    $event->setOrganizer($organizer);
                    $entityManager->persist($event);

                    try {
                        $entityManager->flush();
                    } catch (\Throwable $exception) {
                        foreach ($uploaded as $filename) {
                            $imageUploader->delete('events', $filename);
                        }
                        throw $exception;
                    }

                    $this->addFlash('success', sprintf('Event "%s" has been created.', $event->getTitle()));

                    return $this->redirectToRoute('app_admin_event_index');
                } catch (ImageUploadException $exception) {
                    foreach ($uploaded as $filename) {
                        $imageUploader->delete('events', $filename);
                    }
                    $form->get('images')->addError(new FormError($exception->getMessage()));
                }
            }
        }

        return $this->render('admin/events/new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(
        int $id,
        Request $request,
        EventRepository $eventRepository,
        EntityManagerInterface $entityManager,
        ImageUploader $imageUploader,
    ): Response {
        $event = $eventRepository->find($id);
        if (!$event instanceof Event) {
            throw $this->createNotFoundException('This event could not be found.');
        }

        $form = $this->createForm(EventType::class, $event);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var list<UploadedFile> $files */
            $files = array_values(array_filter(
                $form->get('images')->getData() ?? [],
                static fn ($file): bool => $file instanceof UploadedFile
            ));

            if (count($event->getImages()) + count($files) > self::MAX_IMAGES) {
                $form->get('images')->addError(new FormError(sprintf('An event can have at most %d images. Remove some images first.', self::MAX_IMAGES)));
            } else {
                $uploaded = [];
                try {
                    foreach ($files as $file) {
                        $uploaded[] = $imageUploader->upload($file, 'events');
                    }

                    foreach ($uploaded as $filename) {
                        $event->addImage($filename);
                    }

                    $entityManager->flush();
                    $this->addFlash('success', 'Event updated successfully.');

                    return $this->redirectToRoute('app_admin_event_edit', ['id' => $event->getId()]);
                } catch (ImageUploadException $exception) {
                    foreach ($uploaded as $filename) {
                        $imageUploader->delete('events', $filename);
                        $event->removeImage($filename);
                    }
                    $form->get('images')->addError(new FormError($exception->getMessage()));
                }
            }
        }

        return $this->render('admin/events/edit.html.twig', [
            'form' => $form,
            'event' => $event,
        ]);
    }

    #[Route('/{id}/images/remove', name: 'image_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function removeImage(
        int $id,
        Request $request,
        EventRepository $eventRepository,
        EntityManagerInterface $entityManager,
        ImageUploader $imageUploader,
    ): Response {
        $event = $eventRepository->find($id);
        if (!$event instanceof Event) {
            throw $this->createNotFoundException('This event could not be found.');
        }

        $image = (string) $request->request->get('image', '');
        if (!$this->isCsrfTokenValid('delete-event-image-'.$event->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');
        } elseif (!in_array($image, $event->getImages(), true)) {
            $this->addFlash('error', 'That image is not attached to this event.');
        } else {
            $event->removeImage($image);
            $entityManager->flush();
            $imageUploader->delete('events', $image);
            $this->addFlash('success', 'Image removed.');
        }

        return $this->redirectToRoute('app_admin_event_edit', ['id' => $event->getId()]);
    }

    #[Route('/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(
        int $id,
        Request $request,
        EventRepository $eventRepository,
        EntityManagerInterface $entityManager,
        ImageUploader $imageUploader,
    ): Response {
        $event = $eventRepository->find($id);
        if (!$event instanceof Event) {
            throw $this->createNotFoundException('This event could not be found.');
        }

        if (!$this->isCsrfTokenValid('delete-event-'.$event->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_admin_event_index');
        }

        $images = $event->getImages();
        $title = $event->getTitle();
        $entityManager->remove($event);
        $entityManager->flush();

        foreach ($images as $image) {
            $imageUploader->delete('events', $image);
        }

        $this->addFlash('success', sprintf('Event "%s" has been deleted.', $title));

        return $this->redirectToRoute('app_admin_event_index');
    }
}

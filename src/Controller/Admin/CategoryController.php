<?php

namespace App\Controller\Admin;

use App\Entity\Category;
use App\Form\CategoryType;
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
#[Route('/admin/categories', name: 'app_admin_category_')]
class CategoryController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(CategoryRepository $categoryRepository): Response
    {
        return $this->render('admin/categories/index.html.twig', [
            'categories' => $categoryRepository->findAllWithEventCount(),
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        ImageUploader $imageUploader,
    ): Response {
        $category = new Category();
        $form = $this->createForm(CategoryType::class, $category);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $imageFile = $form->get('image')->getData();
            $uploadedImage = null;

            try {
                if ($imageFile instanceof UploadedFile) {
                    $uploadedImage = $imageUploader->upload($imageFile, 'categories');
                    $category->setImage($uploadedImage);
                }

                $entityManager->persist($category);
                $entityManager->flush();
                $this->addFlash('success', sprintf('Category "%s" has been created.', $category->getName()));

                return $this->redirectToRoute('app_admin_category_index');
            } catch (ImageUploadException $exception) {
                $form->get('image')->addError(new FormError($exception->getMessage()));
            } catch (\Throwable $exception) {
                if ($uploadedImage !== null) {
                    $imageUploader->delete('categories', $uploadedImage);
                }
                throw $exception;
            }
        }

        return $this->render('admin/categories/new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(
        int $id,
        Request $request,
        CategoryRepository $categoryRepository,
        EntityManagerInterface $entityManager,
        ImageUploader $imageUploader,
    ): Response {
        $category = $categoryRepository->find($id);
        if (!$category instanceof Category) {
            throw $this->createNotFoundException('This category could not be found.');
        }

        $form = $this->createForm(CategoryType::class, $category);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $imageFile = $form->get('image')->getData();
            $oldImage = $category->getImage();
            $newImage = null;

            try {
                if ($imageFile instanceof UploadedFile) {
                    $newImage = $imageUploader->upload($imageFile, 'categories');
                    $category->setImage($newImage);
                }

                $entityManager->flush();

                if ($newImage !== null) {
                    $imageUploader->delete('categories', $oldImage);
                }

                $this->addFlash('success', 'Category updated successfully.');

                return $this->redirectToRoute('app_admin_category_index');
            } catch (ImageUploadException $exception) {
                $form->get('image')->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('admin/categories/edit.html.twig', [
            'form' => $form,
            'category' => $category,
        ]);
    }

    #[Route('/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(
        int $id,
        Request $request,
        CategoryRepository $categoryRepository,
        EventRepository $eventRepository,
        EntityManagerInterface $entityManager,
        ImageUploader $imageUploader,
    ): Response {
        $category = $categoryRepository->find($id);
        if (!$category instanceof Category) {
            throw $this->createNotFoundException('This category could not be found.');
        }

        if (!$this->isCsrfTokenValid('delete-category-'.$category->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid security token. Please try again.');

            return $this->redirectToRoute('app_admin_category_index');
        }

        if ($eventRepository->countByCategory($category) > 0) {
            $this->addFlash('error', 'This category still has events. Move or delete those events first.');

            return $this->redirectToRoute('app_admin_category_index');
        }

        $name = $category->getName();
        $image = $category->getImage();
        $entityManager->remove($category);
        $entityManager->flush();
        $imageUploader->delete('categories', $image);

        $this->addFlash('success', sprintf('Category "%s" has been deleted.', $name));

        return $this->redirectToRoute('app_admin_category_index');
    }
}

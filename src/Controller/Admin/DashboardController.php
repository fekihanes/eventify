<?php

namespace App\Controller\Admin;

use App\Service\StatisticsService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route('/admin', name: 'app_admin_')]
class DashboardController extends AbstractController
{
    #[Route('', name: 'dashboard', methods: ['GET'])]
    public function index(StatisticsService $statisticsService): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'data' => $statisticsService->getDashboardData(),
        ]);
    }

    #[Route('/statistics', name: 'statistics', methods: ['GET'])]
    public function statistics(StatisticsService $statisticsService): Response
    {
        return $this->render('admin/statistics.html.twig', [
            'data' => $statisticsService->getDashboardData(),
        ]);
    }
}

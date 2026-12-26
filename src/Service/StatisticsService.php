<?php

namespace App\Service;

use App\Repository\CategoryRepository;
use App\Repository\EventRepository;
use App\Repository\RegistrationRepository;
use App\Repository\UserRepository;

class StatisticsService
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly EventRepository $eventRepository,
        private readonly CategoryRepository $categoryRepository,
        private readonly RegistrationRepository $registrationRepository,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function getDashboardData(): array
    {
        $eventsPerCategory = $this->eventRepository->countPerCategory();

        return [
            'totals' => [
                'users' => $this->userRepository->countAll(),
                'events' => $this->eventRepository->countAll(),
                'categories' => $this->categoryRepository->countAll(),
                'registrations' => $this->registrationRepository->countConfirmed(),
                'upcoming_events' => $this->eventRepository->countUpcoming(),
            ],
            'upcomingEvents' => $this->eventRepository->findUpcomingForDashboard(5),
            'popularEvents' => $this->eventRepository->findPopular(5),
            'recentRegistrations' => $this->registrationRepository->findRecent(6),
            'charts' => [
                'registrationsPerMonth' => $this->registrationRepository->getRegistrationsPerMonth(12),
                'eventsPerCategory' => [
                    'labels' => array_column($eventsPerCategory, 'name'),
                    'data' => array_column($eventsPerCategory, 'count'),
                ],
                'registrationsPerCategory' => $this->registrationRepository->getRegistrationsPerCategory(),
                'popularEvents' => $this->registrationRepository->getPopularEvents(6),
            ],
        ];
    }
}

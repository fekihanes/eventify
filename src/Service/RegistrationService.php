<?php

namespace App\Service;

use App\Entity\Event;
use App\Entity\Registration;
use App\Entity\User;
use App\Repository\RegistrationRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

class RegistrationService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RegistrationRepository $registrationRepository,
    ) {
    }

    /**
     * Registers a user for an event. The event row is locked for the duration
     * of the transaction so concurrent requests cannot exceed the capacity.
     *
     * @throws RegistrationException
     */
    public function register(User $user, Event $event): Registration
    {
        $eventId = $event->getId();
        if ($eventId === null) {
            throw new RegistrationException('This event does not exist.');
        }

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $lockedEvent = $this->lockEvent($eventId);

            if ($lockedEvent->isPast()) {
                throw new RegistrationException('Registration is closed because this event has already started.');
            }

            $existing = $this->registrationRepository->findOneForUserAndEvent($user, $lockedEvent);
            if ($existing !== null && $existing->isRegistered()) {
                throw new RegistrationException('You are already registered for this event.');
            }

            $confirmed = $this->registrationRepository->countConfirmedForEvent($lockedEvent);
            if ($lockedEvent->getCapacity() === null || $confirmed >= $lockedEvent->getCapacity()) {
                throw new RegistrationException('Sorry, this event is fully booked.');
            }

            $registration = $existing ?? new Registration();
            if ($existing === null) {
                $registration->setUser($user)->setEvent($lockedEvent);
                $this->entityManager->persist($registration);
            }
            $registration->confirm();

            $this->entityManager->flush();
            $connection->commit();

            return $registration;
        } catch (RegistrationException $exception) {
            $this->rollback($connection);
            throw $exception;
        } catch (UniqueConstraintViolationException) {
            $this->rollback($connection);
            throw new RegistrationException('You are already registered for this event.');
        } catch (\Throwable $exception) {
            $this->rollback($connection);
            throw $exception;
        }
    }

    /**
     * @throws RegistrationException
     */
    public function cancel(User $user, Event $event): void
    {
        $eventId = $event->getId();
        if ($eventId === null) {
            throw new RegistrationException('This event does not exist.');
        }

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $lockedEvent = $this->lockEvent($eventId);
            $registration = $this->registrationRepository->findOneForUserAndEvent($user, $lockedEvent);

            if ($registration === null || !$registration->isRegistered()) {
                throw new RegistrationException('You are not registered for this event.');
            }

            $registration->cancelRegistration();
            if (!$registration->isFavorite()) {
                $this->entityManager->remove($registration);
            }

            $this->entityManager->flush();
            $connection->commit();
        } catch (RegistrationException $exception) {
            $this->rollback($connection);
            throw $exception;
        } catch (\Throwable $exception) {
            $this->rollback($connection);
            throw $exception;
        }
    }

    /**
     * Toggles the favorite flag while preserving an existing registration.
     */
    public function toggleFavorite(User $user, Event $event): bool
    {
        $registration = $this->registrationRepository->findOneForUserAndEvent($user, $event);

        if ($registration === null) {
            $registration = (new Registration())
                ->setUser($user)
                ->setEvent($event)
                ->setIsFavorite(true);
            $this->entityManager->persist($registration);
        } else {
            $registration->setIsFavorite(!$registration->isFavorite());
            if (!$registration->isFavorite() && !$registration->isRegistered()) {
                $this->entityManager->remove($registration);
            }
        }

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            throw new RegistrationException('Your favorites were updated elsewhere. Please refresh and try again.');
        }

        return $registration->isFavorite();
    }

    private function lockEvent(int $eventId): Event
    {
        $event = $this->entityManager
            ->createQuery('SELECT e FROM App\Entity\Event e WHERE e.id = :id')
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setParameter('id', $eventId)
            ->getOneOrNullResult();

        if (!$event instanceof Event) {
            throw new RegistrationException('This event no longer exists.');
        }

        $this->entityManager->refresh($event);

        return $event;
    }

    private function rollback(\Doctrine\DBAL\Connection $connection): void
    {
        if ($connection->isTransactionActive()) {
            $connection->rollBack();
        }
    }
}

<?php

namespace App\Entity;

use App\Repository\EventRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: EventRepository::class)]
class Event
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank(message: 'Title is required.')]
    #[Assert\Length(min: 3, max: 180)]
    private string $title = '';

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Description is required.')]
    #[Assert\Length(min: 20, minMessage: 'Description should be at least {{ limit }} characters.')]
    private string $description = '';

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $images = [];

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Assert\NotNull(message: 'Start date is required.')]
    private ?\DateTimeImmutable $startDate = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Assert\NotNull(message: 'End date is required.')]
    private ?\DateTimeImmutable $endDate = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Location is required.')]
    #[Assert\Length(max: 255)]
    private string $location = '';

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, options: ['default' => '0.00'])]
    #[Assert\NotNull(message: 'Price is required.')]
    #[Assert\Range(min: 0, max: 999999, notInRangeMessage: 'Price must be between {{ min }} and {{ max }}.')]
    private string $price = '0.00';

    #[ORM\Column]
    #[Assert\NotNull(message: 'Capacity is required.')]
    #[Assert\Range(min: 1, max: 100000, notInRangeMessage: 'Capacity must be between {{ min }} and {{ max }}.')]
    private ?int $capacity = null;

    #[ORM\ManyToOne(inversedBy: 'events')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'Category is required.')]
    private ?Category $category = null;

    #[ORM\ManyToOne(inversedBy: 'organizedEvents')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?User $organizer = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, Registration> */
    #[ORM\OneToMany(targetEntity: Registration::class, mappedBy: 'event', cascade: ['remove'], orphanRemoval: true)]
    private Collection $registrations;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->registrations = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = trim($title);

        return $this;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = trim($description);

        return $this;
    }

    /** @return list<string> */
    public function getImages(): array
    {
        return array_values($this->images);
    }

    /** @param list<string> $images */
    public function setImages(array $images): static
    {
        $this->images = array_values($images);

        return $this;
    }

    public function addImage(string $filename): static
    {
        if (!in_array($filename, $this->images, true)) {
            $this->images[] = $filename;
        }

        return $this;
    }

    public function removeImage(string $filename): static
    {
        $this->images = array_values(array_filter($this->images, static fn (string $image): bool => $image !== $filename));

        return $this;
    }

    public function getPrimaryImage(): ?string
    {
        return $this->images[0] ?? null;
    }

    public function getStartDate(): ?\DateTimeImmutable
    {
        return $this->startDate;
    }

    public function setStartDate(?\DateTimeImmutable $startDate): static
    {
        $this->startDate = $startDate;

        return $this;
    }

    public function getEndDate(): ?\DateTimeImmutable
    {
        return $this->endDate;
    }

    public function setEndDate(?\DateTimeImmutable $endDate): static
    {
        $this->endDate = $endDate;

        return $this;
    }

    public function getLocation(): string
    {
        return $this->location;
    }

    public function setLocation(string $location): static
    {
        $this->location = trim($location);

        return $this;
    }

    public function getPrice(): string
    {
        return $this->price;
    }

    public function setPrice(float|int|string|null $price): static
    {
        $this->price = number_format((float) ($price ?? 0), 2, '.', '');

        return $this;
    }

    public function isFree(): bool
    {
        return (float) $this->price <= 0.0;
    }

    public function getCapacity(): ?int
    {
        return $this->capacity;
    }

    public function setCapacity(?int $capacity): static
    {
        $this->capacity = $capacity;

        return $this;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(?Category $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getOrganizer(): ?User
    {
        return $this->organizer;
    }

    public function setOrganizer(?User $organizer): static
    {
        $this->organizer = $organizer;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @return Collection<int, Registration> */
    public function getRegistrations(): Collection
    {
        return $this->registrations;
    }

    public function getConfirmedRegistrationsCount(): int
    {
        $count = 0;
        foreach ($this->registrations as $registration) {
            if ($registration->isRegistered()) {
                ++$count;
            }
        }

        return $count;
    }

    public function getAvailablePlaces(): int
    {
        return max(0, ($this->capacity ?? 0) - $this->getConfirmedRegistrationsCount());
    }

    public function isFullyBooked(): bool
    {
        return $this->getAvailablePlaces() <= 0;
    }

    public function getAvailabilityLevel(): string
    {
        $available = $this->getAvailablePlaces();
        $capacity = max(1, $this->capacity ?? 1);

        if ($available <= 0) {
            return 'full';
        }

        return ($available / $capacity) <= 0.2 ? 'low' : 'high';
    }

    public function getAvailabilityLabel(): string
    {
        $available = $this->getAvailablePlaces();

        if ($available <= 0) {
            return 'Fully booked';
        }

        return $available.' '.($available === 1 ? 'place' : 'places').' remaining';
    }

    public function isPast(): bool
    {
        return $this->startDate !== null && $this->startDate <= new \DateTimeImmutable();
    }

    public function hasEnded(): bool
    {
        return $this->endDate !== null && $this->endDate < new \DateTimeImmutable();
    }

    public function isUpcoming(): bool
    {
        return $this->startDate !== null && $this->startDate > new \DateTimeImmutable();
    }

    #[Assert\Callback]
    public function validateDates(ExecutionContextInterface $context): void
    {
        if ($this->startDate !== null && $this->endDate !== null && $this->endDate <= $this->startDate) {
            $context->buildViolation('End date must be after the start date.')
                ->atPath('endDate')
                ->addViolation();
        }
    }
}

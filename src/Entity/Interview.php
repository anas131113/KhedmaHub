<?php

namespace App\Entity;

use App\Repository\InterviewRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: InterviewRepository::class)]
class Interview
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['interview:read'])]
    private ?int $id = null;

    #[ORM\Column]
    #[Groups(['interview:read', 'interview:write'])]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $scheduledAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['interview:read', 'interview:write'])]
    #[Assert\Length(max: 255)]
    private ?string $location = null;

    #[ORM\Column(length: 255)]
    #[Groups(['interview:read', 'interview:write'])]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private ?string $status = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['interview:read', 'interview:write'])]
    private ?string $notes = null;

    #[ORM\ManyToOne(inversedBy: 'interviews')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['interview:write'])]
    #[SerializedName('applicationId')]
    #[Assert\NotNull]
    private ?Application $application = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getScheduledAt(): ?\DateTimeImmutable
    {
        return $this->scheduledAt;
    }

    public function setScheduledAt(\DateTimeImmutable $scheduledAt): static
    {
        $this->scheduledAt = $scheduledAt;

        return $this;
    }

    public function getLocation(): ?string
    {
        return $this->location;
    }

    public function setLocation(?string $location): static
    {
        $this->location = $location;

        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    public function getApplication(): ?Application
    {
        return $this->application;
    }

    public function setApplication(?Application $application): static
    {
        $this->application = $application;

        return $this;
    }

    #[Groups(['interview:read'])]
    public function getApplicationId(): ?int
    {
        return $this->application?->getId();
    }

    #[Groups(['interview:read'])]
    public function getCandidateName(): ?string
    {
        return $this->application?->getCandidateName();
    }

    #[Groups(['interview:read'])]
    public function getJobOfferTitle(): ?string
    {
        return $this->application?->getJobOfferTitle();
    }
}

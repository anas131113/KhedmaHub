<?php

namespace App\Entity;

use App\Repository\SavedOfferRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: SavedOfferRepository::class)]
class SavedOffer
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['saved_offer:read'])]
    private ?int $id = null;

    #[ORM\Column]
    #[Groups(['saved_offer:read', 'saved_offer:write'])]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $savedAt = null;

    #[ORM\ManyToOne(inversedBy: 'savedOffers')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['saved_offer:write'])]
    #[SerializedName('candidateId')]
    #[Assert\NotNull]
    private ?CandidateProfile $candidate = null;

    #[ORM\ManyToOne(inversedBy: 'savedOffers')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['saved_offer:write', 'saved_offer:save'])]
    #[SerializedName('jobOfferId')]
    #[Assert\NotNull]
    private ?JobOffer $jobOffer = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSavedAt(): ?\DateTimeImmutable
    {
        return $this->savedAt;
    }

    public function setSavedAt(\DateTimeImmutable $savedAt): static
    {
        $this->savedAt = $savedAt;

        return $this;
    }

    public function getCandidate(): ?CandidateProfile
    {
        return $this->candidate;
    }

    public function setCandidate(?CandidateProfile $candidate): static
    {
        $this->candidate = $candidate;

        return $this;
    }

    public function getJobOffer(): ?JobOffer
    {
        return $this->jobOffer;
    }

    public function setJobOffer(?JobOffer $jobOffer): static
    {
        $this->jobOffer = $jobOffer;

        return $this;
    }

    #[Groups(['saved_offer:read'])]
    public function getCandidateId(): ?int
    {
        return $this->candidate?->getId();
    }

    #[Groups(['saved_offer:read'])]
    public function getCandidateName(): ?string
    {
        return $this->candidate?->getFullName();
    }

    #[Groups(['saved_offer:read'])]
    public function getJobOfferId(): ?int
    {
        return $this->jobOffer?->getId();
    }

    #[Groups(['saved_offer:read'])]
    public function getJobOfferTitle(): ?string
    {
        return $this->jobOffer?->getTitle();
    }
}

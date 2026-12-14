<?php

namespace App\Entity;

use App\Repository\ApplicationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ApplicationRepository::class)]
class Application
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['application:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Groups(['application:read', 'application:write'])]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private ?string $status = null;

    #[ORM\Column]
    #[Groups(['application:read', 'application:write'])]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $appliedAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['application:read', 'application:write'])]
    #[Assert\Length(max: 255)]
    private ?string $cvPath = null;

    #[ORM\ManyToOne(inversedBy: 'applications')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['application:write'])]
    #[SerializedName('candidateId')]
    #[Assert\NotNull]
    private ?CandidateProfile $candidate = null;

    #[ORM\ManyToOne(inversedBy: 'applications')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['application:write'])]
    #[SerializedName('jobOfferId')]
    #[Assert\NotNull]
    private ?JobOffer $jobOffer = null;

    /**
     * @var Collection<int, Interview>
     */
    #[ORM\OneToMany(targetEntity: Interview::class, mappedBy: 'application')]
    private Collection $interviews;

    public function __construct()
    {
        $this->interviews = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getAppliedAt(): ?\DateTimeImmutable
    {
        return $this->appliedAt;
    }

    public function setAppliedAt(\DateTimeImmutable $appliedAt): static
    {
        $this->appliedAt = $appliedAt;

        return $this;
    }

    public function getCvPath(): ?string
    {
        return $this->cvPath;
    }

    public function setCvPath(?string $cvPath): static
    {
        $this->cvPath = $cvPath;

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

    /**
     * @return Collection<int, Interview>
     */
    public function getInterviews(): Collection
    {
        return $this->interviews;
    }

    public function addInterview(Interview $interview): static
    {
        if (!$this->interviews->contains($interview)) {
            $this->interviews->add($interview);
            $interview->setApplication($this);
        }

        return $this;
    }

    public function removeInterview(Interview $interview): static
    {
        if ($this->interviews->removeElement($interview)) {
            // set the owning side to null (unless already changed)
            if ($interview->getApplication() === $this) {
                $interview->setApplication(null);
            }
        }

        return $this;
    }

    #[Groups(['application:read'])]
    public function getCandidateId(): ?int
    {
        return $this->candidate?->getId();
    }

    #[Groups(['application:read'])]
    public function getCandidateName(): ?string
    {
        return $this->candidate?->getFullName();
    }

    #[Groups(['application:read'])]
    public function getJobOfferId(): ?int
    {
        return $this->jobOffer?->getId();
    }

    #[Groups(['application:read'])]
    public function getJobOfferTitle(): ?string
    {
        return $this->jobOffer?->getTitle();
    }
}

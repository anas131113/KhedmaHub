<?php

namespace App\Entity;

use App\Repository\CandidateProfileRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CandidateProfileRepository::class)]
class CandidateProfile
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['candidate_profile:read'])]
    private ?int $id = null;

    /** Server-generated file name in the CV upload directory; never exposed in the API. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $cvPath = null;

    /** Server-generated file name in the photo upload directory; never exposed in the API. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $photoPath = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['candidate_profile:read', 'candidate_profile:edit'])]
    #[Assert\Length(max: 2000)]
    private ?string $bio = null;

    #[ORM\Column(length: 30, nullable: true)]
    #[Groups(['candidate_profile:read', 'candidate_profile:edit'])]
    #[Assert\Regex(pattern: '/^\+?[0-9][0-9 .()\-]{5,24}$/', message: 'This is not a valid phone number.')]
    private ?string $phone = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['candidate_profile:read', 'candidate_profile:edit'])]
    #[Assert\Length(max: 255)]
    private ?string $location = null;

    #[ORM\OneToOne(inversedBy: 'candidateProfile', cascade: ['persist', 'remove'])]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $user = null;

    /**
     * @var Collection<int, Application>
     */
    #[ORM\OneToMany(targetEntity: Application::class, mappedBy: 'candidate')]
    private Collection $applications;

    /**
     * @var Collection<int, SavedOffer>
     */
    #[ORM\OneToMany(targetEntity: SavedOffer::class, mappedBy: 'candidate')]
    private Collection $savedOffers;

    /**
     * @var Collection<int, Conversation>
     */
    #[ORM\OneToMany(targetEntity: Conversation::class, mappedBy: 'candidate')]
    private Collection $conversations;

    public function __construct()
    {
        $this->applications = new ArrayCollection();
        $this->savedOffers = new ArrayCollection();
        $this->conversations = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    #[Groups(['candidate_profile:read'])]
    public function getFirstName(): ?string
    {
        return $this->user?->getFirstName();
    }

    #[Groups(['candidate_profile:read'])]
    public function getLastName(): ?string
    {
        return $this->user?->getLastName();
    }

    #[Groups(['candidate_profile:read'])]
    #[SerializedName('hasPhoto')]
    public function hasPhoto(): bool
    {
        return null !== $this->photoPath;
    }

    #[Groups(['candidate_profile:read'])]
    #[SerializedName('hasCv')]
    public function hasCv(): bool
    {
        return null !== $this->cvPath;
    }

    public function getPhotoPath(): ?string
    {
        return $this->photoPath;
    }

    public function setPhotoPath(?string $photoPath): static
    {
        $this->photoPath = $photoPath;

        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): static
    {
        $this->phone = $phone;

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

    public function getBio(): ?string
    {
        return $this->bio;
    }

    public function setBio(?string $bio): static
    {
        $this->bio = $bio;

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

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }

    /**
     * @return Collection<int, Application>
     */
    public function getApplications(): Collection
    {
        return $this->applications;
    }

    public function addApplication(Application $application): static
    {
        if (!$this->applications->contains($application)) {
            $this->applications->add($application);
            $application->setCandidate($this);
        }

        return $this;
    }

    public function removeApplication(Application $application): static
    {
        if ($this->applications->removeElement($application)) {
            // set the owning side to null (unless already changed)
            if ($application->getCandidate() === $this) {
                $application->setCandidate(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, SavedOffer>
     */
    public function getSavedOffers(): Collection
    {
        return $this->savedOffers;
    }

    public function addSavedOffer(SavedOffer $savedOffer): static
    {
        if (!$this->savedOffers->contains($savedOffer)) {
            $this->savedOffers->add($savedOffer);
            $savedOffer->setCandidate($this);
        }

        return $this;
    }

    public function removeSavedOffer(SavedOffer $savedOffer): static
    {
        if ($this->savedOffers->removeElement($savedOffer)) {
            // set the owning side to null (unless already changed)
            if ($savedOffer->getCandidate() === $this) {
                $savedOffer->setCandidate(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Conversation>
     */
    public function getConversations(): Collection
    {
        return $this->conversations;
    }

    public function addConversation(Conversation $conversation): static
    {
        if (!$this->conversations->contains($conversation)) {
            $this->conversations->add($conversation);
            $conversation->setCandidate($this);
        }

        return $this;
    }

    public function removeConversation(Conversation $conversation): static
    {
        if ($this->conversations->removeElement($conversation)) {
            // set the owning side to null (unless already changed)
            if ($conversation->getCandidate() === $this) {
                $conversation->setCandidate(null);
            }
        }

        return $this;
    }

    public function getFullName(): ?string
    {
        return $this->user?->getFullName();
    }
}

<?php

namespace App\Entity;

use App\Repository\JobOfferRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: JobOfferRepository::class)]
class JobOffer
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['job_offer:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Groups(['job_offer:read', 'job_offer:write'])]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private ?string $title = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Groups(['job_offer:read', 'job_offer:write'])]
    #[Assert\NotBlank]
    private ?string $description = null;

    #[ORM\Column(length: 255)]
    #[Groups(['job_offer:read', 'job_offer:write'])]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private ?string $location = null;

    #[ORM\Column(length: 255)]
    #[Groups(['job_offer:read', 'job_offer:write'])]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private ?string $contractType = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['job_offer:read', 'job_offer:write'])]
    #[Assert\Length(max: 255)]
    private ?string $salary = null;

    #[ORM\Column(length: 255)]
    #[Groups(['job_offer:read'])]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private ?string $status = null;

    #[ORM\Column]
    #[Groups(['job_offer:read'])]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\ManyToOne(inversedBy: 'jobOffers')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?CompanyProfile $company = null;

    #[ORM\ManyToOne(inversedBy: 'jobOffers')]
    #[Groups(['job_offer:write'])]
    #[SerializedName('categoryId')]
    private ?Category $category = null;

    /**
     * @var Collection<int, Skill>
     */
    #[ORM\ManyToMany(targetEntity: Skill::class, inversedBy: 'jobOffers')]
    #[Groups(['job_offer:write'])]
    #[SerializedName('skillIds')]
    private Collection $skills;

    /**
     * @var Collection<int, Application>
     */
    #[ORM\OneToMany(targetEntity: Application::class, mappedBy: 'jobOffer')]
    private Collection $applications;

    /**
     * @var Collection<int, SavedOffer>
     */
    #[ORM\OneToMany(targetEntity: SavedOffer::class, mappedBy: 'jobOffer')]
    private Collection $savedOffers;

    public function __construct()
    {
        $this->skills = new ArrayCollection();
        $this->applications = new ArrayCollection();
        $this->savedOffers = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getLocation(): ?string
    {
        return $this->location;
    }

    public function setLocation(string $location): static
    {
        $this->location = $location;

        return $this;
    }

    public function getContractType(): ?string
    {
        return $this->contractType;
    }

    public function setContractType(string $contractType): static
    {
        $this->contractType = $contractType;

        return $this;
    }

    public function getSalary(): ?string
    {
        return $this->salary;
    }

    public function setSalary(?string $salary): static
    {
        $this->salary = $salary;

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

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getCompany(): ?CompanyProfile
    {
        return $this->company;
    }

    public function setCompany(?CompanyProfile $company): static
    {
        $this->company = $company;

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

    /**
     * @return Collection<int, Skill>
     */
    public function getSkills(): Collection
    {
        return $this->skills;
    }

    public function addSkill(Skill $skill): static
    {
        if (!$this->skills->contains($skill)) {
            $this->skills->add($skill);
        }

        return $this;
    }

    public function removeSkill(Skill $skill): static
    {
        $this->skills->removeElement($skill);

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
            $application->setJobOffer($this);
        }

        return $this;
    }

    public function removeApplication(Application $application): static
    {
        if ($this->applications->removeElement($application)) {
            // set the owning side to null (unless already changed)
            if ($application->getJobOffer() === $this) {
                $application->setJobOffer(null);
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
            $savedOffer->setJobOffer($this);
        }

        return $this;
    }

    public function removeSavedOffer(SavedOffer $savedOffer): static
    {
        if ($this->savedOffers->removeElement($savedOffer)) {
            // set the owning side to null (unless already changed)
            if ($savedOffer->getJobOffer() === $this) {
                $savedOffer->setJobOffer(null);
            }
        }

        return $this;
    }

    #[Groups(['job_offer:read'])]
    public function getCompanyId(): ?int
    {
        return $this->company?->getId();
    }

    #[Groups(['job_offer:read'])]
    public function getCompanyName(): ?string
    {
        return $this->company?->getCompanyName();
    }

    #[Groups(['job_offer:read'])]
    public function getCategoryId(): ?int
    {
        return $this->category?->getId();
    }

    #[Groups(['job_offer:read'])]
    public function getCategoryName(): ?string
    {
        return $this->category?->getName();
    }

    /**
     * @return list<int>
     */
    #[Groups(['job_offer:read'])]
    public function getSkillIds(): array
    {
        return $this->skills->map(fn (Skill $skill) => $skill->getId())->getValues();
    }

    /**
     * @return list<string>
     */
    #[Groups(['job_offer:read'])]
    public function getSkillNames(): array
    {
        return $this->skills->map(fn (Skill $skill) => $skill->getName())->getValues();
    }
}

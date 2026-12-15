<?php

namespace App\Entity;

use App\Repository\ConversationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ConversationRepository::class)]
class Conversation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['conversation:read'])]
    private ?int $id = null;

    #[ORM\Column]
    #[Groups(['conversation:read', 'conversation:write'])]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\ManyToOne(inversedBy: 'conversations')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['conversation:write', 'conversation:start'])]
    #[SerializedName('candidateId')]
    #[Assert\NotNull]
    private ?CandidateProfile $candidate = null;

    #[ORM\ManyToOne(inversedBy: 'conversations')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['conversation:write'])]
    #[SerializedName('companyId')]
    #[Assert\NotNull]
    private ?CompanyProfile $company = null;

    /**
     * @var Collection<int, Message>
     */
    #[ORM\OneToMany(targetEntity: Message::class, mappedBy: 'conversation')]
    private Collection $messages;

    public function __construct()
    {
        $this->messages = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getCandidate(): ?CandidateProfile
    {
        return $this->candidate;
    }

    public function setCandidate(?CandidateProfile $candidate): static
    {
        $this->candidate = $candidate;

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

    /**
     * @return Collection<int, Message>
     */
    public function getMessages(): Collection
    {
        return $this->messages;
    }

    public function addMessage(Message $message): static
    {
        if (!$this->messages->contains($message)) {
            $this->messages->add($message);
            $message->setConversation($this);
        }

        return $this;
    }

    public function removeMessage(Message $message): static
    {
        if ($this->messages->removeElement($message)) {
            // set the owning side to null (unless already changed)
            if ($message->getConversation() === $this) {
                $message->setConversation(null);
            }
        }

        return $this;
    }

    #[Groups(['conversation:read'])]
    public function getCandidateId(): ?int
    {
        return $this->candidate?->getId();
    }

    #[Groups(['conversation:read'])]
    public function getCandidateName(): ?string
    {
        return $this->candidate?->getFullName();
    }

    #[Groups(['conversation:read'])]
    public function getCompanyId(): ?int
    {
        return $this->company?->getId();
    }

    #[Groups(['conversation:read'])]
    public function getCompanyName(): ?string
    {
        return $this->company?->getCompanyName();
    }

    public function hasParticipant(User $user): bool
    {
        return (null !== $this->candidate && $this->candidate === $user->getCandidateProfile())
            || (null !== $this->company && $this->company === $user->getCompanyProfile());
    }
}

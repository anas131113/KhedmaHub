<?php

namespace App\Controller\Api;

use App\Entity\JobOffer;
use App\Entity\SavedOffer;
use App\Entity\User;
use App\Repository\SavedOfferRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/saved-offers', name: 'api_saved_offer_', requirements: ['id' => '\d+'])]
final class SavedOfferController extends AbstractApiController
{
    private const READ = ['groups' => ['saved_offer:read']];
    private const WRITE = ['saved_offer:write'];
    private const SAVE = ['saved_offer:save'];

    #[Route('', name: 'index', methods: ['GET'])]
    #[IsGranted(new Expression('is_granted("ROLE_ADMIN") or is_granted("ROLE_CLIENT")'))]
    public function index(SavedOfferRepository $savedOfferRepository, #[CurrentUser] User $user): JsonResponse
    {
        // Admins see everything, candidates only their own.
        if ($this->isGranted('ROLE_ADMIN')) {
            $savedOffers = $savedOfferRepository->findAll();
        } else {
            $candidate = $user->getCandidateProfile();
            $savedOffers = $candidate ? $savedOfferRepository->findBy(['candidate' => $candidate]) : [];
        }

        return $this->json($savedOffers, context: self::READ);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    #[IsGranted(new Expression('is_granted("ROLE_ADMIN") or is_granted("ROLE_CLIENT")'))]
    public function show(SavedOffer $savedOffer, #[CurrentUser] User $user): JsonResponse
    {
        if (!$this->isGranted('ROLE_ADMIN') && $savedOffer->getCandidate() !== $user->getCandidateProfile()) {
            throw $this->createAccessDeniedException();
        }

        return $this->json($savedOffer, context: self::READ);
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted(new Expression('is_granted("ROLE_ADMIN") or is_granted("ROLE_CLIENT")'))]
    public function create(
        Request $request,
        #[CurrentUser] User $user,
        SavedOfferRepository $savedOfferRepository,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        $savedOffer = new SavedOffer();
        $savedOffer->setSavedAt(new \DateTimeImmutable());

        if ($this->isGranted('ROLE_ADMIN')) {
            $this->hydrate($request, $savedOffer, self::WRITE);
        } else {
            // The candidate is always the logged-in user, never taken from the body.
            $candidate = $user->getCandidateProfile()
                ?? throw $this->createAccessDeniedException('This account has no candidate profile.');
            $savedOffer->setCandidate($candidate);
            $this->hydrate($request, $savedOffer, self::SAVE);

            $jobOffer = $savedOffer->getJobOffer();
            if (JobOffer::STATUS_APPROVED !== $jobOffer->getStatus()) {
                throw new ConflictHttpException('This job offer is not available.');
            }
            if ($savedOfferRepository->findOneBy(['candidate' => $candidate, 'jobOffer' => $jobOffer])) {
                throw new ConflictHttpException('You already saved this offer.');
            }
        }

        $entityManager->persist($savedOffer);
        $entityManager->flush();

        return $this->json($savedOffer, Response::HTTP_CREATED, context: self::READ);
    }

    #[Route('/{id}', name: 'update', methods: ['PUT', 'PATCH'])]
    #[IsGranted('ROLE_ADMIN')]
    public function update(Request $request, SavedOffer $savedOffer, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->hydrate($request, $savedOffer, self::WRITE);
        $entityManager->flush();

        return $this->json($savedOffer, context: self::READ);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    #[IsGranted(new Expression('is_granted("ROLE_ADMIN") or is_granted("ROLE_CLIENT")'))]
    public function delete(SavedOffer $savedOffer, #[CurrentUser] User $user, EntityManagerInterface $entityManager): JsonResponse
    {
        if (!$this->isGranted('ROLE_ADMIN') && $savedOffer->getCandidate() !== $user->getCandidateProfile()) {
            throw $this->createAccessDeniedException();
        }

        $entityManager->remove($savedOffer);
        $entityManager->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}

<?php

namespace App\Controller\Api;

use App\Entity\Application;
use App\Entity\CompanyProfile;
use App\Entity\JobOffer;
use App\Entity\Notification;
use App\Entity\User;
use App\Repository\ApplicationRepository;
use App\Repository\JobOfferRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/job-offers', name: 'api_job_offer_', requirements: ['id' => '\d+'])]
final class JobOfferController extends AbstractApiController
{
    private const READ = ['groups' => ['job_offer:read']];
    private const WRITE = ['job_offer:write'];

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(JobOfferRepository $jobOfferRepository): JsonResponse
    {
        return $this->json($jobOfferRepository->findAll(), context: self::READ);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(JobOffer $jobOffer): JsonResponse
    {
        return $this->json($jobOffer, context: self::READ);
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted('ROLE_ENTERPRISE')]
    public function create(Request $request, EntityManagerInterface $entityManager): JsonResponse
    {
        // Company, status and creation date are never taken from the client:
        // otherwise a company could post as another one, or approve its own offer.
        $jobOffer = new JobOffer();
        $jobOffer->setCompany($this->getCompany());
        $jobOffer->setStatus('pending');
        $jobOffer->setCreatedAt(new \DateTimeImmutable());

        $this->hydrate($request, $jobOffer, self::WRITE);
        $entityManager->persist($jobOffer);
        $entityManager->flush();

        return $this->json($jobOffer, Response::HTTP_CREATED, context: self::READ);
    }

    #[Route('/{id}', name: 'update', methods: ['PUT', 'PATCH'])]
    #[IsGranted('ROLE_ENTERPRISE')]
    public function update(Request $request, JobOffer $jobOffer, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->denyUnlessOwner($jobOffer);

        $this->hydrate($request, $jobOffer, self::WRITE);
        $entityManager->flush();

        return $this->json($jobOffer, context: self::READ);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    #[IsGranted('ROLE_ENTERPRISE')]
    public function delete(JobOffer $jobOffer, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->denyUnlessOwner($jobOffer);

        $entityManager->remove($jobOffer);
        $entityManager->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/{id}/apply', name: 'apply', methods: ['POST'])]
    #[IsGranted('ROLE_CLIENT')]
    public function apply(
        JobOffer $jobOffer,
        #[CurrentUser] User $user,
        EntityManagerInterface $entityManager,
        ApplicationRepository $applicationRepository,
    ): JsonResponse {
        $candidateProfile = $user->getCandidateProfile();

        if (!$candidateProfile) {
            return $this->error('You need a candidate profile to apply.', Response::HTTP_BAD_REQUEST);
        }

        $existing = $applicationRepository->findOneBy([
            'candidate' => $candidateProfile,
            'jobOffer' => $jobOffer,
        ]);

        if ($existing) {
            return $this->error('You already applied to this offer.', Response::HTTP_CONFLICT);
        }

        $application = new Application();
        $application->setCandidate($candidateProfile);
        $application->setJobOffer($jobOffer);
        $application->setStatus('pending');
        $application->setAppliedAt(new \DateTimeImmutable());
        $entityManager->persist($application);

        $this->notifyCompany($jobOffer, sprintf(
            '%s %s applied to your offer "%s".',
            $user->getFirstName(),
            $user->getLastName(),
            $jobOffer->getTitle()
        ), $entityManager);

        $entityManager->flush();

        return $this->json([
            'message' => 'Application submitted!',
            'application' => $application,
        ], Response::HTTP_CREATED, context: ['groups' => ['application:read']]);
    }

    #[Route('/{id}/approve', name: 'approve', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function approve(JobOffer $jobOffer, EntityManagerInterface $entityManager): JsonResponse
    {
        $jobOffer->setStatus('approved');
        $this->notifyCompany($jobOffer, sprintf('Your job offer "%s" was approved.', $jobOffer->getTitle()), $entityManager);
        $entityManager->flush();

        return $this->json(['message' => 'Job offer approved.', 'jobOffer' => $jobOffer], context: self::READ);
    }

    #[Route('/{id}/reject', name: 'reject', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function reject(JobOffer $jobOffer, EntityManagerInterface $entityManager): JsonResponse
    {
        $jobOffer->setStatus('rejected');
        $this->notifyCompany($jobOffer, sprintf('Your job offer "%s" was rejected.', $jobOffer->getTitle()), $entityManager);
        $entityManager->flush();

        return $this->json(['message' => 'Job offer rejected.', 'jobOffer' => $jobOffer], context: self::READ);
    }

    private function getCompany(): CompanyProfile
    {
        $user = $this->getUser();

        return ($user instanceof User ? $user->getCompanyProfile() : null)
            ?? throw $this->createAccessDeniedException('This account has no company profile.');
    }

    private function denyUnlessOwner(JobOffer $jobOffer): void
    {
        if ($jobOffer->getCompany() !== $this->getCompany()) {
            throw $this->createAccessDeniedException('This job offer belongs to another company.');
        }
    }

    private function notifyCompany(JobOffer $jobOffer, string $message, EntityManagerInterface $entityManager): void
    {
        $notification = new Notification();
        $notification->setUser($jobOffer->getCompany()->getUser());
        $notification->setMessage($message);
        $notification->setIsRead(false);
        $notification->setCreatedAt(new \DateTimeImmutable());
        $entityManager->persist($notification);
    }

    private function error(string $message, int $code): JsonResponse
    {
        return $this->json(['code' => $code, 'message' => $message], $code);
    }
}

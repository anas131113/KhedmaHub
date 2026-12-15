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
        // Admins need pending offers to review them; companies also see all of their own.
        $jobOffers = $this->isGranted('ROLE_ADMIN')
            ? $jobOfferRepository->findAll()
            : $jobOfferRepository->findVisible($this->findCompany());

        return $this->json($jobOffers, context: self::READ);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(JobOffer $jobOffer): JsonResponse
    {
        if (JobOffer::STATUS_APPROVED !== $jobOffer->getStatus()
            && !$this->isGranted('ROLE_ADMIN')
            && $jobOffer->getCompany() !== $this->findCompany()
        ) {
            // 404 rather than 403: do not reveal that an unapproved offer exists.
            throw $this->createNotFoundException();
        }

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
        $jobOffer->setStatus(JobOffer::STATUS_PENDING);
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

        // The reviewed content changed: an admin has to approve it again.
        if (JobOffer::STATUS_APPROVED === $jobOffer->getStatus()) {
            $jobOffer->setStatus(JobOffer::STATUS_PENDING);
        }

        $entityManager->flush();

        return $this->json($jobOffer, context: self::READ);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    #[IsGranted('ROLE_ENTERPRISE')]
    public function delete(JobOffer $jobOffer, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->denyUnlessOwner($jobOffer);

        // Applications are history worth keeping: they block the deletion.
        if (!$jobOffer->getApplications()->isEmpty()) {
            return $this->error('This job offer has applications and cannot be deleted.', Response::HTTP_CONFLICT);
        }

        // Saved offers are only bookmarks: they go away with the offer.
        foreach ($jobOffer->getSavedOffers() as $savedOffer) {
            $entityManager->remove($savedOffer);
        }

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

        if (JobOffer::STATUS_APPROVED !== $jobOffer->getStatus()) {
            return $this->error('This job offer is not open for applications.', Response::HTTP_CONFLICT);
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
        $jobOffer->setStatus(JobOffer::STATUS_APPROVED);
        $this->notifyCompany($jobOffer, sprintf('Your job offer "%s" was approved.', $jobOffer->getTitle()), $entityManager);
        $entityManager->flush();

        return $this->json(['message' => 'Job offer approved.', 'jobOffer' => $jobOffer], context: self::READ);
    }

    #[Route('/{id}/reject', name: 'reject', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function reject(JobOffer $jobOffer, EntityManagerInterface $entityManager): JsonResponse
    {
        $jobOffer->setStatus(JobOffer::STATUS_REJECTED);
        $this->notifyCompany($jobOffer, sprintf('Your job offer "%s" was rejected.', $jobOffer->getTitle()), $entityManager);
        $entityManager->flush();

        return $this->json(['message' => 'Job offer rejected.', 'jobOffer' => $jobOffer], context: self::READ);
    }

    private function findCompany(): ?CompanyProfile
    {
        $user = $this->getUser();

        return $user instanceof User ? $user->getCompanyProfile() : null;
    }

    private function getCompany(): CompanyProfile
    {
        return $this->findCompany()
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

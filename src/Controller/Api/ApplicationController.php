<?php

namespace App\Controller\Api;

use App\Entity\Application;
use App\Entity\User;
use App\Repository\ApplicationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/applications', name: 'api_application_', requirements: ['id' => '\d+'])]
final class ApplicationController extends AbstractApiController
{
    private const READ = ['groups' => ['application:read']];
    private const WRITE = ['application:write'];

    #[Route('', name: 'index', methods: ['GET'])]
    #[IsGranted(new Expression('is_granted("ROLE_ADMIN") or is_granted("ROLE_CLIENT") or is_granted("ROLE_ENTERPRISE")'))]
    public function index(ApplicationRepository $applicationRepository, #[CurrentUser] User $user): JsonResponse
    {
        // Admins see everything, companies what their offers received, candidates only their own.
        if ($this->isGranted('ROLE_ADMIN')) {
            $applications = $applicationRepository->findAll();
        } elseif ($this->isGranted('ROLE_ENTERPRISE')) {
            $company = $user->getCompanyProfile();
            $applications = $company ? $applicationRepository->findByCompany($company) : [];
        } else {
            $candidate = $user->getCandidateProfile();
            $applications = $candidate ? $applicationRepository->findBy(['candidate' => $candidate]) : [];
        }

        return $this->json($applications, context: self::READ);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    #[IsGranted(new Expression('is_granted("ROLE_ADMIN") or is_granted("ROLE_CLIENT") or is_granted("ROLE_ENTERPRISE")'))]
    public function show(Application $application, #[CurrentUser] User $user): JsonResponse
    {
        $canRead = $this->isGranted('ROLE_ADMIN')
            || ($this->isGranted('ROLE_CLIENT') && $application->getCandidate() === $user->getCandidateProfile())
            || ($this->isGranted('ROLE_ENTERPRISE') && $application->getJobOffer()->getCompany() === $user->getCompanyProfile());

        if (!$canRead) {
            throw $this->createAccessDeniedException();
        }

        return $this->json($application, context: self::READ);
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function create(Request $request, EntityManagerInterface $entityManager): JsonResponse
    {
        $application = new Application();
        $application->setStatus('pending');
        $application->setAppliedAt(new \DateTimeImmutable());

        $this->hydrate($request, $application, self::WRITE);
        $entityManager->persist($application);
        $entityManager->flush();

        return $this->json($application, Response::HTTP_CREATED, context: self::READ);
    }

    #[Route('/{id}', name: 'update', methods: ['PUT', 'PATCH'])]
    #[IsGranted('ROLE_ADMIN')]
    public function update(Request $request, Application $application, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->hydrate($request, $application, self::WRITE);
        $entityManager->flush();

        return $this->json($application, context: self::READ);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Application $application, EntityManagerInterface $entityManager): JsonResponse
    {
        $entityManager->remove($application);
        $entityManager->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}

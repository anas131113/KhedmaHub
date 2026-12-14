<?php

namespace App\Controller\Api;

use App\Entity\Interview;
use App\Repository\InterviewRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/interviews', name: 'api_interview_', requirements: ['id' => '\d+'])]
#[IsGranted('ROLE_ADMIN')]
final class InterviewController extends AbstractApiController
{
    private const READ = ['groups' => ['interview:read']];
    private const WRITE = ['interview:write'];

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(InterviewRepository $interviewRepository): JsonResponse
    {
        return $this->json($interviewRepository->findAll(), context: self::READ);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(Interview $interview): JsonResponse
    {
        return $this->json($interview, context: self::READ);
    }

    #[Route('', name: 'create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $entityManager): JsonResponse
    {
        $interview = new Interview();

        $this->hydrate($request, $interview, self::WRITE);
        $entityManager->persist($interview);
        $entityManager->flush();

        return $this->json($interview, Response::HTTP_CREATED, context: self::READ);
    }

    #[Route('/{id}', name: 'update', methods: ['PUT', 'PATCH'])]
    public function update(Request $request, Interview $interview, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->hydrate($request, $interview, self::WRITE);
        $entityManager->flush();

        return $this->json($interview, context: self::READ);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(Interview $interview, EntityManagerInterface $entityManager): JsonResponse
    {
        $entityManager->remove($interview);
        $entityManager->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}

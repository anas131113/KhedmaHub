<?php

namespace App\Controller\Api;

use App\Entity\Skill;
use App\Repository\SkillRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/skills', name: 'api_skill_', requirements: ['id' => '\d+'])]
final class SkillController extends AbstractApiController
{
    private const READ = ['groups' => ['skill:read']];
    private const WRITE = ['skill:write'];

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(SkillRepository $skillRepository): JsonResponse
    {
        return $this->json($skillRepository->findAll(), context: self::READ);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(Skill $skill): JsonResponse
    {
        return $this->json($skill, context: self::READ);
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function create(Request $request, EntityManagerInterface $entityManager): JsonResponse
    {
        $skill = new Skill();

        $this->hydrate($request, $skill, self::WRITE);
        $entityManager->persist($skill);
        $entityManager->flush();

        return $this->json($skill, Response::HTTP_CREATED, context: self::READ);
    }

    #[Route('/{id}', name: 'update', methods: ['PUT', 'PATCH'])]
    #[IsGranted('ROLE_ADMIN')]
    public function update(Request $request, Skill $skill, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->hydrate($request, $skill, self::WRITE);
        $entityManager->flush();

        return $this->json($skill, context: self::READ);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Skill $skill, EntityManagerInterface $entityManager): JsonResponse
    {
        $entityManager->remove($skill);
        $entityManager->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}

<?php

namespace App\Controller\Api;

use App\Entity\Conversation;
use App\Repository\ConversationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/conversations', name: 'api_conversation_', requirements: ['id' => '\d+'])]
#[IsGranted('ROLE_ADMIN')]
final class ConversationController extends AbstractApiController
{
    private const READ = ['groups' => ['conversation:read']];
    private const WRITE = ['conversation:write'];

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(ConversationRepository $conversationRepository): JsonResponse
    {
        return $this->json($conversationRepository->findAll(), context: self::READ);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(Conversation $conversation): JsonResponse
    {
        return $this->json($conversation, context: self::READ);
    }

    #[Route('', name: 'create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $entityManager): JsonResponse
    {
        $conversation = new Conversation();
        $conversation->setCreatedAt(new \DateTimeImmutable());

        $this->hydrate($request, $conversation, self::WRITE);
        $entityManager->persist($conversation);
        $entityManager->flush();

        return $this->json($conversation, Response::HTTP_CREATED, context: self::READ);
    }

    #[Route('/{id}', name: 'update', methods: ['PUT', 'PATCH'])]
    public function update(Request $request, Conversation $conversation, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->hydrate($request, $conversation, self::WRITE);
        $entityManager->flush();

        return $this->json($conversation, context: self::READ);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(Conversation $conversation, EntityManagerInterface $entityManager): JsonResponse
    {
        $entityManager->remove($conversation);
        $entityManager->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}

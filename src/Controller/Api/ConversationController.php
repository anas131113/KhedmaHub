<?php

namespace App\Controller\Api;

use App\Entity\Conversation;
use App\Entity\User;
use App\Repository\ConversationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/conversations', name: 'api_conversation_', requirements: ['id' => '\d+'])]
final class ConversationController extends AbstractApiController
{
    private const READ = ['groups' => ['conversation:read']];
    private const WRITE = ['conversation:write'];

    #[Route('', name: 'index', methods: ['GET'])]
    #[IsGranted(new Expression('is_granted("ROLE_ADMIN") or is_granted("ROLE_CLIENT")'))]
    public function index(ConversationRepository $conversationRepository, #[CurrentUser] User $user): JsonResponse
    {
        // Admins see everything, candidates only their own.
        if ($this->isGranted('ROLE_ADMIN')) {
            $conversations = $conversationRepository->findAll();
        } else {
            $candidate = $user->getCandidateProfile();
            $conversations = $candidate ? $conversationRepository->findBy(['candidate' => $candidate]) : [];
        }

        return $this->json($conversations, context: self::READ);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    #[IsGranted(new Expression('is_granted("ROLE_ADMIN") or is_granted("ROLE_CLIENT")'))]
    public function show(Conversation $conversation, #[CurrentUser] User $user): JsonResponse
    {
        if (!$this->isGranted('ROLE_ADMIN') && $conversation->getCandidate() !== $user->getCandidateProfile()) {
            throw $this->createAccessDeniedException();
        }

        return $this->json($conversation, context: self::READ);
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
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
    #[IsGranted('ROLE_ADMIN')]
    public function update(Request $request, Conversation $conversation, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->hydrate($request, $conversation, self::WRITE);
        $entityManager->flush();

        return $this->json($conversation, context: self::READ);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Conversation $conversation, EntityManagerInterface $entityManager): JsonResponse
    {
        $entityManager->remove($conversation);
        $entityManager->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}

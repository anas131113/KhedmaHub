<?php

namespace App\Controller\Api;

use App\Entity\Message;
use App\Entity\User;
use App\Repository\MessageRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/messages', name: 'api_message_', requirements: ['id' => '\d+'])]
final class MessageController extends AbstractApiController
{
    private const READ = ['groups' => ['message:read']];
    private const WRITE = ['message:write'];
    private const SEND = ['message:send'];

    #[Route('', name: 'index', methods: ['GET'])]
    #[IsGranted(new Expression('is_granted("ROLE_ADMIN") or is_granted("ROLE_CLIENT") or is_granted("ROLE_ENTERPRISE")'))]
    public function index(MessageRepository $messageRepository, #[CurrentUser] User $user): JsonResponse
    {
        // Admins see everything, other users only their own.
        if ($this->isGranted('ROLE_ADMIN')) {
            $messages = $messageRepository->findAll();
        } else {
            $messages = $messageRepository->findByParticipant($user);
        }

        return $this->json($messages, context: self::READ);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    #[IsGranted(new Expression('is_granted("ROLE_ADMIN") or is_granted("ROLE_CLIENT") or is_granted("ROLE_ENTERPRISE")'))]
    public function show(Message $message, #[CurrentUser] User $user): JsonResponse
    {
        if (!$this->isGranted('ROLE_ADMIN') && !$message->getConversation()->hasParticipant($user)) {
            throw $this->createAccessDeniedException();
        }

        return $this->json($message, context: self::READ);
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted(new Expression('is_granted("ROLE_ADMIN") or is_granted("ROLE_CLIENT") or is_granted("ROLE_ENTERPRISE")'))]
    public function create(Request $request, #[CurrentUser] User $user, EntityManagerInterface $entityManager): JsonResponse
    {
        $message = new Message();
        $message->setSentAt(new \DateTimeImmutable());

        if ($this->isGranted('ROLE_ADMIN')) {
            $this->hydrate($request, $message, self::WRITE);
        } else {
            // The sender is always the logged-in user, never taken from the body.
            $message->setSender($user);
            $this->hydrate($request, $message, self::SEND);

            if (!$message->getConversation()->hasParticipant($user)) {
                throw $this->createAccessDeniedException();
            }
        }

        $entityManager->persist($message);
        $entityManager->flush();

        return $this->json($message, Response::HTTP_CREATED, context: self::READ);
    }

    #[Route('/{id}', name: 'update', methods: ['PUT', 'PATCH'])]
    #[IsGranted('ROLE_ADMIN')]
    public function update(Request $request, Message $message, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->hydrate($request, $message, self::WRITE);
        $entityManager->flush();

        return $this->json($message, context: self::READ);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Message $message, EntityManagerInterface $entityManager): JsonResponse
    {
        $entityManager->remove($message);
        $entityManager->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}

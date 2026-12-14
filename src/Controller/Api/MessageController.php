<?php

namespace App\Controller\Api;

use App\Entity\Message;
use App\Repository\MessageRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/messages', name: 'api_message_', requirements: ['id' => '\d+'])]
#[IsGranted('ROLE_ADMIN')]
final class MessageController extends AbstractApiController
{
    private const READ = ['groups' => ['message:read']];
    private const WRITE = ['message:write'];

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(MessageRepository $messageRepository): JsonResponse
    {
        return $this->json($messageRepository->findAll(), context: self::READ);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(Message $message): JsonResponse
    {
        return $this->json($message, context: self::READ);
    }

    #[Route('', name: 'create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $entityManager): JsonResponse
    {
        $message = new Message();
        $message->setSentAt(new \DateTimeImmutable());

        $this->hydrate($request, $message, self::WRITE);
        $entityManager->persist($message);
        $entityManager->flush();

        return $this->json($message, Response::HTTP_CREATED, context: self::READ);
    }

    #[Route('/{id}', name: 'update', methods: ['PUT', 'PATCH'])]
    public function update(Request $request, Message $message, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->hydrate($request, $message, self::WRITE);
        $entityManager->flush();

        return $this->json($message, context: self::READ);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(Message $message, EntityManagerInterface $entityManager): JsonResponse
    {
        $entityManager->remove($message);
        $entityManager->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}

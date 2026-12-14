<?php

namespace App\Controller\Api;

use App\Entity\Notification;
use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/notifications', name: 'api_notification_', requirements: ['id' => '\d+'])]
#[IsGranted('ROLE_ADMIN')]
final class NotificationController extends AbstractApiController
{
    private const READ = ['groups' => ['notification:read']];
    private const WRITE = ['notification:write'];

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(NotificationRepository $notificationRepository): JsonResponse
    {
        return $this->json($notificationRepository->findAll(), context: self::READ);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(Notification $notification): JsonResponse
    {
        return $this->json($notification, context: self::READ);
    }

    #[Route('', name: 'create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $entityManager): JsonResponse
    {
        $notification = new Notification();
        $notification->setIsRead(false);
        $notification->setCreatedAt(new \DateTimeImmutable());

        $this->hydrate($request, $notification, self::WRITE);
        $entityManager->persist($notification);
        $entityManager->flush();

        return $this->json($notification, Response::HTTP_CREATED, context: self::READ);
    }

    #[Route('/{id}', name: 'update', methods: ['PUT', 'PATCH'])]
    public function update(Request $request, Notification $notification, EntityManagerInterface $entityManager): JsonResponse
    {
        $this->hydrate($request, $notification, self::WRITE);
        $entityManager->flush();

        return $this->json($notification, context: self::READ);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(Notification $notification, EntityManagerInterface $entityManager): JsonResponse
    {
        $entityManager->remove($notification);
        $entityManager->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}
